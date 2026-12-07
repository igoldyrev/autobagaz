<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class YookassaPayment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['receipt'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'receipt' => 'array'];
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(YookassaSettlement::class);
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
