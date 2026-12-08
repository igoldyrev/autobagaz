<?php

namespace App\Services;

use App\Models\Order;
use App\Models\YookassaPayment;
use App\Models\YookassaSettlement;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class YookassaPayments
{
    public static function enabled(): bool
    {
        return filled(config('services.yookassa.shop_id')) && filled(config('services.yookassa.secret_key'));
    }

    public function amountFor(Order $order): ?string
    {
        if (! self::enabled() || $order->payment_status !== 'unpaid' || ! $order->reservation_started_at
            || ! $order->reservation_expires_at?->isFuture()
            || $order->isClosed() || $order->status === Order::STATUS_SHIPPED) {
            return null;
        }

        $terms = $order->latestTermsVersion;
        if ($terms && (! $terms->accepted_at || $terms->payment_method !== 'yookassa')) {
            return null;
        }

        $amount = $terms?->goods_total ?? $order->total;

        return $amount !== '0.00' ? $amount : null;
    }

    public function start(Order $order): ?string
    {
        $payment = DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $amount = $this->amountFor($order);
            abort_if($amount === null, 409, 'Онлайн-оплата сейчас недоступна для этого заказа.');

            $existing = YookassaPayment::query()->where('order_id', $order->id)->where('status', '!=', 'canceled')->latest('id')->first();
            if ($existing) {
                abort_if($existing->shop_id !== $this->shopId() || $existing->status === 'review', 409, 'Платёж требует сверки с менеджером.');

                return $existing;
            }

            $requestId = (string) Str::uuid();

            return YookassaPayment::query()->create([
                'order_id' => $order->id,
                'order_terms_version_id' => $order->latestTermsVersion?->id,
                'shop_id' => $this->shopId(),
                'request_id' => $requestId,
                'amount' => $amount,
                'receipt' => $this->shopId() === (string) config('services.yookassa.receipt_shop_id')
                    ? $this->prepaymentReceipt($order, $amount) : null,
                'return_url' => rtrim(config('app.url'), '/').route('checkout.payment.return', ['requestId' => $requestId], false),
                'status' => 'creating',
            ]);
        });

        $data = $this->refresh($payment);
        $order->refresh();
        $url = data_get($data, 'confirmation.confirmation_url');
        if ($payment->fresh()->status === 'pending'
            && $this->amountFor($order) === $payment->amount
            && $order->latestTermsVersion?->id === $payment->order_terms_version_id
            && is_string($url) && parse_url($url, PHP_URL_SCHEME) === 'https') {
            return $url;
        }

        return null;
    }

    public function refresh(YookassaPayment $payment): array
    {
        if (! self::enabled() || $payment->shop_id !== $this->shopId()
            || ! in_array($payment->status, ['creating', 'pending'], true)) {
            return [];
        }

        if ($payment->payment_id === null && $payment->created_at->lte(now()->subHours(23))) {
            $this->requireReview($payment);

            return [];
        }

        $data = $this->fetch($payment);
        $id = $data['id'] ?? null;
        $status = $data['status'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id)
            || ($payment->payment_id !== null && $id !== $payment->payment_id)
            || data_get($data, 'recipient.account_id') !== $this->shopId()
            || data_get($data, 'metadata.attempt') !== $payment->request_id
            || data_get($data, 'amount.value') !== $payment->amount
            || data_get($data, 'amount.currency') !== 'RUB') {
            throw ValidationException::withMessages(['payment' => 'Не удалось сверить платёж с ЮKassa. Попробуйте позже.']);
        }

        DB::transaction(function () use ($payment, $id, $status, $data): void {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = YookassaPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($payment->status, ['creating', 'pending'], true)) {
                return;
            }

            $payment->payment_id = $id;
            if ($status === 'succeeded' && ($data['paid'] ?? null) === true) {
                try {
                    if ($order->acceptedTermsVersion?->id !== $payment->order_terms_version_id) {
                        throw ValidationException::withMessages(['payment' => 'Условия заказа изменились.']);
                    }
                    $test = $data['test'] ?? null;
                    app(OrderPayments::class)->confirm($order, 'yookassa', $id, $payment->amount, test: is_bool($test) ? $test : null);
                    $payment->status = 'succeeded';
                } catch (ValidationException) {
                    $this->markForReview($payment, $order);
                }
            } else {
                $payment->status = $status === 'canceled' ? 'canceled' : 'pending';
            }

            $payment->save();
        }, 3);

        return $data;
    }

    public function hasPendingRefund(string $paymentId, ?string $shopId = null): bool
    {
        $unavailable = fn () => ValidationException::withMessages([
            'archive' => 'Не удалось проверить возвраты в ЮKassa. Повторите попытку позже.',
        ]);
        if (! self::enabled() || ($shopId !== null && $shopId !== $this->shopId())) {
            throw $unavailable();
        }

        try {
            $response = $this->client()->get('/refunds', ['payment_id' => $paymentId, 'status' => 'pending', 'limit' => 1]);
        } catch (ConnectionException) {
            throw $unavailable();
        }

        $items = $response->json('items');
        if (! $response->successful() || $response->json('type') !== 'list' || ! is_array($items) || ! array_is_list($items)) {
            throw $unavailable();
        }

        return $items !== [];
    }

    public function syncRefund(string $refundId, string $paymentId): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $payment = YookassaPayment::query()->where('shop_id', $this->shopId())->where('payment_id', $paymentId)
            ->whereIn('status', ['pending', 'succeeded'])->first();
        if (! $payment) {
            return true;
        }

        try {
            $response = $this->client()->get('/refunds/'.$refundId);
        } catch (ConnectionException) {
            $response = null;
        }

        if ($response?->notFound()) {
            return true;
        }

        $data = $this->responseData($payment, $response);
        if (($data['id'] ?? null) !== $refundId || ($data['payment_id'] ?? null) !== $payment->payment_id
            || data_get($data, 'amount.currency') !== 'RUB' || data_get($data, 'amount.value') !== $payment->amount) {
            return true;
        }

        $status = $data['status'] ?? null;
        if ($status !== 'succeeded') {
            return $status !== 'pending';
        }

        // The payment poller may still be recording the capture.
        if ($payment->status === 'pending') {
            return false;
        }

        try {
            app(OrderPayments::class)->refund(Order::query()->findOrFail($payment->order_id), 'yookassa', $refundId, $payment->amount);
        } catch (ValidationException) {
            Log::warning('Возврат ЮKassa требует ручной сверки.', ['payment_attempt_id' => $payment->id, 'refund_id' => $refundId]);
        }

        return true;
    }

    public function syncPending(): bool
    {
        if (! self::enabled()) {
            return true;
        }

        $successful = true;
        YookassaPayment::query()->where('shop_id', $this->shopId())->whereIn('status', ['creating', 'pending'])
            ->eachById(function (YookassaPayment $payment) use (&$successful): void {
                try {
                    $this->refresh($payment);
                } catch (ValidationException) {
                    $successful = false;
                }
            });

        return $successful;
    }

    public function syncSettlements(): bool
    {
        $ok = true;
        YookassaSettlement::query()->with('payment')->whereIn('status', ['queued', 'pending'])
            ->whereHas('payment', fn ($query) => $query->where('shop_id', $this->shopId()))
            ->eachById(function (YookassaSettlement $receipt) use (&$ok) {
                if (! $this->syncSettlement($receipt)) {
                    $ok = false;
                }
            });

        return $ok;
    }

    private function syncSettlement(YookassaSettlement $receipt): bool
    {
        $active = YookassaSettlement::query()->whereKey($receipt->id)->where('status', $receipt->status);
        if (! $receipt->receipt_id && $receipt->first_attempt_at?->lte(now()->subHours(23))) {
            $active->update(['status' => 'review']);

            return false;
        }
        try {
            if ($receipt->receipt_id) {
                $response = $this->client()->get('/receipts/'.rawurlencode($receipt->receipt_id));
            } else {
                (clone $active)->whereNull('first_attempt_at')->update(['first_attempt_at' => now()]);
                $response = $this->client()->withHeader('Idempotence-Key', $receipt->request_id)
                    ->post('/receipts', app(YookassaSettlements::class)->payload($receipt));
            }
        } catch (ConnectionException) {
            return false;
        }

        if (! $response->successful()) {
            if (in_array($response->status(), [400, 403, 404], true)) {
                $active->update(['status' => 'review']);
                Log::warning('Чек зачёта ЮKassa требует сверки.', ['settlement_id' => $receipt->id, 'http_status' => $response->status()]);
            }

            return false;
        }

        $id = $response->json('id');
        $status = $response->json('status');
        if (! is_string($id) || $id === '' || ($receipt->receipt_id && $id !== $receipt->receipt_id)
            || $response->json('payment_id') !== $receipt->payment->payment_id || $response->json('type') !== 'payment'
            || ! in_array($status, ['pending', 'succeeded', 'canceled'], true)) {
            $active->update(['status' => 'review']);

            return false;
        }
        $active->update(['receipt_id' => $id, 'status' => $status]);

        return $status !== 'canceled';
    }

    private function prepaymentReceipt(Order $order, string $amount): array
    {
        if (filled($order->email)) {
            $customer = ['email' => $order->email];
        } else {
            $phone = preg_replace('/[\s()-]/', '', (string) $order->phone);
            if (! preg_match('/^\+[1-9]\d{6,14}$/D', $phone)) {
                throw ValidationException::withMessages(['payment' => 'Для чека нужен email или телефон в международном формате. Свяжитесь с менеджером.']);
            }
            $customer = ['phone' => substr($phone, 1)];
        }

        $items = [];
        $totalKopecks = 0;
        foreach (app(OrderReservations::class)->items($order) as $item) {
            $quantity = (int) $item['quantity'];
            $price = $item['unit_price'];
            if ($quantity === 0 || $price === '0.00') {
                continue;
            }
            $totalKopecks += (int) str_replace('.', '', $price) * $quantity;
            $items[] = [
                'description' => mb_substr($item['product_name'], 0, 128),
                'quantity' => (string) $quantity,
                'amount' => ['value' => $price, 'currency' => 'RUB'],
                'vat_code' => 1,
                'payment_mode' => 'full_prepayment',
                'payment_subject' => $item['product_id'] === null ? 'service' : 'commodity',
                'measure' => 'piece',
            ];
        }

        if (count($items) > 100 || $totalKopecks !== (int) str_replace('.', '', $amount)) {
            throw ValidationException::withMessages(['payment' => 'Не удалось сформировать чек по составу заказа. Свяжитесь с менеджером.']);
        }

        return ['customer' => $customer, 'items' => $items, 'internet' => true];
    }

    private function fetch(YookassaPayment $payment): array
    {
        try {
            $client = $this->client();
            $response = $payment->payment_id
                ? $client->get('/payments/'.$payment->payment_id)
                : $client->withHeader('Idempotence-Key', $payment->request_id)->post('/payments', [
                    'amount' => ['value' => $payment->amount, 'currency' => 'RUB'],
                    'capture' => true,
                    'confirmation' => ['type' => 'redirect', 'return_url' => $payment->return_url],
                    'description' => 'Заказ Autobagaz №'.$payment->order_id,
                    'metadata' => ['attempt' => $payment->request_id],
                    ...($payment->receipt === null ? [] : ['receipt' => $payment->receipt]),
                ]);
        } catch (ConnectionException) {
            $response = null;
        }

        return $this->responseData($payment, $response);
    }

    private function responseData(YookassaPayment $payment, ?Response $response): array
    {
        if (! $response?->successful() || ! is_array($data = $response->json())) {
            Log::warning('Запрос к ЮKassa не выполнен.', ['payment_attempt_id' => $payment->id, 'http_status' => $response?->status()]);

            throw ValidationException::withMessages(['payment' => 'ЮKassa временно недоступна. Попробуйте ещё раз позже.']);
        }

        return $data;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl('https://api.yookassa.ru/v3')
            ->withBasicAuth($this->shopId(), (string) config('services.yookassa.secret_key'))
            ->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8);
    }

    private function shopId(): string
    {
        return (string) config('services.yookassa.shop_id');
    }

    private function requireReview(YookassaPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $payment = YookassaPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'creating') {
                $this->markForReview($payment, $order);
            }
        }, 3);
    }

    private function markForReview(YookassaPayment $payment, Order $order): void
    {
        $payment->status = 'review';
        $payment->save();
        app(OrderReservations::class)->log($order, 'Платёж ЮKassa требует ручной сверки. Идентификатор: '.($payment->payment_id ?? $payment->request_id).'.');
    }
}
