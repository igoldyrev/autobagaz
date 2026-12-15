<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\YookassaPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminOrderArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_search_restore_and_audit_keep_the_order_accessible(): void
    {
        Http::fake();
        $manager = $this->manager();
        $order = $this->order('AB-ARCHIVE-001');
        $this->actingAs($manager)->post(route('admin.orders.archive.store', $order))
            ->assertRedirect(route('admin.orders.show', $order))->assertSessionDoesntHaveErrors();
        $this->assertNotNull($order->fresh()->archived_at);
        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);
        $this->get(route('admin.orders.index'))->assertOk()->assertDontSee($order->number);
        foreach (['archive-001', '8 (900) 000-00-01', 'BUYER@example.com'] as $search) {
            $this->get(route('admin.orders.archive', ['search' => $search]))->assertOk()->assertSee($order->number);
        }
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Вернуть из архива')
            ->assertSee('История изменений')->assertSee('Заказ перенесён в архив');
        $this->get($order->customerUrl())->assertOk()->assertSee($order->number);
        $this->get(route('admin.dashboard'))->assertOk()->assertViewHas('orderStatistics',
            fn ($stats) => $stats->firstWhere('label', $order->statusLabel())['total'] === 0);

        $this->delete(route('admin.orders.archive.destroy', $order))->assertRedirect(route('admin.orders.show', $order));
        $this->assertNull($order->fresh()->archived_at);
        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);
        $this->get(route('admin.orders.index'))->assertSee($order->number);
        $this->get(route('admin.orders.archive'))->assertDontSee($order->number);
        $this->get(route('admin.dashboard'))->assertViewHas('orderStatistics',
            fn ($stats) => $stats->firstWhere('label', $order->statusLabel())['total'] === 1);
        foreach (['Заказ перенесён в архив', 'Заказ возвращён из архива'] as $description) {
            $this->assertDatabaseHas('admin_activity_logs', [
                'user_id' => $manager->id, 'subject_type' => 'order', 'subject_id' => $order->id, 'description' => $description,
            ]);
        }
        Http::assertNothingSent();
    }

    public function test_dashboard_lists_five_latest_non_archived_orders_and_respects_permissions(): void
    {
        foreach (range(1, 6) as $index) {
            $this->order('AB-LATEST-'.$index, $index === 6 ? Order::STATUS_IN_PROGRESS : Order::STATUS_NEW);
        }
        $this->order('AB-ARCHIVED')->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->manager())->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['AB-LATEST-6', 'AB-LATEST-5', 'AB-LATEST-4', 'AB-LATEST-3', 'AB-LATEST-2'])
            ->assertDontSee('AB-LATEST-1')->assertDontSee('AB-ARCHIVED')
            ->assertViewHas('metrics', fn ($metrics) => array_column($metrics, 'count') === [5, 1, 0, 0])
            ->assertSee(route('admin.orders.index', ['mine' => 1]), false)
            ->assertDontSee('Последние изменения')->assertDontSee('Статистика по товарам');

        $editor = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER, 'permissions' => [User::PERMISSION_PRODUCTS]]);
        $this->actingAs($editor)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Статистика по товарам')->assertDontSee('Последние заказы')
            ->assertDontSee('AB-LATEST-6')->assertDontSee('Мои заказы')->assertDontSee('Перезвонить');
    }

    public function test_bulk_preview_and_submission_report_each_blocked_order(): void
    {
        Http::fake();
        $ready = $this->order('AB-READY', Order::STATUS_CANCELLED);
        $reserved = $this->order('AB-RESERVED');
        $review = $this->order('AB-REVIEW');
        $pending = $this->order('AB-PENDING');
        $creating = $this->order('AB-CREATING');
        $open = $this->order('AB-OPEN', Order::STATUS_NEW);
        $product = Product::query()->create(['name' => 'Багажник', 'slug' => 'archive-rack', 'price' => 100, 'stock' => 2]);
        $ready->reservations()->create(['product_id' => $product->id, 'quantity' => 1, 'state' => 'active', 'expires_at' => now()->subMinute()]);
        $reserved->reservations()->create(['product_id' => $product->id, 'quantity' => 1, 'state' => 'paid']);
        $this->payment($review, 'review');
        $this->payment($pending, 'pending');
        $this->payment($creating, 'creating');

        $orders = collect([$ready, $reserved, $review, $pending, $creating, $open]);
        $selection = ['records' => $orders->pluck('id')->all()];
        $this->actingAs($this->manager())->post(route('admin.orders.archive.preview'), $selection)
            ->assertOk()->assertSeeInOrder($orders->pluck('number')->all())
            ->assertSee('AB-RESERVED — У заказа есть действующий резерв.');
        $this->assertDatabaseCount('admin_activity_logs', 0);
        $response = $this->post(route('admin.orders.archive.selected'), $selection);
        $response->assertRedirect(route('admin.orders.index'))->assertSessionHas('archive_errors', [
            'AB-RESERVED — У заказа есть действующий резерв.',
            'AB-REVIEW — Платёж требует ручной сверки.',
            'AB-PENDING — Оплата по заказу ещё не завершена.',
            'AB-CREATING — Оплата по заказу ещё не завершена.',
            'AB-OPEN — Архивировать можно только завершённый или отменённый заказ.',
        ]);
        $this->get(route('admin.orders.index'))->assertSee('AB-RESERVED — У заказа есть действующий резерв.');
        $this->assertSame([$ready->id], Order::query()->whereNotNull('archived_at')->pluck('id')->all());
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame('active', $ready->reservations()->sole()->state);
        Http::assertNothingSent();
    }

    public function test_refund_verification_uses_read_only_requests_and_webhook_still_applies_after_archiving(): void
    {
        config(['services.yookassa.shop_id' => '100500', 'services.yookassa.secret_key' => 'fixture-key']);
        Http::preventStrayRequests();
        $order = $this->order('AB-REFUND');
        $order->forceFill([
            'payment_status' => 'paid', 'paid_amount' => '100.00', 'reservation_started_at' => now(), 'reservation_expires_at' => now(),
        ])->save();
        $payment = $this->payment($order, 'succeeded');
        $refundId = (string) Str::uuid();
        $refund = ['id' => $refundId, 'payment_id' => $payment->payment_id, 'amount' => ['value' => '100.00', 'currency' => 'RUB']];
        Http::fake([
            'https://api.yookassa.ru/v3/refunds?*' => Http::sequence()
                ->push(['type' => 'list', 'items' => [['status' => 'pending', ...$refund]]])
                ->pushStatus(503)
                ->push(['type' => 'list', 'items' => []]),
            'https://api.yookassa.ru/v3/refunds/'.$refundId => Http::response(['status' => 'succeeded', ...$refund]),
        ]);
        $url = route('admin.orders.archive.store', $order);
        $this->actingAs($this->manager())->post($url)->assertSessionHasErrors(['archive' => 'Возврат в ЮKassa ещё не завершён.']);
        $this->post($url)->assertSessionHasErrors(['archive' => 'Не удалось проверить возвраты в ЮKassa. Повторите попытку позже.']);
        $this->assertNull($order->fresh()->archived_at);
        $this->post($url)->assertSessionDoesntHaveErrors();
        $this->assertNotNull($order->fresh()->archived_at);
        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request['payment_id'] === $payment->payment_id && $request['status'] === 'pending');

        $this->postJson(route('webhooks.yookassa.refunds'), ['type' => 'notification', 'event' => 'refund.succeeded', 'object' => $refund])
            ->assertOk();
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->archived_at);
    }

    public function test_order_permission_is_required_and_an_archived_order_cannot_be_reopened(): void
    {
        $order = $this->order('AB-ACCESS');
        $staff = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER, 'permissions' => []]);
        $this->actingAs($staff)->get(route('admin.orders.archive'))->assertForbidden();
        $this->post(route('admin.orders.archive.store', $order))->assertForbidden();
        $this->delete(route('admin.orders.archive.destroy', $order))->assertForbidden();
        $this->post(route('admin.orders.archive.preview'), ['records' => [$order->id]])->assertForbidden();
        $this->post(route('admin.orders.archive.selected'), ['records' => [$order->id]])->assertForbidden();
        $admin = User::factory()->create(['is_admin' => true, 'role' => User::ROLE_ADMINISTRATOR]);
        $this->actingAs($admin)->post(route('admin.orders.archive.store', $order))->assertSessionDoesntHaveErrors();
        $this->put(route('admin.orders.update', $order), ['status' => 'in_progress', 'expected_status' => 'completed'])
            ->assertSessionHasErrors(['status' => 'Сначала верните заказ из архива.']);
        $this->get(route('admin.orders.show', $order))->assertDontSee('Вернуть в работу');
        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);
    }

    private function manager(): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => User::ROLE_CONTENT_MANAGER, 'permissions' => [User::PERMISSION_ORDERS]]);
    }

    private function order(string $number, string $status = Order::STATUS_COMPLETED): Order
    {
        return Order::query()->create([
            'number' => $number, 'status' => $status, 'customer_name' => 'Покупатель', 'phone' => '+79000000001',
            'email' => 'buyer@example.com', 'total' => '100.00', 'delivery_method' => 'pickup',
        ]);
    }

    private function payment(Order $order, string $status): YookassaPayment
    {
        return $order->yookassaPayments()->create([
            'shop_id' => '100500', 'request_id' => (string) Str::uuid(),
            'payment_id' => $status === 'creating' ? null : (string) Str::uuid(), 'amount' => '100.00',
            'return_url' => $order->customerUrl(), 'status' => $status,
        ]);
    }
}
