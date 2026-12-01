<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\YookassaPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YookassaPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.yookassa.ru/v3/payments';

    private const PAYMENT_ID = '23d93cac-000f-5000-8000-126628f15141';

    private const CHECKOUT_URL = 'https://yoomoney.ru/payment';

    public function test_payment_is_created_once_and_confirmed_on_return(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        $status = 'pending';
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('pending')),
            self::API.'/*' => function () use (&$status) {
                return Http::response($this->providerPayment($status));
            },
        ]);

        $this->get($order->customerUrl())->assertOk()
            ->assertSee('<strong class="order-payment__status">Не оплачен</strong>', false)
            ->assertSee('К оплате <strong>100,00 ₽</strong>', false)
            ->assertSee('>Оплатить</button>', false);
        $this->withSession(['checkout.completed_order_id' => $order->id])
            ->get(route('checkout.thanks'))->assertOk()
            ->assertSee(route('checkout.payment.completed-order'), false)
            ->assertSee('>Оплатить</button>', false)
            ->assertDontSee($order->access_token);
        $this->post(route('checkout.payment.completed-order'), ['order_id' => $order->id, 'amount' => '1.00'])
            ->assertRedirect(self::CHECKOUT_URL);
        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);
        $payment = YookassaPayment::query()->sole();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::API
            && $request->hasHeader('Idempotence-Key', $payment->request_id)
            && $request['amount'] === ['value' => '100.00', 'currency' => 'RUB']
            && ! str_contains($request['confirmation']['return_url'], $order->access_token));
        Http::assertSentCount(2);
        $this->assertSame('unpaid', $order->fresh()->payment_status);

        $status = 'succeeded';
        $this->get($payment->return_url.'?status=canceled')->assertRedirect($order->customerUrl());
        $this->get($payment->return_url)->assertRedirect($order->customerUrl());
        $this->get($order->customerUrl())->assertOk()
            ->assertSee('<strong class="order-payment__status">Оплачен</strong>', false)
            ->assertDontSee('>Оплатить</button>', false);
        $this->assertDatabaseCount('order_payment_events', 1);
    }

    public function test_thanks_payment_only_starts_for_the_order_bound_to_the_form_and_session(): void
    {
        $this->configureYookassa();
        Http::fake();
        $order = $this->order();
        $url = route('checkout.payment.completed-order');

        $this->post($url, ['order_id' => $order->id])->assertNotFound();
        $this->withSession(['checkout.completed_order_id' => $order->id])
            ->post($url, ['order_id' => $order->id + 1])->assertConflict();
        Http::assertNothingSent();
        $this->assertDatabaseCount('yookassa_payments', 0);
    }

    public function test_scheduler_checks_payment_even_if_the_buyer_does_not_return(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('pending')),
            self::API.'/*' => fn () => Http::response($this->providerPayment('succeeded')),
        ]);

        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);
        $this->artisan('orders:sync-yookassa')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_timeout_reuses_the_same_attempt_and_a_mismatched_payment_is_rejected(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        $requests = 0;
        Http::fake(function (Request $request) use (&$requests) {
            $this->assertTrue($request->hasHeader('Idempotence-Key', YookassaPayment::query()->sole()->request_id));

            return ++$requests === 1
                ? Http::response([], 500)
                : Http::response(array_replace($this->providerPayment('succeeded'), [
                    'amount' => ['value' => '1.00', 'currency' => 'RUB'],
                ]));
        });

        $this->post($this->payUrl($order))->assertRedirect($order->customerUrl())->assertSessionHasErrors('payment');
        $this->post($this->payUrl($order))->assertRedirect($order->customerUrl())->assertSessionHasErrors('payment');
        $this->assertSame(2, $requests);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('order_payment_events', 0);
    }

    public function test_payment_requires_both_credentials(): void
    {
        config(['services.yookassa.shop_id' => '100500', 'services.yookassa.secret_key' => null]);
        Http::fake();
        $order = $this->order();

        $this->get($order->customerUrl())->assertOk()->assertDontSee('>Оплатить</button>', false);
        $this->withSession(['checkout.completed_order_id' => $order->id])
            ->get(route('checkout.thanks'))->assertOk()->assertDontSee('>Оплатить</button>', false);
        $this->post($this->payUrl($order))->assertConflict();
        Http::assertNothingSent();
    }

    private function configureYookassa(): void
    {
        config(['services.yookassa.shop_id' => '100500', 'services.yookassa.secret_key' => 'fixture-key']);
        Http::preventStrayRequests();
    }

    private function order(): Order
    {
        $order = Order::query()->create([
            'number' => 'AB-TEST', 'customer_name' => 'Покупатель', 'phone' => '+79000000000',
            'delivery_method' => 'pickup', 'total' => '100.00',
        ]);

        $order->forceFill(['reservation_started_at' => now(), 'reservation_expires_at' => now()->addMinutes(15)])->save();

        return $order;
    }

    private function payUrl(Order $order): string
    {
        return route('checkout.payment.start', ['order' => $order->access_token]);
    }

    private function providerPayment(string $status): array
    {
        return [
            'id' => self::PAYMENT_ID,
            'status' => $status,
            'paid' => $status === 'succeeded',
            'amount' => ['value' => '100.00', 'currency' => 'RUB'],
            'recipient' => ['account_id' => '100500'],
            'metadata' => ['attempt' => YookassaPayment::query()->sole()->request_id],
            'confirmation' => ['confirmation_url' => self::CHECKOUT_URL],
        ];
    }
}
