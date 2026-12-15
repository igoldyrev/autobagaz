<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CustomerAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerAnalyticsController extends Controller
{
    public function __invoke(Request $request, CustomerAnalytics $analytics): View
    {
        $data = $request->validate([
            'date_from' => ['required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'segment' => ['nullable', Rule::in(array_keys(CustomerAnalytics::SEGMENTS))],
        ], [
            'date_to.after_or_equal' => 'Конец периода не может быть раньше начала.',
            'date_from.*' => 'Укажите дату начала периода.',
            'date_to.*' => 'Укажите дату окончания периода.',
        ]);

        $today = CarbonImmutable::today(config('app.display_timezone'));
        $from = isset($data['date_from']) ? $today->setDateFrom($data['date_from']) : $today->subDays(29);
        $to = isset($data['date_to']) ? $today->setDateFrom($data['date_to']) : $today;
        $segment = $data['segment'] ?? 'all';

        return view('admin.customers.analytics', [
            ...$analytics->report($from, $to->addDay(), $segment),
            'segments' => CustomerAnalytics::SEGMENTS,
            'segment' => $segment,
            'today' => $today,
            'from' => $from,
            'to' => $to,
        ]);
    }
}
