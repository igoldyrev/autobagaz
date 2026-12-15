<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['phone'];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function callbacks(): HasMany
    {
        return $this->hasMany(CallbackRequest::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(RentalRequest::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(CustomerVehicle::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(CustomerReminder::class);
    }

    public function removeIfUnused(): void
    {
        static::query()->whereKey($this->id)->doesntHave('callbacks')->doesntHave('orders')->doesntHave('rentals')->delete();
    }
}
