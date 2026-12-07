<?php

namespace App\Services;

use App\Models\Order;
use App\Models\YookassaPayment;
use App\Models\YookassaSettlement;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class YookassaSettlements
{
    public function payment(Order $order): ?YookassaPayment
    {
        return $order->yookassaPayments()->where('status', 'succeeded')->whereNotNull('receipt')->first();
    }

    /** Quantities are cumulative. The caller locks the order before recording a handover. */
    public function lines(Order $order, YookassaPayment $payment): array
    {
        $source = $payment->order_terms_version_id
            ? $order->termsVersions()->findOrFail($payment->order_terms_version_id)->items
            : $order->items()->orderBy('id')->get()->toArray();
        $source = array_values(array_filter($source, fn ($item) => $item['quantity'] > 0 && $item['unit_price'] !== '0.00'));
        $already = [];
        foreach ($payment->settlements as $settlement) {
            foreach ($settlement->quantities as $line => $quantity) {
                $already[$line] = ($already[$line] ?? 0) + $quantity;
            }
        }

        $lines = [];
        foreach ($payment->receipt['items'] as $line => $item) {
            $original = $source[$line] ?? null;
            if (! $original || mb_substr($original['product_name'], 0, 128) !== $item['description']
                || $original['unit_price'] !== $item['amount']['value'] || (int) $original['quantity'] !== (int) $item['quantity']) {
                throw ValidationException::withMessages(['receipt' => 'Состав предоплаты требует сверки с исходным заказом.']);
            }
            $service = $item['payment_subject'] === 'service';
            $limit = $service ? $item['quantity'] : ($order->reservations->firstWhere('product_id', $original['product_id'])?->fulfilled_quantity ?? 0);
            $lines[$line] = ['name' => $item['description'], 'service' => $service, 'product_id' => $original['product_id'],
                'limit' => min((int) $item['quantity'], (int) $limit), 'recorded' => $already[$line] ?? 0];
        }

        return $lines;
    }

    public function record(Order $order, ?array $confirmed = null, ?array $pickup = null): ?YookassaSettlement
    {
        if ($order->payment_status !== 'paid' || ! ($payment = $this->payment($order))) {
            if ($confirmed !== null) {
                throw ValidationException::withMessages(['receipt' => 'Зачёт недоступен для этого платежа.']);
            }

            return null;
        }

        $quantities = [];
        $lines = $this->lines($order, $payment);
        if ($confirmed !== null && array_diff_key($confirmed, $lines)) {
            throw ValidationException::withMessages(['receipt' => 'Неизвестная позиция чека.']);
        }
        foreach ($lines as $line => $item) {
            $total = $item['service'] ? $item['recorded'] : $item['limit'];
            if ($pickup !== null) {
                $total = $item['recorded'] + ($pickup[$item['product_id']] ?? 0);
            } elseif ($confirmed !== null) {
                $total = (int) ($confirmed[$line] ?? $item['recorded']);
            }
            if ($total > $item['limit']) {
                throw ValidationException::withMessages(['receipt' => 'Количество превышает оплаченную услугу или количество переданных товаров.']);
            }
            if ($total > $item['recorded']) {
                $quantities[$line] = $total - $item['recorded'];
            }
        }
        if ($quantities) {
            return $payment->settlements()->create(['request_id' => (string) Str::uuid(), 'status' => 'queued', 'quantities' => $quantities]);
        }

        return null;
    }

    public function payload(YookassaSettlement $settlement): array
    {
        $payment = $settlement->payment;
        $receipt = $payment->receipt;
        $items = [];
        $total = 0;
        foreach ($settlement->quantities as $line => $quantity) {
            $item = $receipt['items'][$line];
            $item['quantity'] = (string) $quantity;
            $item['payment_mode'] = 'full_payment';
            $items[] = $item;
            $total += (int) str_replace('.', '', $item['amount']['value']) * $quantity;
        }

        return [...$receipt, 'type' => 'payment', 'payment_id' => $payment->payment_id,
            'send' => true, 'items' => $items, 'settlements' => [['type' => 'prepayment',
                'amount' => ['value' => sprintf('%d.%02d', intdiv($total, 100), $total % 100), 'currency' => 'RUB']]]];
    }
}
