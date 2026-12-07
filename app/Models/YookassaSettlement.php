<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YookassaSettlement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantities' => 'array', 'first_attempt_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(YookassaPayment::class, 'yookassa_payment_id');
    }
}
