<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YookassaPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'creating' => 'Создаётся',
            'pending' => 'Ожидает оплаты',
            'succeeded' => 'Оплата подтверждена',
            'canceled' => 'Отменена',
            'review' => 'Требуется ручная сверка',
            default => $this->status,
        };
    }
}
