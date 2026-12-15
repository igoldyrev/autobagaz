<?php

namespace App\Models\Concerns;

use App\Models\CallbackRequest;
use App\Models\Customer;
use App\Support\CustomerPhone;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

trait BelongsToCustomer
{
    public function initializeBelongsToCustomer(): void
    {
        $this->makeHidden(['customer_id', 'customer']);
    }

    public static function bootBelongsToCustomer(): void
    {
        static::saving(function ($record): void {
            if ($record instanceof CallbackRequest && $record->anonymized_at) {
                $record->customer()->dissociate();
                $record->callback_token = null;

                return;
            }

            if ($record->exists && ! $record->isDirty('phone')) {
                return;
            }

            $phone = CustomerPhone::normalize($record->phone ?? '') ?? throw new InvalidArgumentException('Некорректный телефон клиента.');
            $record->phone = $phone;
            $record->customer()->associate(Customer::query()->firstOrCreate(['phone' => $phone]));
        });

        static::updated(function ($record): void {
            if ($record->wasChanged('customer_id') && $record->getOriginal('customer_id')) {
                Customer::find($record->getOriginal('customer_id'))?->removeIfUnused();
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
