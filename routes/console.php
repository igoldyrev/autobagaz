<?php

use App\Models\AdminActivityLog;
use App\Services\MonitoringHeartbeats;
use App\Services\YookassaPayments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => AdminActivityLog::query()->olderThanRetentionPeriod()->delete())
    ->dailyAt('03:00')
    ->name('prune-admin-activity-log');

Schedule::command('orders:dispatch-notifications')->everyMinute()->withoutOverlapping();

Schedule::command('orders:expire-reservations')->everyMinute()->withoutOverlapping();

Artisan::command('orders:sync-yookassa', function (YookassaPayments $payments): int {
    $paymentsOk = $payments->syncPending();
    $receiptsOk = $payments->syncSettlements();

    return $paymentsOk && $receiptsOk ? 0 : 1;
})->purpose('Сверить ожидающие платежи с ЮKassa');

Schedule::command('orders:sync-yookassa')->everyMinute()->withoutOverlapping()
    ->when(fn () => YookassaPayments::enabled());

Schedule::command('telegram:monitor-notifications')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(fn () => app(MonitoringHeartbeats::class)->succeed('scheduler'))
    ->everyMinute()
    ->name('monitoring:scheduler-heartbeat');

Schedule::command('callbacks:archive')->hourly()->withoutOverlapping();
