<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderArchive
{
    public function __construct(
        private readonly YookassaPayments $payments,
        private readonly AdminActivityLogger $activity,
    ) {}

    public function archive(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $reasons = $this->localBlockers($locked);
            if ($reasons !== []) {
                throw ValidationException::withMessages(['archive' => $reasons]);
            }

            $payments = $locked->yookassaPayments()->where('status', 'succeeded')->get(['payment_id', 'shop_id']);
            foreach ($payments as $payment) {
                if (! $payment->payment_id) {
                    throw ValidationException::withMessages(['archive' => 'У подтверждённого платежа ЮKassa отсутствует идентификатор.']);
                }
                $this->checkRefund($payment->payment_id, $payment->shop_id);
            }

            // Older confirmations may only have a payment event.
            $references = $locked->paymentEvents()->where('provider', 'yookassa')->where('type', 'captured')
                ->whereNotIn('reference', $payments->pluck('payment_id'))->distinct()->pluck('reference');
            foreach ($references as $reference) {
                $this->checkRefund($reference);
            }

            $this->setArchived($locked, $actor, true);
        }, 3);
    }

    public function restore(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->archived_at !== null) {
                $this->setArchived($locked, $actor, false);
            }
        }, 3);
    }

    public function localBlockers(Order $order): array
    {
        if ($order->archived_at !== null) {
            return ['Заказ уже в архиве.'];
        }

        $reasons = [];
        if (! $order->isClosed()) {
            $reasons[] = 'Архивировать можно только завершённый или отменённый заказ.';
        }
        if ($order->reservations()->live()->exists()) {
            $reasons[] = 'У заказа есть действующий резерв.';
        }
        $statuses = $order->yookassaPayments()->whereIn('status', ['creating', 'pending', 'review'])->pluck('status');
        if ($statuses->contains('review')) {
            $reasons[] = 'Платёж требует ручной сверки.';
        }
        if ($statuses->contains('creating') || $statuses->contains('pending')) {
            $reasons[] = 'Оплата по заказу ещё не завершена.';
        }

        return $reasons;
    }

    private function checkRefund(string $paymentId, ?string $shopId = null): void
    {
        if ($this->payments->hasPendingRefund($paymentId, $shopId)) {
            throw ValidationException::withMessages(['archive' => 'Возврат в ЮKassa ещё не завершён.']);
        }
    }

    private function setArchived(Order $order, User $actor, bool $archived): void
    {
        $order->forceFill(['archived_at' => $archived ? now() : null])->save();
        $this->activity->record($actor, AdminActivityLog::ACTION_UPDATED,
            $archived ? 'Заказ перенесён в архив' : 'Заказ возвращён из архива',
            'order', $order->id, $order->number);
    }
}
