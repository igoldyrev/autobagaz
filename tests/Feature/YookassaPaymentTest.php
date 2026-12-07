<?php

namespace Tests\Feature;

use App\Jobs\SendOrderNotification;
use App\Mail\OrderPaid;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\Product;
use App\Models\User;
use App\Models\YookassaPayment;
use App\Services\OrderPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class YookassaPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.yookassa.ru/v3/payments';

    private const PAYMENT_ID = '23d93cac-000f-5000-8000-126628f15141';

    private const REFUND_ID = '216749f7-0016-50be-b000-078d43a63ae4';

    private const REFUND_URL = 'https://api.yookassa.ru/v3/refunds/'.self::REFUND_ID;

    private const CHECKOUT_URL = 'https://yoomoney.ru/payment';

    public function test_payment_is_created_once_and_confirmed_on_return(): void
    {
        $this->configureYookassa();
        Mail::fake();
        config(['orders.notification_emails' => 'store@example.test, STORE@example.test']);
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
            && ! isset($request['receipt'])
            && $request['amount'] === ['value' => '100.00', 'currency' => 'RUB']
            && ! str_contains($request['confirmation']['return_url'], $order->access_token));
        Http::assertSentCount(2);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        Mail::assertNotSent(OrderPaid::class);

        $status = 'succeeded';
        $this->get($payment->return_url.'?status=canceled')->assertRedirect($order->customerUrl());
        $this->get($payment->return_url)->assertRedirect($order->customerUrl());
        $this->artisan('orders:sync-yookassa')->assertSuccessful();
        $this->get($order->customerUrl())->assertOk()
            ->assertSee('<strong class="order-payment__status">Оплачен</strong>', false)
            ->assertDontSee('>Оплатить</button>', false);
        $this->assertDatabaseCount('order_payment_events', 1);
        $notification = OrderNotification::query()->where('type', OrderNotification::PAYMENT_CONFIRMED)->sole();
        $this->assertNotNull($notification->sent_at);
        (new SendOrderNotification($notification->id))->handle();
        Mail::assertSent(OrderPaid::class, 1);
        Mail::assertSent(OrderPaid::class, function (OrderPaid $mail) use ($order): bool {
            $mail->build();
            $this->assertSame('Заказ AB-TEST оплачен', $mail->subject);
            $html = $mail->render();
            $this->assertStringContainsString('100,00 ₽', $html);
            $this->assertStringContainsString($order->fresh()->paid_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i'), $html);
            $this->assertStringContainsString(route('admin.orders.show', $order), $html);
            $this->assertStringContainsString('Свяжитесь с покупателем', $html);
            $this->assertStringNotContainsString($order->access_token, $html);

            return $mail->hasTo('store@example.test');
        });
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

    public function test_prepayment_receipt_uses_accepted_goods_and_installation_and_survives_a_retry(): void
    {
        $this->configureYookassa();
        config(['services.yookassa.receipt_shop_id' => '100500']);
        $order = $this->order();
        $order->update(['email' => 'buyer@example.test']);
        $terms = $order->termsVersions()->create([
            'version' => 1, 'created_by_name' => 'Менеджер', 'delivery_method' => 'delivery',
            'delivery_terms' => 'Курьером', 'delivery_cost' => 300, 'payment_method' => 'yookassa',
            'payment_terms' => 'Онлайн', 'goods_total' => '100.00', 'total' => '400.00',
            'items' => [
                ['product_id' => 1, 'product_name' => 'Крепление', 'quantity' => 2, 'unit_price' => '40.15'],
                ['product_id' => null, 'product_name' => 'Установка', 'quantity' => 1, 'unit_price' => '19.70'],
                ['product_id' => 2, 'product_name' => 'Исключённая позиция', 'quantity' => 0, 'unit_price' => '55.00'],
            ],
        ]);
        $terms->forceFill(['accepted_at' => now()])->save();
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            return ++$attempts === 1 ? Http::response([], 503) : Http::response($this->providerPayment('pending'));
        });

        $this->post($this->payUrl($order))->assertSessionHasErrors('payment');
        $order->update(['email' => 'new@example.test']);
        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);
        $requests = Http::recorded()->pluck(0);
        $this->assertCount(2, $requests);
        $this->assertSame($requests[0]->data(), $requests[1]->data());
        $receipt = $requests[0]['receipt'];
        $this->assertSame(['email' => 'buyer@example.test'], $receipt['customer']);
        $this->assertTrue($receipt['internet']);
        $this->assertSame(['Крепление', 'Установка'], array_column($receipt['items'], 'description'));
        $this->assertSame(['commodity', 'service'], array_column($receipt['items'], 'payment_subject'));
        $this->assertSame(['2', '1'], array_column($receipt['items'], 'quantity'));
        $this->assertSame(['40.15', '19.70'], array_column(array_column($receipt['items'], 'amount'), 'value'));
        $this->assertSame([1, 1], array_column($receipt['items'], 'vat_code'));
        $this->assertSame(['full_prepayment', 'full_prepayment'], array_column($receipt['items'], 'payment_mode'));
    }

    public function test_receipt_for_original_order_requires_matching_item_total(): void
    {
        $this->configureYookassa();
        config(['services.yookassa.receipt_shop_id' => '100500']);
        $order = $this->order();
        $product = Product::query()->create(['name' => 'Бокс', 'slug' => 'receipt-box', 'price' => 100]);
        $item = $order->items()->create(['product_id' => $product->id, 'product_name' => 'Бокс',
            'quantity' => 1, 'unit_price' => '99.99', 'total' => '99.99']);
        Http::fake([self::API => fn () => Http::response($this->providerPayment('pending'))]);
        $this->post($this->payUrl($order))->assertSessionHasErrors('payment');
        Http::assertNothingSent();
        $this->assertDatabaseCount('yookassa_payments', 0);
        $item->update(['unit_price' => '100.00', 'total' => '100.00']);
        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);
        Http::assertSent(fn (Request $request) => $request['receipt']['customer'] === ['phone' => '79000000000']
            && $request['receipt']['items'][0]['description'] === 'Бокс');
    }

    public function test_expired_reservation_blocks_checkout_but_accepts_late_payment_for_review(): void
    {
        $this->freezeTime();
        $this->configureYookassa();
        Mail::fake();
        config(['orders.notification_emails' => 'store@example.test']);
        $order = $this->order();
        $product = Product::query()->create(['name' => 'Багажник', 'slug' => 'expired-rack', 'price' => 100, 'stock' => 1]);
        $order->reservations()->create([
            'product_id' => $product->id, 'quantity' => 1, 'state' => 'active', 'expires_at' => $order->reservation_expires_at,
        ]);
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('pending', test: true)),
            self::API.'/'.self::PAYMENT_ID => fn () => Http::response($this->providerPayment('succeeded', test: true)),
        ]);

        $this->travel(899)->seconds();
        $this->get($order->customerUrl())->assertSee('>Оплатить</button>', false);
        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);
        $payment = YookassaPayment::query()->sole();

        $this->travel(1)->seconds();
        $this->get($order->customerUrl())->assertOk()->assertSeeText('Срок резерва истёк')
            ->assertDontSee('>Оплатить</button>', false);
        $this->withSession(['checkout.completed_order_id' => $order->id])->get(route('checkout.thanks'))
            ->assertOk()->assertDontSee('>Оплатить</button>', false);
        $this->post($this->payUrl($order))->assertConflict();
        $this->post(route('checkout.payment.completed-order'), ['order_id' => $order->id])->assertConflict();
        Http::assertSentCount(1);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame(1, $product->fresh()->available_stock);

        $this->get($payment->return_url)->assertRedirect($order->customerUrl());
        $this->get($order->customerUrl())->assertSeeText('Перед получением свяжитесь с менеджером');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('expired', $order->reservations()->sole()->state);
        $this->assertSame(1, $product->fresh()->available_stock);
        $this->assertDatabaseCount('yookassa_payments', 1);
        $this->assertTrue(OrderNotification::query()->where('type', OrderNotification::PAYMENT_CONFIRMED)->sole()->payload['requires_review']);
    }

    public function test_scheduler_checks_payment_even_if_the_buyer_does_not_return(): void
    {
        $this->configureYookassa();
        Mail::fake();
        config(['orders.notification_emails' => 'store@example.test']);
        $order = $this->order();
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('pending')),
            self::API.'/*' => fn () => Http::response($this->providerPayment('succeeded', test: true)),
        ]);

        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);
        $this->artisan('orders:sync-yookassa')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->payment_status);
        Mail::assertSent(OrderPaid::class, function (OrderPaid $mail): bool {
            $mail->build();
            $this->assertSame('[Тест] Заказ AB-TEST оплачен', $mail->subject);
            $html = $mail->render();
            $this->assertStringContainsString('Тестовая оплата.', $html);
            $this->assertStringNotContainsString('Свяжитесь с покупателем', $html);

            return $mail->hasTo('store@example.test');
        });
    }

    public function test_payment_notification_is_discarded_when_outer_transaction_rolls_back(): void
    {
        $this->configureYookassa();
        Mail::fake();
        config(['orders.notification_emails' => 'store@example.test']);
        $order = $this->order();
        Http::fake([self::API => fn () => Http::response($this->providerPayment('succeeded'))]);

        DB::beginTransaction();
        $this->post($this->payUrl($order))->assertRedirect($order->customerUrl());
        $this->assertDatabaseHas('order_notifications', [
            'order_id' => $order->id, 'type' => OrderNotification::PAYMENT_CONFIRMED, 'queued_at' => null,
        ]);
        Mail::assertNotSent(OrderPaid::class);
        DB::rollBack();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('order_notifications', 0);
        Mail::assertNotSent(OrderPaid::class);
    }

    public function test_invalid_manager_recipient_does_not_block_payment_confirmation(): void
    {
        $this->configureYookassa();
        Mail::fake();
        config(['orders.notification_emails' => 'invalid-address']);
        $order = $this->order();
        Http::fake([self::API => fn () => Http::response($this->providerPayment('succeeded'))]);

        $this->post($this->payUrl($order))->assertRedirect($order->customerUrl());
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('order_notifications', 0);
        Mail::assertNotSent(OrderPaid::class);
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

    public function test_verified_full_refund_releases_the_reserve_once(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        $product = Product::query()->create(['name' => 'Багажник', 'slug' => 'refund-rack', 'price' => 100, 'stock' => 1]);
        $order->reservations()->create([
            'product_id' => $product->id, 'quantity' => 1, 'state' => 'active', 'expires_at' => $order->reservation_expires_at,
        ]);
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('succeeded')),
            self::REFUND_URL => Http::response($this->providerRefund()),
        ]);
        $this->post($this->payUrl($order))->assertRedirect($order->customerUrl());
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('paid', $order->reservations()->sole()->state);

        $url = route('webhooks.yookassa.refunds');
        $notification = $this->refundNotification(['amount' => ['value' => '1.00', 'currency' => 'RUB']]);
        $this->postJson($url, $notification)->assertOk();
        $this->postJson($url, $notification)->assertOk();

        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->url() === self::REFUND_URL
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('100500:fixture-key')));
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame('released', $order->reservations()->sole()->state);
        $this->assertSame(1, $product->fresh()->stock);
        $this->assertDatabaseCount('order_payment_events', 2);
        $this->assertDatabaseHas('order_payment_events', [
            'order_id' => $order->id, 'provider' => 'yookassa', 'reference' => self::REFUND_ID, 'type' => 'refunded', 'amount' => 100,
        ]);
        $this->get($order->customerUrl())->assertOk()->assertSeeText('Оплата возвращена')
            ->assertDontSeeText('История платежей')->assertDontSee(self::REFUND_ID);
        $manager = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER, 'permissions' => [User::PERMISSION_ORDERS]]);
        $this->actingAs($manager)->get(route('admin.orders.show', $order))->assertOk()
            ->assertSeeText('История платежей')
            ->assertSeeInOrder(['Подтверждённые операции', 'Возврат подтверждён', self::REFUND_ID, 'Оплата подтверждена', self::PAYMENT_ID])
            ->assertSeeText('Попытки оплаты через ЮKassa')->assertSeeText('100,00 ₽');
    }

    public function test_admin_payment_history_highlights_manual_review_and_is_scoped_to_the_order(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        $otherOrder = $order->replicate()->fill(['number' => 'AB-OTHER']);
        $otherOrder->save();
        $manager = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER, 'permissions' => [User::PERMISSION_ORDERS]]);
        $url = route('admin.orders.show', $order);
        $this->actingAs($manager)->get($url)->assertOk()->assertSeeText('Платёжных записей пока нет.');

        $staleAttempt = $order->yookassaPayments()->create([
            'shop_id' => '100500', 'request_id' => (string) Str::uuid(), 'amount' => '100.00',
            'return_url' => 'https://example.test/private-return-url', 'status' => 'creating', 'created_at' => now()->subDay(),
        ]);
        $otherAttempt = $otherOrder->yookassaPayments()->create([
            'shop_id' => '100500', 'request_id' => (string) Str::uuid(), 'amount' => '100.00',
            'return_url' => 'https://example.test/other-return-url', 'status' => 'canceled',
        ]);
        app(OrderPayments::class)->confirm($otherOrder, 'sberbank', 'other-order-payment', '100.00');
        $this->artisan('orders:sync-yookassa')->assertSuccessful();

        $this->get($url)->assertOk()
            ->assertSee('<strong class="order-payment-history__review">Требуется ручная сверка</strong>', false)
            ->assertSeeText('ID запроса')->assertSee($staleAttempt->request_id)
            ->assertDontSee($otherAttempt->request_id)->assertDontSee('other-order-payment')
            ->assertDontSee('https://example.test/private-return-url');
    }

    public function test_partial_refunds_and_unverified_notifications_do_not_change_payment_status(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        $otherPayment = '23d93cac-000f-5000-8000-126628f15142';
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('succeeded')),
            self::REFUND_URL => Http::sequence()
                ->pushStatus(404)
                ->push($this->providerRefund(['amount' => ['value' => '25.00', 'currency' => 'RUB']]))
                ->push($this->providerRefund(['payment_id' => $otherPayment]))
                ->push($this->providerRefund(['amount' => ['value' => '100.00', 'currency' => 'USD']]))
                ->push($this->providerRefund(['status' => 'canceled'])),
        ]);
        $this->post($this->payUrl($order))->assertRedirect($order->customerUrl());

        $url = route('webhooks.yookassa.refunds');
        $this->postJson($url, $this->refundNotification(['payment_id' => $otherPayment]))->assertOk();
        $this->postJson($url, $this->refundNotification(['id' => 'invalid']))->assertBadRequest();
        $this->postJson($url, array_replace($this->refundNotification(), ['event' => 'payment.succeeded']))->assertOk();
        config(['services.yookassa.shop_id' => 'another-shop']);
        $this->postJson($url, $this->refundNotification())->assertOk();
        config(['services.yookassa.shop_id' => '100500']);
        Http::assertSentCount(1);

        foreach (range(1, 5) as $attempt) {
            $this->postJson($url, $this->refundNotification())->assertOk();
            $this->assertSame('paid', $order->fresh()->payment_status);
        }

        Http::assertSentCount(6);
        $this->assertDatabaseCount('order_payment_events', 1);
    }

    public function test_refund_is_retried_after_api_failure_and_pending_payment_confirmation(): void
    {
        $this->configureYookassa();
        $order = $this->order();
        Http::fake([
            self::API => fn () => Http::response($this->providerPayment('pending')),
            self::API.'/'.self::PAYMENT_ID => fn () => Http::response($this->providerPayment('succeeded')),
            self::REFUND_URL => Http::sequence()->pushStatus(500)->push($this->providerRefund())->push($this->providerRefund()),
        ]);
        $this->post($this->payUrl($order))->assertRedirect(self::CHECKOUT_URL);

        $url = route('webhooks.yookassa.refunds');
        $this->postJson($url, $this->refundNotification())->assertServiceUnavailable();
        $this->postJson($url, $this->refundNotification())->assertServiceUnavailable();
        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('order_payment_events', 0);

        $this->artisan('orders:sync-yookassa')->assertSuccessful();
        $this->postJson($url, $this->refundNotification())->assertOk();
        $this->assertSame('refunded', $order->fresh()->payment_status);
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

    private function providerPayment(string $status, bool $test = false): array
    {
        return [
            'id' => self::PAYMENT_ID,
            'status' => $status,
            'test' => $test,
            'paid' => $status === 'succeeded',
            'amount' => ['value' => '100.00', 'currency' => 'RUB'],
            'recipient' => ['account_id' => '100500'],
            'metadata' => ['attempt' => YookassaPayment::query()->sole()->request_id],
            'confirmation' => ['confirmation_url' => self::CHECKOUT_URL],
        ];
    }

    private function refundNotification(array $object = []): array
    {
        return [
            'type' => 'notification',
            'event' => 'refund.succeeded',
            'object' => array_replace(['id' => self::REFUND_ID, 'payment_id' => self::PAYMENT_ID], $object),
        ];
    }

    private function providerRefund(array $attributes = []): array
    {
        return array_replace([
            'id' => self::REFUND_ID,
            'payment_id' => self::PAYMENT_ID,
            'status' => 'succeeded',
            'amount' => ['value' => '100.00', 'currency' => 'RUB'],
        ], $attributes);
    }
}
