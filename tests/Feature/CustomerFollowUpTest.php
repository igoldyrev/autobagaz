<?php

namespace Tests\Feature;

use App\Models\CallbackRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\RentalRequest;
use App\Models\User;
use App\Support\PersonalDataConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]);
        $this->actingAs($this->manager);
        $this->customer = CallbackRequest::create(['name' => 'Дарья', 'phone' => '89123456789'])->customer;
    }

    public function test_vehicle_sources_and_manual_changes_are_separate(): void
    {
        $order = Order::create(['number' => 'AB-123', 'customer_name' => 'Дарья', 'phone' => $this->customer->phone,
            'delivery_method' => 'pickup', 'total' => 500, 'status' => 'completed',
            'vehicle_snapshot' => ['label' => 'Kia Rio 2020', 'body_style' => 'Седан', 'roof_type' => 'Гладкая крыша']]);
        RentalRequest::create([...PersonalDataConsent::attributes(), 'name' => 'Дарья', 'phone' => $this->customer->phone, 'vehicle' => 'Mazda CX-5',
            'submission_token' => (string) Str::uuid(), 'equipment' => 'Автобокс', 'quantity' => 1,
            'starts_on' => now(), 'ends_on' => now()->addDay(), 'daily_price' => 100, 'rental_total' => 200,
            'original_request' => ['vehicle' => 'Mazda CX-5']]);
        $store = route('admin.customers.vehicles.store', $this->customer);
        $this->post($store, ['label' => 'Lada Vesta', 'details' => 'Рейлинги'])->assertSessionHasNoErrors();
        $this->post($store, ['label' => 'Lada Vesta'])->assertSessionHasErrors('label');
        $vehicle = $this->customer->vehicles()->sole();
        $this->get(route('admin.customers.show', $this->customer))->assertOk()->assertSee('Kia Rio 2020')
            ->assertSee('Гладкая крыша')->assertSee('Mazda CX-5')->assertSee('Рейлинги');
        $this->put(route('admin.customers.vehicles.update', [$this->customer, $vehicle]), ['label' => 'Lada Vesta SW'])->assertRedirect();
        $this->assertSame('Lada Vesta SW', $vehicle->fresh()->label);
        $this->delete(route('admin.customers.vehicles.destroy', [$this->customer, $vehicle]))->assertRedirect();
        $this->assertDatabaseCount('customer_vehicles', 0);
        $this->assertSame('Kia Rio 2020', $order->fresh()->vehicle_snapshot['label']);
    }

    public function test_notes_are_escaped_authorized_and_scoped_to_the_customer(): void
    {
        $this->post(route('admin.customers.notes.store', $this->customer), ['body' => '<b>Тест</b>', 'author_id' => 999])->assertRedirect();
        $note = $this->customer->notes()->sole();
        $this->assertSame($this->manager->id, $note->author_id);
        $this->get(route('admin.customers.show', $this->customer))->assertOk()->assertSee('&lt;b&gt;Тест&lt;/b&gt;', false);
        $another = CallbackRequest::create(['name' => 'Иван', 'phone' => '89223334455'])->customer;
        $this->delete(route('admin.customers.notes.destroy', [$another, $note]))->assertNotFound();
        $url = route('admin.customers.notes.update', [$this->customer, $note]);
        $this->put($url, ['body' => 'Изменено'])->assertRedirect();
        $this->assertSame('Изменено', $note->fresh()->body);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]));
        $this->put($url, ['body' => 'Подмена'])->assertForbidden();
        $this->delete($url)->assertForbidden();
        $this->actingAs($this->manager)->delete($url)->assertRedirect();
        $this->assertDatabaseCount('customer_notes', 0);
    }

    public function test_reminders_are_local_time_scoped_and_protected_from_stale_changes(): void
    {
        config(['app.display_timezone' => 'Asia/Yekaterinburg']);
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(18, 30));
        $store = route('admin.customers.reminders.store', $this->customer);
        $queue = route('admin.customers.reminders.index');
        $due = route('admin.customers.reminders.index', ['filter' => 'due']);
        $data = ['task' => 'Обсудить автобокс', 'assignee_id' => $this->manager->id, 'due_at' => '2026-12-15T23:45'];
        $this->post($store, [...$data, 'due_at' => '2026-12-15T23:00'])->assertSessionHasErrors('due_at');
        $this->post($store, $data)->assertSessionHasNoErrors()->assertRedirect();
        $reminder = $this->customer->reminders()->sole();
        $this->assertSame('18:45', $reminder->due_at->format('H:i'));
        $this->get(route('admin.customers.show', $this->customer))->assertOk()->assertSee('23:45')->assertSee($data['task']);
        $this->get($due)->assertOk()->assertSee($data['task']);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee($due);
        $this->travel(20)->minutes();
        $this->get($queue.'?filter=overdue')->assertOk()->assertSee('Просрочено')->assertSee($data['task']);
        $url = route('admin.customers.reminders.update', [$this->customer, $reminder]);
        $this->put($url, [...$data, 'action' => 'reschedule', 'version' => 1, 'due_at' => '2026-12-16T00:01'])->assertSessionHasNoErrors();
        $this->get($due)->assertDontSee($data['task']);
        $this->get($queue)->assertSee($data['task']);
        $this->put($url, ['action' => 'cancelled', 'version' => 1])->assertSessionHas('error');
        $this->put($url, ['action' => 'done', 'version' => 2])->assertSessionHas('success');
        $this->get($queue)->assertDontSee($data['task']);
        $this->get($queue.'?filter=closed')->assertSee('Выполнено')->assertSee($data['task']);
        $this->put($url, ['action' => 'cancelled', 'version' => 3])->assertSessionHas('error');
    }

    public function test_assigned_task_links_to_the_right_card_and_can_be_cancelled(): void
    {
        $other = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]);
        $this->post(route('admin.customers.reminders.store', $this->customer), [
            'task' => 'Уточнить модель', 'assignee_id' => $other->id, 'due_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $task = $this->customer->reminders()->sole();
        $queue = route('admin.customers.reminders.index');
        $this->get($queue)->assertDontSee($task->task);
        $url = route('admin.customers.show', [$this->customer, 'focus' => $task->id]);
        $this->actingAs($other)->get($queue)->assertSee($url.'#reminder-'.$task->id);
        $this->get($url)->assertOk()->assertSee($task->task);
        $this->put(route('admin.customers.reminders.update', [$this->customer, $task]), [
            'action' => 'cancelled', 'version' => 1,
        ])->assertSessionHas('success');
        $this->get($queue.'?filter=closed')->assertSee('Отменено');
        $this->assertSame($other->name, $task->fresh()->closed_by);
    }

    public function test_only_order_managers_can_access_and_receive_reminders(): void
    {
        $content = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER]);
        $store = route('admin.customers.reminders.store', $this->customer);
        $data = ['task' => 'Позвонить', 'assignee_id' => $content->id, 'due_at' => now()->addDays(2)->format('Y-m-d\TH:i')];
        $this->post($store, $data)->assertSessionHasErrors('assignee_id');
        $this->actingAs($content)->post($store, $data)->assertForbidden();
        $this->get(route('admin.customers.reminders.index'))->assertForbidden();
        $this->post(route('admin.customers.notes.store', $this->customer), ['body' => 'Тест'])->assertForbidden();
    }

    public function test_anonymizing_last_call_clears_all_card_data(): void
    {
        $this->customer->vehicles()->create(['label' => 'Kia']);
        $this->customer->notes()->create(['body' => 'Тест', 'author_name' => 'Менеджер']);
        $this->customer->reminders()->create(['task' => 'Позвонить', 'author_name' => 'Менеджер', 'due_at' => now()->addDay()]);
        $this->customer->callbacks()->update(['created_at' => now()->subDays(91)]);
        $this->artisan('callbacks:archive')->assertSuccessful();
        foreach (['customer_notes', 'customer_reminders', 'customer_vehicles'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
