<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveVehicleConfiguration;
use App\Jobs\SendOrderNotification;
use App\Mail\CallbackRequested;
use App\Mail\OrderConfirmation;
use App\Mail\OrderCreated;
use App\Models\CallbackRequest;
use App\Models\InstallationService;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\Product;
use App\Models\User;
use App\Models\VehicleBodyStyle;
use App\Models\VehicleConfiguration;
use App\Models\VehicleGeneration;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Models\VehicleRoofType;
use App\Services\OrderNotifications;
use App\Support\OrderCheckoutTerms;
use App\Support\PersonalDataConsent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class OrderCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private string $checkoutSnapshot = '';

    public function test_new_orders_and_callbacks_are_assigned_to_maxim_and_claiming_preserves_the_assignment(): void
    {
        Mail::fake();
        config(['orders.default_assignee_id' => null]);
        $maxim = User::factory()->create(['name' => 'Максим', 'is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]);
        $other = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]);
        $this->post(route('cart.store', $this->product()));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()) + ['assignee_id' => $other->id])
            ->assertSessionDoesntHaveErrors()->assertRedirect(route('checkout.thanks'));
        $order = Order::query()->sole();
        $this->assertSame($maxim->id, $order->assignee_id);
        $this->post(route('callback.store'), [
            'name' => 'Покупатель', 'phone' => '+79000000000',
            'personal_data_consent' => '1', 'consent_version' => PersonalDataConsent::VERSION,
        ])->assertSessionDoesntHaveErrors()->assertRedirect();
        $callback = CallbackRequest::query()->sole();
        $this->assertSame($maxim->id, $callback->assignee_id);
        foreach ([$order, $callback] as $record) {
            $route = $record instanceof Order ? 'admin.orders.update' : 'admin.callback-requests.update';
            $this->actingAs($other)->put(route($route, $record), ['status' => 'in_progress', 'expected_status' => 'new'])
                ->assertSessionDoesntHaveErrors();
            $this->assertSame($maxim->id, $record->fresh()->assignee_id);
        }
    }

    public function test_customer_can_add_product_to_cart_and_place_delivery_order(): void
    {
        Mail::fake();
        $product = $this->product();

        $this->post(route('cart.store', $product))
            ->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee($product->name)
            ->assertSee('Оформить заказ');

        $this->post(route('checkout.store'), [
            'checkout_token' => $this->checkoutToken(),
            'checkout_snapshot' => $this->checkoutSnapshot,
            'personal_data_consent' => '1',
            'consent_version' => PersonalDataConsent::VERSION,
            'customer_name' => 'Иван Петров',
            'phone' => '+7 900 123-45-67',
            'email' => 'ivan@example.com',
            'delivery_method' => 'delivery',
            'delivery_address' => 'Пермь, ул. Пример, 1',
            'comment' => 'Позвонить после 18:00',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame('+79001234567', $order->customer->phone);
        $this->assertSame('AB-000001', $order->number);
        $this->assertSame(OrderCheckoutTerms::snapshot(), $order->checkout_terms);
        $this->assertNotNull($order->consent_accepted_at);
        $this->assertSame(PersonalDataConsent::VERSION, $order->consent_version);
        $this->assertStringContainsString('Сроки хранения и порядок прекращения обработки', $order->consent_text);
        $this->assertSame('delivery', $order->delivery_method);
        $this->assertSame('ivan@example.com', $order->email);
        $this->assertSame('Пермь, ул. Пример, 1', $order->delivery_address);
        $this->assertSame('10000.00', $order->total);
        $this->assertSame($product->name, $order->items->sole()->product_name);
        $this->assertSame('10000.00', $order->items->sole()->unit_price);
        Mail::assertSent(OrderCreated::class, fn (OrderCreated $mail) => $mail->order->is($order));
        Mail::assertSent(OrderConfirmation::class, fn (OrderConfirmation $mail) => $mail->order->is($order));
        $this->assertEmpty(session('cart.items', []));
    }

    public function test_checkout_explains_online_payment_and_delivery_cost(): void
    {
        config(['services.yookassa.shop_id' => '100500', 'services.yookassa.secret_key' => 'fixture-key']);
        $this->post(route('cart.store', $this->product()))->assertRedirect(route('cart.index'));

        $pickup = $this->get(route('checkout.create'))->assertOk()
            ->assertSee('Указанную сумму можно оплатить онлайн сразу после оформления.')
            ->assertSee('оплатите заказ в течение 15 минут после оформления.');
        $this->assertMatchesRegularExpression('/data-delivery-info="delivery"\s+hidden/', $pickup->getContent());

        $delivery = $this->withSession(['_old_input' => ['delivery_method' => 'delivery']])
            ->get(route('checkout.create'))->assertOk()
            ->assertSeeText('Доставка оплачивается отдельно. Менеджер свяжется с вами');
        $this->assertMatchesRegularExpression('/data-delivery-info="delivery"\s*>/', $delivery->getContent());
        $this->assertMatchesRegularExpression('/data-delivery-info="pickup"\s+hidden/', $delivery->getContent());

        config(['services.yookassa.shop_id' => null]);
        $this->get(route('checkout.create'))->assertOk()
            ->assertDontSee('Указанную сумму можно оплатить онлайн')
            ->assertSee('После оформления доступные товары резервируются на 15 минут без продления.');
    }

    public function test_delivery_address_is_required_for_delivery(): void
    {
        $this->post(route('cart.store', $this->product()));
        $checkoutToken = $this->checkoutToken();

        $this->from(route('checkout.create'))
            ->post(route('checkout.store'), [
                'checkout_token' => $checkoutToken,
                'checkout_snapshot' => $this->checkoutSnapshot,
                'personal_data_consent' => '1',
                'consent_version' => PersonalDataConsent::VERSION,
                'customer_name' => 'Иван Петров',
                'phone' => '+7 900 123-45-67',
                'email' => 'ivan@example.com',
                'delivery_method' => 'delivery',
            ])
            ->assertRedirect(route('checkout.create'))
            ->assertSessionHasErrors('delivery_address');
    }

    public function test_customer_can_add_installation_service_to_order(): void
    {
        Mail::fake();
        $product = $this->product();
        $service = InstallationService::query()->firstOrFail();
        $this->post(route('cart.store', $product));
        session(['cart.installation_service' => true]);

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee($service->name)
            ->assertSee('12 500 ₽');

        $this->post(route('checkout.store'), [
            'checkout_token' => $this->checkoutToken(),
            'checkout_snapshot' => $this->checkoutSnapshot,
            'personal_data_consent' => '1',
            'consent_version' => PersonalDataConsent::VERSION,
            'customer_name' => 'Иван Петров',
            'phone' => '+7 900 123-45-67',
            'email' => 'ivan@example.com',
            'delivery_method' => 'pickup',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame('12500.00', $order->total);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => null,
            'product_name' => $service->name,
            'unit_price' => '2500.00',
            'quantity' => 1,
            'total' => '2500.00',
        ]);
    }

    public function test_customer_can_add_roof_rack_with_installation_service(): void
    {
        $roofRack = $this->product();
        $roofRack->roofRack()->create();
        $service = InstallationService::query()->firstOrFail();

        $this->get(route('products.show', $roofRack))
            ->assertOk()
            ->assertSee($service->name)
            ->assertSee('Добавить установку')
            ->assertSee(route('cart.store', $roofRack));

        $this->post(route('cart.store', $roofRack), ['installation_service' => '1'])
            ->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee($roofRack->name)
            ->assertSee($service->name);
    }

    public function test_incompatible_roof_rack_requires_confirmation_for_the_selected_vehicle(): void
    {
        Mail::fake();
        $vehicle = $this->vehicle();
        $rack = $this->product();
        $rack->roofRack()->create();
        $this->post(route('cart.store', $rack))->assertRedirect(route('cart.index'));
        $checkout = $this->checkoutData($this->checkoutToken());

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $vehicle->id);
        $cart = $this->get(route('cart.index'))
            ->assertOk()
            ->assertSeeText('Не подходит для выбранного автомобиля.')
            ->assertSeeText('Подтверждаю покупку и перехожу к оформлению')
            ->assertDontSee('data-cart-checkout', escape: false);
        $confirmation = $cart->viewData('pendingCompatibilityConfirmation');

        $this->get(route('checkout.create'))->assertRedirect(route('cart.index'));
        $this->post(route('checkout.store'), $checkout)->assertRedirect(route('cart.index'));
        $this->assertDatabaseCount('orders', 0);

        $otherVehicle = $vehicle->generation->configurations()->create([
            'slug' => 'checkout-other-roof', 'display_name' => 'Другая крыша', 'is_active' => true,
        ]);
        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $otherVehicle->id)
            ->post(route('cart.confirm-compatibility'), ['confirmation' => $confirmation])
            ->assertRedirect(route('cart.index'));

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $vehicle->id)
            ->post(route('cart.confirm-compatibility'), ['confirmation' => $confirmation])
            ->assertRedirect(route('checkout.create'));
        $this->get(route('cart.index'))
            ->assertSeeText('Не подходит для выбранного автомобиля.')
            ->assertSeeText('Оформить заказ');

        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))
            ->assertRedirect(route('checkout.thanks'));
        $this->assertSame($rack->id, Order::query()->sole()->items()->sole()->product_id);
        $this->assertNull(session('cart.compatibility_confirmation'));
    }

    public function test_native_forms_allow_quantity_update_and_delivery_checkout_without_javascript(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product))->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()
            ->assertSee('<noscript><button type="submit">Обновить</button></noscript>', false);
        $this->post(route('cart.update', $product), ['_method' => 'PATCH', 'quantity' => 3])
            ->assertRedirect(route('cart.index'));
        $this->assertSame([strval($product->id) => 3], session('cart.items'));

        $response = $this->get(route('checkout.create'))->assertOk();
        $this->checkoutSnapshot = $response->viewData('checkoutSnapshot');
        $this->assertMatchesRegularExpression('/<div class="field" data-delivery-address>/', $response->getContent());
        $data = array_replace($this->checkoutData($response->viewData('checkoutToken')), ['delivery_method' => 'delivery']);
        $this->post(route('checkout.store'), $data)->assertSessionHasErrors('delivery_address');
        $this->assertDatabaseCount('orders', 0);
        $this->post(route('checkout.store'), $data + ['delivery_address' => 'Тестовый адрес, 1'])
            ->assertSessionDoesntHaveErrors()->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame('delivery', $order->delivery_method);
        $this->assertSame(3, $order->items->sole()->quantity);
        $this->assertSame('30000.00', $order->total);
    }

    public function test_cart_quantity_can_be_updated_without_page_redirect(): void
    {
        $product = $this->product();
        $this->post(route('cart.store', $product));

        $this->patchJson(route('cart.update', $product), ['quantity' => 3])
            ->assertOk()
            ->assertJson([
                'line_total' => 30000,
                'cart_total' => 30000,
                'cart_count' => 3,
            ]);

        $this->assertSame([strval($product->id) => 3], session('cart.items'));
    }

    public function test_cart_and_checkout_show_quantity_distribution_for_current_stock(): void
    {
        $product = $this->product();
        foreach ([0, -2, 3, 5, 8] as $stock) {
            // Simulate old/corrupt negative data to verify defensive rendering; normal stock writes reject it.
            DB::table('products')->where('id', $product->id)->update(['stock' => $stock]);
            $this->post(route('cart.store', $product));
            $this->patch(route('cart.update', $product), ['quantity' => 5])->assertRedirect();
            $available = min(5, max(0, $stock));
            foreach (['cart.index', 'checkout.create'] as $route) {
                $page = $this->get(route($route))->assertOk();
                $page->assertSee('data-cart-available>'.$available.'</span>', false)
                    ->assertSee('data-cart-backorder>'.(5 - $available).'</span>', false);
                $html = $page->getContent();
                $this->assertMatchesRegularExpression(
                    '/data-cart-stock-warning'.($available === 5 ? '\s+hidden' : '\s*>').'/', $html
                );
            }
        }
    }

    public function test_cart_update_returns_fresh_stock_and_allows_up_to_100_backordered_units(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $product->update(['stock' => 0]);
        $this->patchJson(route('cart.update', $product), ['quantity' => 100])
            ->assertOk()->assertJson(['stock' => 0, 'cart_count' => 100]);
        $this->patch(route('cart.update', $product), ['quantity' => 101])->assertSessionHasErrors('quantity');
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))
            ->assertSessionDoesntHaveErrors()->assertRedirect();
        $this->assertSame(100, Order::query()->sole()->items->sole()->quantity);
        $this->assertSame(0, $product->fresh()->stock);
    }

    public function test_request_terms_are_visible_throughout_checkout_and_in_customer_email(): void
    {
        Mail::fake();
        config(['services.yookassa.shop_id' => null, 'services.yookassa.secret_key' => null]);
        $product = $this->product();
        $this->post(route('cart.store', $product));
        foreach (['cart.index', 'delivery-payment'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('После оформления доступные товары резервируются на 15 минут.')
                ->assertSee('Продление невозможно.')
                ->assertSee('Онлайн-оплата пока недоступна:')
                ->assertSee('Доступные товары можно получить отдельно, не дожидаясь остальных')
                ->assertSee('Предусмотрена 100% предоплата всех товаров')
                ->assertSee('Менеджер перезвонит после оформления и оплаты')
                ->assertSee('вернём деньги за него')
                ->assertSee('Доставку оплачивает покупатель.');
        }
        $this->get(route('checkout.create'))->assertOk()
            ->assertSee($product->name)
            ->assertDontSee('Предусмотрена 100% предоплата')
            ->assertDontSee('Если товар невозможно привезти')
            ->assertDontSee('Доступные товары можно получить отдельно')
            ->assertDontSee('Онлайн-оплата пока недоступна:');
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))->assertRedirect();
        $order = Order::query()->sole();
        $this->get($order->customerUrl())->assertOk()
            ->assertSee('После оформления доступные товары резервируются на 15 минут.')
            ->assertSee('Онлайн-оплата пока недоступна:');
        $email = (new OrderConfirmation($order))->render();
        $this->assertStringContainsString('После оформления доступные товары резервируются на 15 минут.', $email);
        $this->assertStringContainsString('Продление невозможно.', $email);
        $this->assertStringContainsString('Онлайн-оплата пока недоступна:', $email);
        $this->assertStringContainsString('свяжемся с вами по телефону для подтверждения', $email);
        $this->assertStringNotContainsString('После подтверждения оплаты свяжитесь', (new OrderCreated($order))->render());
    }

    public function test_online_checkout_emails_explain_when_to_pay_and_when_to_call(): void
    {
        Mail::fake();
        config([
            'services.yookassa.shop_id' => '100500',
            'services.yookassa.secret_key' => 'fixture-key',
            'orders.notification_emails' => 'store@example.test',
        ]);

        $this->post(route('cart.store', $this->product()));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))->assertSessionDoesntHaveErrors();
        $order = Order::query()->sole();

        Mail::assertSent(OrderConfirmation::class, function (OrderConfirmation $mail) use ($order): bool {
            $html = $mail->render();
            $this->assertStringContainsString('Оплатить его можно сразу по ссылке «Открыть заказ»', $html);
            $this->assertStringContainsString('После подтверждения оплаты менеджер позвонит', $html);
            $this->assertStringContainsString($order->customerUrl(), $html);
            $this->assertStringNotContainsString('по телефону для подтверждения', $html);

            return $mail->hasTo($order->email);
        });
        Mail::assertSent(OrderCreated::class, function (OrderCreated $mail) use ($order): bool {
            $html = $mail->render();
            $this->assertStringContainsString('<strong>Статус оплаты:</strong> Не оплачен', $html);
            $this->assertStringContainsString('После подтверждения оплаты свяжитесь с покупателем', $html);
            $this->assertStringContainsString(route('admin.orders.show', $order), $html);
            $this->assertStringNotContainsString($order->access_token, $html);

            return $mail->order->is($order) && $mail->hasTo('store@example.test');
        });

        $order->forceFill(['payment_status' => 'paid'])->save();
        $buyerEmail = (new OrderConfirmation($order))->render();
        $storeEmail = (new OrderCreated($order))->render();
        $this->assertStringContainsString('Оплата подтверждена.', $buyerEmail);
        $this->assertStringNotContainsString('Оплатить его можно сразу', $buyerEmail);
        $this->assertStringContainsString('<strong>Статус оплаты:</strong> Оплачен', $storeEmail);
        $this->assertStringNotContainsString('После подтверждения оплаты свяжитесь', $storeEmail);
    }

    public function test_cart_shows_recently_viewed_products(): void
    {
        $firstProduct = $this->product();
        $secondProduct = Product::query()->create([
            'name' => 'Просмотренный товар', 'slug' => 'recent-product', 'price' => 15000, 'stock' => 1, 'is_active' => true,
        ]);

        $this->withSession(['recently_viewed_products' => [$secondProduct->id, $firstProduct->id]])
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Товары, просмотренные ранее')
            ->assertSee($secondProduct->name)
            ->assertSee($firstProduct->name);
    }

    public function test_order_keeps_price_snapshot_when_catalog_price_changes(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $product->update(['price' => 12500]);

        $this->post(route('checkout.store'), [
            'checkout_token' => $this->checkoutToken(),
            'checkout_snapshot' => $this->checkoutSnapshot,
            'personal_data_consent' => '1',
            'consent_version' => PersonalDataConsent::VERSION,
            'customer_name' => 'Иван Петров',
            'phone' => '+7 900 123-45-67',
            'email' => 'ivan@example.com',
            'delivery_method' => 'pickup',
        ]);

        $this->assertSame('12500.00', Order::query()->firstOrFail()->items->sole()->unit_price);
    }

    public function test_administrator_can_process_order(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $order = Order::query()->create([
            'number' => 'AB-000001', 'customer_name' => 'Иван Петров', 'phone' => '+79001234567', 'email' => 'ivan@example.com',
            'delivery_method' => 'pickup', 'status' => Order::STATUS_NEW, 'total' => 10000,
        ]);

        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertOk()->assertSee($order->number)->assertSee('Новый');
        $this->actingAs($admin)->put(route('admin.orders.update', $order), ['status' => Order::STATUS_IN_PROGRESS, 'expected_status' => Order::STATUS_NEW])
            ->assertRedirect(route('admin.orders.show', $order));
        $this->put(route('admin.orders.update', $order), ['status' => Order::STATUS_CONFIRMED, 'expected_status' => Order::STATUS_IN_PROGRESS])
            ->assertRedirect(route('admin.orders.show', $order));

        $this->assertSame(Order::STATUS_CONFIRMED, $order->fresh()->status);
    }

    public function test_changed_price_requires_confirmation_and_retries_return_the_same_order(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $token = $this->checkoutToken();
        $original = $this->checkoutData($token);
        $original['comment'] = 'Позвонить вечером';
        $original['delivery_method'] = 'delivery';
        $original['delivery_address'] = 'Пермь, Ленина, 1';
        $product->update(['price' => '12500.50']);

        // Repeated submissions of the old form must not accept new conditions.
        foreach ([1, 2] as $attempt) {
            $this->post(route('checkout.store'), $original)->assertRedirect(route('checkout.create'));
            $this->assertDatabaseCount('orders', 0);
        }
        Mail::assertNothingOutgoing();
        $this->assertDatabaseCount('order_notifications', 0);

        $page = $this->get(route('checkout.create'))->assertOk()
            ->assertSee('10 000,00 ₽ → 12 500,50 ₽')
            ->assertSee('Новая сумма товаров и услуг')
            ->assertSee('Подтвердить изменения и оформить заказ')
            ->assertSee('Позвонить вечером')->assertSee('Пермь, Ленина, 1');
        $this->assertSame($token, $page->viewData('checkoutToken'));
        $confirmed = array_replace($original, ['checkout_snapshot' => $page->viewData('checkoutSnapshot')]);

        $this->post(route('checkout.store'), $confirmed)->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame('12500.50', $order->total);
        $this->get($order->customerUrl())->assertOk()->assertSee('12 500,50 ₽');
        $this->assertSame('12500.50', $order->items->sole()->unit_price);
        foreach ([$confirmed, $original, $confirmed] as $retry) {
            $this->post(route('checkout.store'), $retry)->assertRedirect(route('checkout.thanks'));
        }
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        Mail::assertSent(OrderCreated::class, 1);
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_price_decrease_and_changes_after_reconfirmation_require_another_confirmation(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $data = $this->checkoutData($this->checkoutToken());
        foreach (['9000.00', '8500.25'] as $price) {
            $product->update(['price' => $price]);
            $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
            $this->assertDatabaseCount('orders', 0);
            $page = $this->get(route('checkout.create'))->assertOk()->assertSee('Условия заказа изменились');
            $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        }
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertSame('8500.25', Order::query()->sole()->total);
    }

    public function test_cart_quantity_and_new_items_are_explicitly_reconfirmed(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $data = $this->checkoutData($this->checkoutToken());
        $this->patch(route('cart.update', $product), ['quantity' => 3]);
        $extra = Product::query()->create([
            'name' => 'Дополнительный товар', 'slug' => 'extra', 'price' => '0.10', 'stock' => 2, 'is_active' => true,
        ]);
        $this->post(route('cart.store', $extra));
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $this->assertDatabaseCount('orders', 0);
        $page = $this->get(route('checkout.create'))->assertOk()
            ->assertSee('количество: 1 → 3')->assertSee('Дополнительный товар — добавлено');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertSame('30000.10', Order::query()->sole()->total);
        $this->assertDatabaseCount('order_items', 2);
    }

    public function test_unavailable_item_is_reported_even_if_cart_has_already_cleaned_it(): void
    {
        Mail::fake();
        $product = $this->product();
        $extra = Product::query()->create([
            'name' => 'Оставшийся товар', 'slug' => 'remaining', 'price' => 100, 'stock' => 2, 'is_active' => true,
        ]);
        $this->post(route('cart.store', $product));
        $this->post(route('cart.store', $extra));
        $data = $this->checkoutData($this->checkoutToken());
        $product->update(['is_active' => false]);
        $this->get(route('cart.index'))->assertOk();
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $this->assertDatabaseCount('orders', 0);
        $page = $this->get(route('checkout.create'))->assertOk()->assertSee($product->name.' — больше недоступен');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertSame($extra->id, Order::query()->sole()->items->sole()->product_id);
    }

    public function test_stock_change_to_backorder_requires_confirmation_without_forbidding_order(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $data = $this->checkoutData($this->checkoutToken());
        $product->update(['stock' => 0]);
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $this->assertDatabaseCount('orders', 0);
        $page = $this->get(route('checkout.create'))->assertOk()->assertSee('наличие: в наличии 1 шт. → под заказ');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_installation_price_and_unavailability_are_reconfirmed(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $service = InstallationService::query()->firstOrFail();
        session(['cart.installation_service' => true]);
        $data = $this->checkoutData($this->checkoutToken());
        $service->update(['price' => '3000.00']);
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $page = $this->get(route('checkout.create'))->assertOk()->assertSee('2 500,00 ₽ → 3 000,00 ₽');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $service->update(['is_available' => false]);
        $this->get(route('cart.index'))->assertOk();
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $this->assertDatabaseCount('orders', 0);
        $page = $this->get(route('checkout.create'))->assertOk()->assertSee($service->name.' — больше недоступна');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertDatabaseCount('order_items', 1);
        $this->assertSame('10000.00', Order::query()->sole()->total);
    }

    public function test_opening_another_tab_does_not_accept_changes_in_the_first_tab(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $firstTab = $this->checkoutData($this->checkoutToken());
        $product->update(['price' => 12000]);
        $secondTab = $this->checkoutData($this->checkoutToken());
        $this->post(route('checkout.store'), $firstTab)->assertRedirect(route('checkout.create'));
        $this->assertDatabaseCount('orders', 0);
        $this->post(route('checkout.store'), $secondTab)->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_missing_tampered_and_foreign_snapshots_cannot_create_order(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $data = $this->checkoutData($this->checkoutToken());
        foreach ([null, 'tampered', substr($data['checkout_snapshot'], 0, -4).'AAAA'] as $snapshot) {
            $this->post(route('checkout.store'), array_replace($data, ['checkout_snapshot' => $snapshot]))
                ->assertSessionHasErrors('checkout_snapshot');
        }
        session(['checkout.token' => (string) Str::uuid()]);
        $data['checkout_token'] = session('checkout.token');
        $this->post(route('checkout.store'), $data)->assertSessionHasErrors('checkout_snapshot');
        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_validation_errors_do_not_hide_new_price_or_accept_it_implicitly(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $data = $this->checkoutData($this->checkoutToken());
        $product->update(['price' => 11000]);
        $data['delivery_method'] = 'delivery';
        $this->from(route('checkout.create'))->post(route('checkout.store'), $data)
            ->assertSessionHasErrors('delivery_address');
        $page = $this->get(route('checkout.create'))->assertOk()
            ->assertSee('10 000,00 ₽ → 11 000,00 ₽')
            ->assertSee('Подтвердить изменения и оформить заказ');
        $this->assertDatabaseCount('orders', 0);
        $data['delivery_address'] = 'Пермь, Ленина, 1';
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertSame('11000.00', Order::query()->sole()->total);
    }

    public function test_selected_installation_addition_and_removal_require_confirmation(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $data = $this->checkoutData($this->checkoutToken());
        session(['cart.installation_service' => true]);
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $page = $this->get(route('checkout.create'))->assertOk()->assertSee(' — добавлено: 1 шт.');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->delete(route('cart.installation-service.destroy'));
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $page = $this->get(route('checkout.create'))->assertOk()->assertSee('услуга установки удалена из корзины');
        $this->assertDatabaseCount('orders', 0);
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_disabled_last_product_is_reported_and_cannot_be_confirmed_as_empty_order(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $data = $this->checkoutData($this->checkoutToken());
        $product->update(['is_active' => false]);
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $page = $this->get(route('checkout.create'))->assertOk()
            ->assertSee($product->name.' — больше недоступен.')
            ->assertSee('В заказе не осталось доступных товаров.');
        $data['checkout_snapshot'] = $page->viewData('checkoutSnapshot');
        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.create'));
        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_checkout_goal_is_only_rendered_once_on_the_token_free_thanks_page(): void
    {
        Mail::fake();
        config(['services.yandex_metrika.counter_id' => 123456]);
        $this->post(route('cart.store', $this->product()));
        $data = $this->checkoutData($this->checkoutToken());

        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.thanks'));
        $order = Order::query()->sole();
        $this->get(route('home'))->assertDontSee('"order_created"', false);
        $this->get(route('checkout.thanks'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertViewHas('checkoutGoal', [
                'name' => 'order_created', 'params' => ['order_price' => 10000.0, 'currency' => 'RUB'],
            ])
            ->assertSee('"goal":"order_created"', false)
            ->assertSee('"params":{"order_price":10000,"currency":"RUB"}', false)
            ->assertSee(route('checkout.open-order'), false)
            ->assertDontSee($order->access_token)
            ->assertDontSee($order->checkout_token)
            ->assertDontSee($order->number)
            ->assertDontSee($order->email)
            ->assertDontSee($order->phone)
            ->assertDontSee($order->customer_name);

        $this->get(route('checkout.thanks'))->assertOk()
            ->assertViewHas('checkoutGoal', null)->assertDontSee('"order_created"', false);
        $this->get(route('checkout.open-order'))->assertRedirect($order->customerUrl())
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($order->customerUrl())->assertOk()->assertDontSee('metrika-config', false);

        $this->post(route('checkout.store'), $data)->assertRedirect(route('checkout.thanks'));
        $this->get(route('checkout.thanks'))->assertOk()
            ->assertViewHas('checkoutGoal', null)->assertDontSee('"order_created"', false);
        $this->assertDatabaseCount('orders', 1);
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_checkout_reuses_token_across_tabs_and_refreshes(): void
    {
        $this->post(route('cart.store', $this->product()));
        $token = $this->checkoutToken();

        $this->assertSame($token, $this->checkoutToken());
        $this->get(route('checkout.create'))->assertSee('value="'.$token.'"', false);
    }

    public function test_repeated_submission_returns_existing_order_without_sending_more_emails(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $data = $this->checkoutData($this->checkoutToken());

        $this->post(route('checkout.store'), $data)->assertRedirect();
        $order = Order::query()->sole();

        $this->post(route('checkout.store'), $data)
            ->assertRedirect(route('checkout.thanks'));

        // A request that started concurrently may still contain the original cart.
        $this->withSession(['cart.items' => [(string) $product->id => 1]])
            ->post(route('checkout.store'), $data)
            ->assertRedirect(route('checkout.thanks'));

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        Mail::assertSent(OrderCreated::class, 1);
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_new_checkout_after_completed_order_gets_new_token(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $firstToken = $this->checkoutToken();
        $this->post(route('checkout.store'), $this->checkoutData($firstToken))->assertRedirect();

        $this->post(route('cart.store', $product));
        $secondToken = $this->checkoutToken();
        $this->assertNotSame($firstToken, $secondToken);

        $this->post(route('checkout.store'), $this->checkoutData($firstToken))
            ->assertSessionHasErrors('checkout_token');
        $this->assertDatabaseCount('orders', 1);

        $this->post(route('checkout.store'), $this->checkoutData($secondToken))->assertRedirect();
        $this->assertDatabaseCount('orders', 2);
    }

    public function test_checkout_requires_token_issued_to_current_session(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $token = $this->checkoutToken();

        foreach ([null, 'invalid-token', (string) Str::uuid()] as $invalidToken) {
            $data = $this->checkoutData($token);
            $data['checkout_token'] = $invalidToken;
            $this->post(route('checkout.store'), $data)->assertSessionHasErrors('checkout_token');
        }

        $this->withSession(['checkout.token' => (string) Str::uuid()])
            ->post(route('checkout.store'), $this->checkoutData($token))
            ->assertSessionHasErrors('checkout_token');

        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_invalid_order_can_be_corrected_without_changing_checkout_token(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $token = $this->checkoutToken();
        $data = $this->checkoutData($token);
        $data['delivery_method'] = 'delivery';

        $this->post(route('checkout.store'), $data)->assertSessionHasErrors('delivery_address');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame($token, $this->checkoutToken());

        $data['delivery_address'] = 'Пермь, ул. Пример, 1';
        $this->post(route('checkout.store'), $data)->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_database_prevents_duplicate_checkout_tokens(): void
    {
        $token = (string) Str::uuid();
        $order = $this->order('AB-000001', Order::STATUS_NEW);
        $order->update(['checkout_token' => $token]);

        $this->expectException(UniqueConstraintViolationException::class);

        Order::query()->create([
            ...$this->checkoutData($token),
            'total' => 10000,
        ]);
    }

    public function test_order_saves_selected_vehicle_and_displays_snapshot_in_admin(): void
    {
        Mail::fake();
        $vehicle = $this->vehicle();
        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $vehicle->id)
            ->withCookie(ResolveVehicleConfiguration::YEAR_COOKIE_NAME, '2023');
        $this->post(route('cart.store', $this->product()));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))
            ->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame([
            'configuration_id' => $vehicle->id,
            'label' => 'Тестовая марка Тестовая модель 2023',
            'make' => 'Тестовая марка',
            'model' => 'Тестовая модель',
            'generation' => 'II поколение',
            'configuration' => 'Универсал с рейлингами',
            'body_style' => 'Универсал',
            'roof_type' => 'Интегрированные рейлинги',
            'year' => 2023,
        ], $order->vehicle_snapshot);

        $vehicle->generation->vehicleModel->make->update(['name' => 'Новое название марки']);
        $vehicle->delete();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertOk()->assertSee('Тестовая марка Тестовая модель 2023');
        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Тестовая марка Тестовая модель 2023')
            ->assertSee('II поколение')
            ->assertSee('Универсал с рейлингами')
            ->assertSee('Интегрированные рейлинги')
            ->assertDontSee('Новое название марки');
    }

    public function test_order_without_selected_vehicle_has_no_snapshot(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()) + [
            'vehicle_snapshot' => ['label' => 'Подставленный автомобиль'],
        ])
            ->assertRedirect();

        $order = Order::query()->sole();
        $this->assertNull($order->vehicle_snapshot);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.orders.index'))->assertOk()->assertSee('Не указан');
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Не указан');
    }

    public function test_checkout_honeypot_rejects_order_without_consuming_token(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $token = $this->checkoutToken();

        $this->post(route('checkout.store'), $this->checkoutData($token) + ['website' => 'spam'])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame($token, $this->checkoutToken());
        Mail::assertNothingOutgoing();
    }

    public function test_checkout_with_empty_cart_does_not_create_order(): void
    {
        Mail::fake();
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $token = $this->checkoutToken();
        $this->delete(route('cart.destroy', $product));

        $this->post(route('checkout.store'), $this->checkoutData($token))
            ->assertRedirect(route('checkout.create'));

        $this->get(route('checkout.create'))->assertOk()
            ->assertSee('В заказе не осталось доступных товаров.')
            ->assertSee('disabled', false);

        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_order_ignores_unavailable_vehicle_and_invalid_year(): void
    {
        Mail::fake();
        $vehicle = $this->vehicle();
        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $vehicle->id)
            ->withCookie(ResolveVehicleConfiguration::YEAR_COOKIE_NAME, '1900');
        $product = $this->product();
        $this->post(route('cart.store', $product));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))->assertRedirect();

        $order = Order::query()->sole();
        $this->assertNull($order->vehicle_snapshot['year']);
        $this->assertSame('Тестовая марка Тестовая модель 2021–2025', $order->vehicle_snapshot['label']);

        $vehicle->update(['is_active' => false]);
        $this->post(route('cart.store', $product));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))->assertRedirect();
        $this->assertNull(Order::query()->latest('id')->firstOrFail()->vehicle_snapshot);
    }

    public function test_administrator_can_filter_orders_by_status(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $newOrder = $this->order('AB-000001', Order::STATUS_NEW);
        $confirmedOrder = $this->order('AB-000002', Order::STATUS_CONFIRMED);

        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['status' => Order::STATUS_CONFIRMED]))
            ->assertOk()
            ->assertSee($confirmedOrder->number)
            ->assertDontSee($newOrder->number);
    }

    public function test_administrator_sees_order_statistics_on_dashboard(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->order('AB-000001', Order::STATUS_NEW);
        $this->order('AB-000002', Order::STATUS_NEW);
        $this->order('AB-000003', Order::STATUS_COMPLETED);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Статистика по заказам')
            ->assertSee('Новый')
            ->assertSee('Завершён')
            ->assertSee('На сумму: 20 000 ₽')
            ->assertSee(route('admin.orders.index', ['status' => Order::STATUS_NEW]), false);
    }

    public function test_customer_can_request_a_callback(): void
    {
        Mail::fake();

        $this->from(route('home'))
            ->post(route('callback.store'), ['name' => 'Иван Петров', 'phone' => '+7 900 123-45-67', 'personal_data_consent' => '1', 'consent_version' => PersonalDataConsent::VERSION])
            ->assertRedirect(route('home'));

        $callbackRequest = CallbackRequest::query()->sole();
        $this->assertSame('Иван Петров', $callbackRequest->name);
        $this->assertSame('+79001234567', $callbackRequest->phone);
        $this->assertSame(CallbackRequest::STATUS_NEW, $callbackRequest->status);
        Mail::assertSent(CallbackRequested::class, fn (CallbackRequested $mail) => $mail->callbackRequest->is($callbackRequest));
    }

    public function test_administrator_can_process_callback_request(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $callbackRequest = CallbackRequest::query()->create(['name' => 'Иван Петров', 'phone' => '+79001234567']);

        $this->actingAs($admin)
            ->get(route('admin.callback-requests.index'))
            ->assertOk()
            ->assertSee($callbackRequest->name);
        $this->actingAs($admin)
            ->put(route('admin.callback-requests.update', $callbackRequest), ['status' => CallbackRequest::STATUS_IN_PROGRESS, 'expected_status' => CallbackRequest::STATUS_NEW])
            ->assertRedirect(route('admin.callback-requests.show', $callbackRequest));

        $this->assertSame(CallbackRequest::STATUS_IN_PROGRESS, $callbackRequest->fresh()->status);
    }

    public function test_queue_failure_does_not_fail_checkout_or_block_other_notification(): void
    {
        Mail::fake();
        $attempts = 0;
        Bus::shouldReceive('dispatch')->twice()->andReturnUsing(function (SendOrderNotification $job) use (&$attempts) {
            if (++$attempts === 1) {
                throw new RuntimeException('Queue unavailable');
            }

            $job->handle();
        });
        $this->post(route('cart.store', $this->product()));
        $data = $this->checkoutData($this->checkoutToken());

        $response = $this->post(route('checkout.store'), $data);
        $response->assertRedirect(route('checkout.thanks'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertEmpty(session('cart.items', []));
        $this->assertDatabaseHas('order_notifications', ['type' => 'order_created', 'queued_at' => null, 'sent_at' => null]);
        Mail::assertSent(OrderConfirmation::class, 1);
        $response = $this->post(route('checkout.store'), $data);
        $response->assertRedirect(route('checkout.thanks'));
        $this->assertDatabaseCount('order_notifications', 2);
    }

    public function test_customer_notification_queue_failure_keeps_order_successful(): void
    {
        Mail::fake();
        $attempts = 0;
        Bus::shouldReceive('dispatch')->twice()->andReturnUsing(function (SendOrderNotification $job) use (&$attempts) {
            if (++$attempts === 2) {
                throw new RuntimeException('Queue unavailable');
            }

            $job->handle();
        });
        $this->post(route('cart.store', $this->product()));
        $response = $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()));
        $response->assertRedirect(route('checkout.thanks'));

        Mail::assertSent(OrderCreated::class, 1);
        $this->assertDatabaseHas('order_notifications', ['type' => 'order_confirmation', 'queued_at' => null, 'sent_at' => null]);
    }

    public function test_pending_notifications_can_be_recovered_without_resending_delivered_mail(): void
    {
        Mail::fake();
        $order = $this->order('AB-000001', Order::STATUS_NEW);
        app(OrderNotifications::class)->recordOrder($order);
        $notification = OrderNotification::query()->firstOrFail();
        (new SendOrderNotification($notification->id))->handle();

        $this->artisan('orders:dispatch-notifications')->assertSuccessful();
        $this->artisan('orders:dispatch-notifications')->assertSuccessful();
        (new SendOrderNotification($notification->id))->handle();

        Mail::assertSent(OrderCreated::class, 1);
        Mail::assertSent(OrderConfirmation::class, 1);
        $this->assertSame(2, OrderNotification::query()->whereNotNull('sent_at')->count());
    }

    public function test_database_queue_stores_separate_jobs_and_recovery_does_not_duplicate_them(): void
    {
        config(['queue.default' => 'database']);
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))->assertRedirect();

        $this->assertDatabaseCount('jobs', 2);
        $this->assertSame(2, OrderNotification::query()->whereNotNull('queued_at')->whereNull('sent_at')->count());
        $this->artisan('orders:dispatch-notifications')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 2);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        Mail::assertSent(OrderCreated::class, 1);
        Mail::assertSent(OrderConfirmation::class, 1);
    }

    public function test_manager_recipient_list_is_deduplicated_and_sent_separately(): void
    {
        Mail::fake();
        config(['orders.notification_emails' => ' One@example.com, two@example.com,one@example.com, ']);
        $this->post(route('cart.store', $this->product()));
        $this->post(route('checkout.store'), $this->checkoutData($this->checkoutToken()))->assertRedirect();

        Mail::assertSent(OrderCreated::class, 2);
        Mail::assertSent(OrderCreated::class, fn ($mail) => $mail->hasTo('one@example.com') && count($mail->to) === 1);
        Mail::assertSent(OrderCreated::class, fn ($mail) => $mail->hasTo('two@example.com') && count($mail->to) === 1);
        $this->assertDatabaseCount('order_notifications', 3);
    }

    public function test_callback_queue_failure_keeps_request_and_notification(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
        $this->from(route('home'))->post(route('callback.store'), ['name' => 'Иван', 'phone' => '+7 900 123-45-67', 'personal_data_consent' => '1', 'consent_version' => PersonalDataConsent::VERSION])
            ->assertRedirect(route('home'))->assertSessionHas('callback_success');

        $this->assertDatabaseCount('callback_requests', 1);
        $this->assertDatabaseHas('order_notifications', ['type' => 'callback_requested', 'queued_at' => null]);
    }

    public function test_delivery_failure_remains_retryable_and_is_visible_after_final_failure(): void
    {
        $order = $this->order('AB-000001', Order::STATUS_NEW);
        app(OrderNotifications::class)->recordOrder($order);
        $notification = OrderNotification::query()->firstOrFail();
        $notification->update(['queued_at' => now()]);
        $job = new SendOrderNotification($notification->id);
        Mail::shouldReceive('getDefaultDriver')->andReturn('array');
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP unavailable'));

        try {
            $job->handle();
            $this->fail('Delivery exception must reach the worker for retry.');
        } catch (RuntimeException $exception) {
            $this->assertSame('SMTP unavailable', $exception->getMessage());
        }
        $this->assertNull($notification->fresh()->sent_at);
        $job->failed(new RuntimeException('SMTP unavailable'));
        $this->assertNotNull($notification->fresh()->failed_at);
        $this->artisan('orders:notification-status')->assertFailed();

        Mail::fake();
        $job->handle();
        $this->assertNotNull($notification->fresh()->sent_at);
        $this->assertNull($notification->fresh()->failed_at);
        Mail::assertSent(OrderCreated::class, 1);
    }

    public function test_worker_retries_smtp_failures_and_records_exhausted_job(): void
    {
        config(['queue.default' => 'database']);
        $order = $this->order('AB-000001', Order::STATUS_NEW);
        app(OrderNotifications::class)->recordOrder($order);
        app(OrderNotifications::class)->dispatchPending(limit: 1);
        $notification = OrderNotification::query()->firstOrFail();
        Mail::shouldReceive('to')->twice()->andThrow(new RuntimeException('SMTP unavailable'));

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $queued = DB::table('jobs')->first();
        $this->assertSame(1, $queued->attempts);
        $this->assertGreaterThanOrEqual(now()->timestamp + 59, $queued->available_at);
        $this->assertNull($notification->fresh()->sent_at);
        $this->assertNull($notification->fresh()->failed_at);
        $this->assertDatabaseCount('failed_jobs', 0);

        DB::table('jobs')->update(['attempts' => 4, 'available_at' => now()->timestamp]);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertNotNull($notification->fresh()->failed_at);

        Mail::shouldReceive('getDefaultDriver')->andReturn('array');
        Mail::fake();
        $uuid = DB::table('failed_jobs')->value('uuid');
        $this->artisan('queue:retry', ['id' => [$uuid]])->assertSuccessful();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertNotNull($notification->fresh()->sent_at);
        $this->assertNull($notification->fresh()->failed_at);
        Mail::assertSent(OrderCreated::class, 1);
    }

    public function test_notification_monitoring_detects_old_pending_notifications(): void
    {
        $this->artisan('orders:notification-status')->assertSuccessful();
        $order = $this->order('AB-000001', Order::STATUS_NEW);
        app(OrderNotifications::class)->recordOrder($order);
        $this->travel(16)->minutes();
        $this->artisan('orders:notification-status')->assertFailed();
        $this->artisan('orders:notification-status', ['--max-age' => 30])->assertSuccessful();
    }

    public function test_checkout_requires_explicit_consent_to_current_version_and_ignores_forged_evidence(): void
    {
        Mail::fake();
        $this->post(route('cart.store', $this->product()));
        $data = $this->checkoutData($this->checkoutToken());
        $this->get(route('checkout.create'))->assertSee('id="checkout-consent"', false)
            ->assertDontSee('id="checkout-consent" name="personal_data_consent" type="checkbox" value="1" required checked', false);

        foreach ([null, '0', 'false'] as $value) {
            $this->post(route('checkout.store'), array_replace($data, ['personal_data_consent' => $value]))
                ->assertSessionHasErrors('personal_data_consent');
        }
        foreach ([null, 'outdated'] as $version) {
            $this->post(route('checkout.store'), array_replace($data, ['consent_version' => $version]))
                ->assertSessionHasErrors('consent_version');
        }
        $this->assertDatabaseCount('orders', 0);
        $this->travelTo(now()->startOfSecond());
        $this->post(route('checkout.store'), $data + ['consent_accepted_at' => '2000-01-01', 'consent_text' => 'Forged'])
            ->assertSessionDoesntHaveErrors()->assertRedirect();
        $order = Order::query()->sole();
        $this->assertTrue($order->consent_accepted_at->equalTo(now()));
        $this->assertSame(PersonalDataConsent::attributes()['consent_text'], $order->consent_text);
    }

    private function order(string $number, string $status): Order
    {
        return Order::query()->create([
            'number' => $number,
            'customer_name' => 'Иван Петров',
            'phone' => '+79001234567',
            'email' => 'ivan@example.com',
            'delivery_method' => 'pickup',
            'status' => $status,
            'total' => 10000,
        ]);
    }

    private function product(): Product
    {
        return Product::query()->create([
            'name' => 'Тестовый автобокс', 'slug' => 'test-autobox', 'price' => 10000, 'stock' => 1, 'is_active' => true,
        ]);
    }

    private function checkoutToken(): string
    {
        $response = $this->get(route('checkout.create'))->assertOk();
        $this->checkoutSnapshot = $response->viewData('checkoutSnapshot');

        return $response->viewData('checkoutToken');
    }

    /** @return array<string, string> */
    private function checkoutData(string $token): array
    {
        return [
            'checkout_token' => $token,
            'checkout_snapshot' => $this->checkoutSnapshot,
            'personal_data_consent' => '1',
            'consent_version' => PersonalDataConsent::VERSION,
            'customer_name' => 'Иван Петров',
            'phone' => '+7 900 123-45-67',
            'email' => 'ivan@example.com',
            'delivery_method' => 'pickup',
        ];
    }

    private function vehicle(): VehicleConfiguration
    {
        $make = VehicleMake::query()->create(['name' => 'Тестовая марка', 'slug' => 'checkout-make', 'is_active' => true]);
        $model = VehicleModel::query()->create(['vehicle_make_id' => $make->id, 'name' => 'Тестовая модель', 'slug' => 'checkout-model', 'is_active' => true]);
        $generation = VehicleGeneration::query()->create([
            'vehicle_model_id' => $model->id, 'name' => 'II поколение', 'slug' => 'checkout-generation',
            'year_from' => 2021, 'year_to' => 2025, 'is_active' => true,
        ]);
        $body = VehicleBodyStyle::query()->create(['name' => 'Универсал', 'slug' => 'checkout-wagon', 'is_active' => true]);
        $roof = VehicleRoofType::query()->create(['name' => 'Интегрированные рейлинги', 'slug' => 'checkout-rails', 'is_active' => true]);

        return VehicleConfiguration::query()->create([
            'vehicle_generation_id' => $generation->id,
            'vehicle_body_style_id' => $body->id,
            'vehicle_roof_type_id' => $roof->id,
            'slug' => 'checkout-configuration', 'display_name' => 'Универсал с рейлингами', 'is_active' => true,
        ])->load(['generation.vehicleModel.make', 'bodyStyle', 'roofType']);
    }
}
