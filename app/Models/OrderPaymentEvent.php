<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderPaymentEvent extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'captured' => 'Оплата подтверждена',
            'refunded' => 'Возврат подтверждён',
            default => $this->type,
        };
    }

    public function providerLabel(): string
    {
        return match ($this->provider) {
            'yookassa' => 'ЮKassa',
            'sberbank' => 'Сбербанк',
            default => $this->provider,
        };
    }
}
