<?php

namespace App\Services;

use App\Models\CallbackRequest;
use App\Models\Order;
use App\Models\RentalRequest;
use Illuminate\Support\Facades\DB;

class AdminRequestCounts
{
    /** @return object{orders: int, rentals: int, callbacks: int} */
    public static function get(): object
    {
        return DB::query()
            ->selectSub(Order::query()->unarchived()->where('status', Order::STATUS_NEW)->selectRaw('count(*)'), 'orders')
            ->selectSub(RentalRequest::query()->whereNull('archived_at')->where('status', 'new')->selectRaw('count(*)'), 'rentals')
            ->selectSub(CallbackRequest::query()->whereNull('archived_at')->where('status', CallbackRequest::STATUS_NEW)->selectRaw('count(*)'), 'callbacks')
            ->first();
    }
}
