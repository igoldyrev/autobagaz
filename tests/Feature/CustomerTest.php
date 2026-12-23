<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\CallbackRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Support\CustomerPhone;
use App\Support\PersonalDataConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_formats_and_invalid_input(): void
    {
        foreach (['8 (912) 345-67-89', '+7 912 3456789', '79123456789', '9123456789'] as $input) {
            $this->assertSame('+79123456789', CustomerPhone::normalize($input));
        }
        $this->assertSame('+442071234567', CustomerPhone::normalize('+44 20 7123 4567'));
        foreach (['1234567', '+++++++', '8900123456789', '+71234567', '123+4567890', '+0123456789'] as $input) {
            $this->assertNull(CustomerPhone::normalize($input));
        }
        $this->post(route('callback.store'), ['name' => 'Иван', 'phone' => '--------'])
            ->assertSessionHasErrorsIn('callback', ['phone']);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_retries_do_not_duplicate_calls_but_new_submissions_share_the_contact(): void
    {
        Mail::fake();
        $data = ['callback_token' => (string) Str::uuid(), 'name' => 'Дарья', 'phone' => '8 (912) 345-67-89',
            'personal_data_consent' => 1, 'consent_version' => PersonalDataConsent::VERSION];
        $this->post(route('callback.store'), $data)->assertSessionHas('callback_success')->assertSessionHas('metrika_goal', 'callback_sent');
        $this->post(route('callback.store'), $data)->assertSessionHas('callback_success')->assertSessionMissing('metrika_goal');
        $first = CallbackRequest::sole();
        $this->post(route('callback.store'), [...$data, 'callback_token' => (string) Str::uuid(), 'phone' => '9123456789'])
            ->assertSessionHas('callback_success');
        $last = CallbackRequest::latest('id')->first();
        $this->assertDatabaseCount('callback_requests', 2);
        $this->assertSame(Customer::sole()->id, $first->customer_id);
        $this->assertSame($first->customer_id, $last->customer_id);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('admin.callback-requests.index'))
            ->assertOk()->assertSee('Повторное обращение')->assertSee(route('admin.customers.show', $first->customer_id));
        $this->get(route('admin.callback-requests.show', $last))->assertOk()->assertSee(route('admin.callback-requests.show', $first));
        $this->get(route('admin.callback-requests.show', $first))->assertDontSee('Повторное обращение');
    }

    public function test_history_includes_archived_records_changes_and_alternate_names_until_anonymization(): void
    {
        $manager = User::factory()->create(['is_admin' => true]);
        $call = CallbackRequest::create(['name' => 'Дарья', 'phone' => '89123456789']);
        $call->forceFill(['created_at' => now()->subDays(90), 'archived_at' => now()])->save();
        AdminActivityLog::create(['user_name' => $manager->name, 'subject_type' => 'callback_request',
            'subject_id' => $call->id, 'action' => 'updated', 'description' => 'Перезвонили клиенту']);
        $order = Order::create(['number' => 'AB-123', 'customer_name' => 'Игорь', 'phone' => '+79123456789',
            'delivery_method' => 'pickup', 'total' => 500, 'status' => 'completed']);
        $order->forceFill(['payment_status' => 'paid', 'paid_amount' => 500])->save();
        $this->assertSame($call->customer_id, $order->customer_id);
        $url = route('admin.customers.show', $order->customer_id);
        $this->actingAs($manager);
        foreach (['8 (912) 345-67-89', 'дарья', 'Игорь'] as $search) {
            $this->get(route('admin.customers.index', ['search' => $search, 'filter' => 'repeat']))
                ->assertOk()->assertSee('Дарья')->assertSee('Разные имена')->assertSee('500,00 ₽')->assertSee($url);
        }
        $this->get($url)->assertOk()->assertSee('AB-123')->assertSee('Перезвонили клиенту')->assertSee('В архиве')->assertSee('Игорь');
        $order->forceFill(['payment_status' => 'refunded'])->save();
        $this->artisan('callbacks:archive')->assertSuccessful();
        $this->assertNull($call->fresh()->customer_id);
        $this->get($url)->assertOk()->assertDontSee('Дарья')->assertDontSee('Перезвонили клиенту')->assertSee('Сумма покупок — 0,00 ₽');
        $this->get(route('admin.customers.index', ['filter' => 'repeat']))->assertDontSee('Игорь');
    }

    public function test_no_contact_survives_its_last_anonymized_call_and_content_managers_cannot_read_contacts(): void
    {
        $call = CallbackRequest::create(['name' => 'Дарья', 'phone' => '89123456789']);
        $call->forceFill(['created_at' => now()->subDays(91)])->save();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER]));
        $this->get(route('admin.customers.index'))->assertForbidden();
        $this->get(route('admin.customers.show', $call->customer_id))->assertForbidden();
        $this->artisan('callbacks:archive')->assertSuccessful();
        $this->assertDatabaseCount('customers', 0);
    }
}
