<?php

namespace Tests\Feature;

use App\Models\CallbackRequest;
use App\Models\Order;
use App\Models\RentalRequest;
use App\Models\User;
use App\Support\PersonalDataConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private const PERIOD = ['date_from' => '2026-12-01', 'date_to' => '2026-12-10'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.display_timezone' => 'Asia/Yekaterinburg']);
        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());
        $this->manager = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]);
        $this->actingAs($this->manager);
    }

    private function callbackRecord(string $phone, string $date, string $status = 'new'): CallbackRequest
    {
        $call = CallbackRequest::create(['name' => 'Дарья', 'phone' => $phone, 'status' => $status, 'assignee_id' => $this->manager->id]);
        $call->forceFill(['created_at' => $date])->save();

        return $call;
    }

    private function order(string $phone, string $date, string $payment = 'paid', string $status = 'completed'): Order
    {
        $order = Order::create(['number' => 'AB-'.(Order::count() + 1), 'customer_name' => 'Иван', 'phone' => $phone,
            'delivery_method' => 'pickup', 'total' => 999, 'status' => $status, 'assignee_id' => $this->manager->id]);
        $order->forceFill(['created_at' => $date, 'payment_status' => $payment, 'paid_amount' => '450.25'])->save();

        return $order;
    }

    public function test_cohorts_use_local_dates_and_repeat_buyers_include_past_but_not_future_purchases(): void
    {
        $phone = '89123456789';
        $first = $this->order($phone, '2026-11-30 18:59:59');
        $this->order($phone, '2026-11-30 19:00:00');
        $this->order('89123456780', '2026-12-10 18:59:59');
        $this->order('89123456780', '2026-12-10 19:00:00');
        $this->order('89123456781', '2026-12-02', 'refunded');
        $this->order('89123456782', '2026-12-03', 'unpaid');
        $this->order('89123456783', '2026-12-04', 'paid', 'cancelled');
        $this->order('89123456784', '2026-12-05', 'paid', 'in_progress');
        $this->order('89123456785', '2026-12-06')->forceFill(['customer_id' => null])->save();

        $response = $this->get(route('admin.customers.analytics', self::PERIOD + ['segment' => 'repeat']))
            ->assertOk()->assertSee('900,50 ₽')->assertSee('450,25 ₽')->assertSee(route('admin.customers.show', $first->customer_id));
        $totals = $response->viewData('totals');
        $this->assertSame(6, $totals->clients);
        $this->assertSame(5, $totals->newcomers);
        $this->assertSame(6, $totals->orders);
        $this->assertSame(2, $totals->buyers);
        $this->assertSame(2, $totals->purchases);
        $this->assertSame(1, $totals->repeat_buyers);
        $this->assertSame(1, $response->viewData('clients')->total());
        $trend = $response->viewData('trend');
        $this->assertSame(1, $trend[0]['count']);
        $this->assertSame(1, $trend[9]['count']);
    }

    public function test_funnel_counts_distinct_contacts_and_requires_an_order_after_a_call(): void
    {
        $this->callbackRecord('89123456789', '2026-12-01', 'completed')->forceFill(['archived_at' => now()])->save();
        $this->callbackRecord('89123456789', '2026-12-02');
        $this->order('89123456789', '2026-12-03');
        $this->callbackRecord('89123456781', '2026-12-01');
        $this->order('89123456781', '2026-12-02', 'unpaid', 'new');
        $lost = $this->callbackRecord('89123456782', '2026-12-05', 'cancelled');
        $this->order('89123456782', '2026-12-04');
        $this->order('89123456782', '2026-12-06', 'refunded');
        $this->callbackRecord('89123456783', '2026-12-01', 'in_progress');
        $this->order('89123456783', '2026-12-02', 'unpaid', 'cancelled');
        $this->order('89123456783', '2026-12-12');
        RentalRequest::create([...PersonalDataConsent::attributes(), 'name' => 'Игнат', 'phone' => '89123456784',
            'created_at' => '2026-12-01', 'submission_token' => (string) Str::uuid(), 'equipment' => 'Бокс',
            'quantity' => 1, 'starts_on' => now(), 'ends_on' => now()->addDay(), 'daily_price' => 100,
            'rental_total' => 200, 'original_request' => []]);

        $response = $this->get(route('admin.customers.analytics', self::PERIOD + ['segment' => 'lost']))->assertOk()->assertSee('50,0%');
        $totals = $response->viewData('totals');
        $this->assertSame(5, $totals->clients);
        $this->assertSame(1, $totals->rentals);
        $this->assertSame(5, $totals->calls);
        $this->assertSame(4, $totals->callers);
        $this->assertSame(2, $totals->converted);
        $this->assertSame(1, $totals->purchased);
        $this->assertSame(1, $totals->lost);
        $this->assertSame(1, $totals->pending);
        $this->assertSame($lost->customer_id, $response->viewData('clients')->sole()->customer_id);
    }

    public function test_manager_metrics_distinguish_missing_deadlines_and_outstanding_calls(): void
    {
        foreach (['2026-12-01 10:00:00', '2026-12-01 10:01:00', null] as $answer) {
            $this->callbackRecord('89123456789', '2026-12-01')->forceFill([
                'first_response_at' => $answer, 'response_due_at' => '2026-12-01 10:00:00',
            ])->save();
        }
        $this->callbackRecord('89123456780', '2026-12-01')->forceFill(['first_response_at' => now(), 'response_due_at' => null])->save();
        $this->callbackRecord('89123456781', '2026-12-01', 'completed')->forceFill(['response_due_at' => now()->subDay(), 'assignee_id' => null])->save();
        $response = $this->get(route('admin.customers.analytics'))->assertOk()->assertSee('Не назначен')->assertSee('50,0%');
        $managers = $response->viewData('managers');
        $this->assertCount(2, $managers);
        $this->assertSame(2, $managers[0]->clients);
        $this->assertSame(3, $managers[0]->answered);
        $this->assertSame(1, $managers[0]->overdue);
        $this->assertSame(0, $managers[1]->overdue);
    }

    public function test_segments_and_pagination_preserve_the_period_and_match_the_totals(): void
    {
        $this->callbackRecord('89123456789', '2026-11-25');
        $this->callbackRecord('89123456789', '2026-12-01');
        $this->order('89123456789', '2026-12-02');
        for ($i = 0; $i < 21; $i++) {
            $this->callbackRecord((string) (89000000000 + $i), '2026-12-03');
        }
        foreach (['new' => 21, 'returning' => 1, 'buyers' => 1, 'calls' => 22, 'converted' => 1, 'purchased' => 1, 'pending' => 21, 'repeat' => 0] as $segment => $count) {
            $response = $this->get(route('admin.customers.analytics', self::PERIOD + ['segment' => $segment]))->assertOk();
            $clients = $response->viewData('clients');
            $this->assertSame($count, $clients->total());
            $this->assertSame(min($count, 20), $clients->count());
            if ($count > 20) {
                $next = $clients->nextPageUrl();
                $this->assertStringContainsString('date_from=2026-12-01', $next);
                $this->assertStringContainsString('segment='.$segment, $next);
                $this->assertSame($count - 20, $this->get($next)->assertOk()->viewData('clients')->count());
            }
        }
    }

    public function test_empty_period_invalid_filters_and_permissions(): void
    {
        $url = route('admin.customers.analytics');
        $this->get(route('admin.customers.index'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('За этот период нет обращений');
        $this->get($url.'?date_from=2026-12-10&date_to=2026-12-01')->assertSessionHasErrors('date_to');
        $this->get($url.'?segment=unknown')->assertSessionHasErrors('segment');
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER]));
        $this->get($url)->assertForbidden();
    }
}
