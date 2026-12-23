<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\CallbackRequest;
use App\Models\RentalRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestArchive
{
    public function __construct(private readonly AdminActivityLogger $activity) {}

    public function archive(CallbackRequest|RentalRequest $entry, User $actor): void
    {
        $this->setArchived($entry, $actor, true);
    }

    public function restore(CallbackRequest|RentalRequest $entry, User $actor): void
    {
        $this->setArchived($entry, $actor, false);
    }

    public function localBlockers(CallbackRequest|RentalRequest $entry): array
    {
        if ($entry->archived_at !== null) {
            return ['Заявка уже в архиве.'];
        }
        if (! $entry->isClosed()) {
            return ['Архивировать можно только закрытую заявку.'];
        }
        if ($entry instanceof RentalRequest) {
            $reasons = [];
            if (! $entry->depositSettled()) {
                $reasons[] = 'Сначала закройте расчёты по залогу или верните документ.';
            }
            $due = $entry->status === RentalRequest::STATUS_CANCELLED ? 0 : RentalRequest::cents($entry->rental_total);
            if (RentalRequest::cents($entry->rental_paid) !== $due) {
                $reasons[] = 'Сначала закройте расчёты по оплате аренды.';
            }

            return $reasons;
        }

        return [];
    }

    private function setArchived(CallbackRequest|RentalRequest $entry, User $actor, bool $archived): void
    {
        DB::transaction(function () use ($entry, $actor, $archived): void {
            $locked = $entry->newQuery()->lockForUpdate()->findOrFail($entry->id);
            if ($archived) {
                $blockers = $this->localBlockers($locked);
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['archive' => $blockers]);
                }
            } elseif ($locked->archived_at === null) {
                return;
            } elseif ($locked instanceof CallbackRequest && $locked->anonymized_at !== null) {
                throw ValidationException::withMessages(['archive' => 'Обезличенную заявку нельзя вернуть из архива.']);
            }

            $locked->forceFill(['archived_at' => $archived ? now() : null])->save();
            $rental = $locked instanceof RentalRequest;
            $this->activity->record(
                $actor,
                AdminActivityLog::ACTION_UPDATED,
                $archived ? 'Заявка перенесена в архив' : 'Заявка возвращена из архива',
                $rental ? 'rental_request' : 'callback_request',
                $locked->id,
                ($rental ? 'Прокат №' : $locked->typeLabel().' №').$locked->id,
            );
        }, 3);
    }
}
