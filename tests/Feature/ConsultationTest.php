<?php

namespace Tests\Feature;

use App\Mail\CallbackRequested;
use App\Models\CallbackRequest;
use App\Models\User;
use App\Models\VehicleConfiguration;
use App\Support\PersonalDataConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsultationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        Mail::fake();

        return [
            'callback_token' => (string) Str::uuid(), 'name' => 'Покупатель', 'phone' => '+79123456789',
            'personal_data_consent' => '1', 'consent_version' => PersonalDataConsent::VERSION,
            'request_type' => 'vehicle_selection', 'source' => 'home', 'equipment_type' => 'box',
            'vehicle_make' => 'Test', 'vehicle_model' => 'Model', 'comment' => 'Есть поперечины',
        ];
    }

    public function test_vehicle_labels_do_not_repeat_make_or_year_range(): void
    {
        $request = new CallbackRequest(['vehicle_make' => 'Tank', 'vehicle_model' => 'Tank 300', 'vehicle_year' => 2024]);
        $this->assertSame('Tank 300 2024', $request->vehicleLabel());
        $request->vehicle_model = 'MDX';
        $request->vehicle_details = '2007–2013 · MDX 2007-2013 · Рейлинги';
        $this->assertSame('2007–2013 · Рейлинги', $request->vehicleDetailsLabel());
    }

    public function test_manual_selection_shares_customer_workflow_without_automatically_saving_a_vehicle(): void
    {
        $data = $this->payload() + ['vehicle_year' => 2020];
        $this->post('/callback', $data)->assertSessionHasNoErrors()->assertSessionHas('metrika_goal', 'vehicle_selection_sent');
        $this->post('/callback', $data)->assertSessionMissing('metrika_goal');
        $record = CallbackRequest::sole();
        $this->assertSame('Test Model 2020', $record->vehicleLabel());
        $this->assertDatabaseCount('customer_vehicles', 0);
        $this->assertSame('vehicle_selection', $record->request_type);
        $this->assertSame('home', $record->source);
        $email = (new CallbackRequested($record))->render();
        $this->assertStringContainsString('индивидуальный подбор', $email);
        $this->assertStringNotContainsString($record->comment, $email);
        $this->assertStringNotContainsString($record->phone, $email);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('admin.customers.analytics'))->assertOk()->assertSee('Подбор — 1');
        $this->get(route('admin.callback-requests.show', $record))->assertOk()
            ->assertSee('Добавить автомобиль клиенту')->assertSee('Test Model 2020')->assertSee('Есть поперечины');
        $this->get(route('admin.customers.show', $record->customer_id))->assertOk()
            ->assertSee('Индивидуальный подбор №')->assertSee('Test Model 2020');
        $this->post(route('admin.customers.vehicles.store', $record->customer_id), ['label' => $record->vehicleLabel()])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('customer_vehicles', 1);
    }

    public function test_configuration_is_verified_and_snapshot_is_erased_on_deadline(): void
    {
        $configuration = VehicleConfiguration::active()->whereHas('generation.vehicleModel.make')->firstOrFail();
        $data = $this->payload() + ['vehicle_configuration_id' => $configuration->id];
        $this->post('/callback', $data)->assertSessionHasNoErrors();
        $record = CallbackRequest::sole();
        $this->get('/podbor-avto?vehicle_configuration_id='.$configuration->id)->assertOk()
            ->assertSee('data-configuration="'.$configuration->id.'"', false)
            ->assertSee('Автобоксы и крепления доступны');
        $this->assertSame($configuration->generation->vehicleModel->name, $record->vehicle_model);
        $this->assertSame($configuration->generation->vehicleModel->make->name, $record->vehicle_make);
        $this->assertNotEmpty($record->vehicle_details);
        $configuration->update(['is_active' => false]);
        $this->post('/callback', $data)->assertSessionHasErrorsIn('callback', ['vehicle_configuration_id']);
        $this->travel(91)->days();
        $this->artisan('callbacks:archive')->assertSuccessful();
        $record->refresh();
        foreach (['vehicle_make', 'vehicle_model', 'vehicle_configuration_id', 'vehicle_details', 'vehicle_year', 'source', 'comment', 'equipment_type', 'customer_id'] as $field) {
            $this->assertNull($record->$field);
        }
        $this->assertSame('vehicle_selection', $record->request_type);
    }

    public function test_invalid_manual_input_is_recoverable_and_installation_does_not_store_selection_fields(): void
    {
        $data = $this->payload();
        $this->from('/')->post('/callback', [...$data, 'vehicle_model' => '', 'vehicle_year' => 1700])
            ->assertSessionHasErrorsIn('callback', ['vehicle_model', 'vehicle_year'])->assertSessionMissing('metrika_goal');
        $this->withCookie(config('session.cookie'), session()->getId())->get('/')->assertOk()->assertSee('Укажите модель автомобиля.')->assertSee('Есть поперечины');
        $this->assertDatabaseCount('callback_requests', 0);
        $this->post('/callback', [...$data, 'request_type' => 'installation', 'source' => 'installation'])
            ->assertSessionHas('metrika_goal', 'installation_request_sent');
        $record = CallbackRequest::sole();
        $this->assertNull($record->vehicle_make);
        $this->assertNull($record->comment);
        $this->assertStringContainsString('на установку', (new CallbackRequested($record))->render());
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('admin.callback-requests.index', ['request_type' => 'installation']))->assertOk()->assertSee($record->name);
        $this->get(route('admin.callback-requests.index', ['request_type' => 'callback']))->assertOk()->assertDontSee($record->name);
    }
}
