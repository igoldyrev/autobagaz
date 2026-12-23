<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CustomerAnalytics
{
    public const SEGMENTS = [
        'all' => 'Все клиенты',
        'new' => 'Новые клиенты',
        'returning' => 'Вернувшиеся клиенты',
        'buyers' => 'Покупатели',
        'repeat' => 'Повторные покупатели',
        'calls' => 'Оставили заявку на консультацию',
        'converted' => 'Оформили заказ после заявки',
        'purchased' => 'Совершили покупку после заявки',
        'pending' => 'Открытые заявки без заказа',
        'lost' => 'Закрытые заявки без заказа',
    ];

    public function __construct(private CustomerHistory $history) {}

    public function report(CarbonImmutable $from, CarbonImmutable $until, string $segment): array
    {
        $start = $from->utc();
        $end = $until->utc();
        $activity = $this->history->records()->where('records.created_at', '>=', $start)->where('records.created_at', '<', $end);
        $clients = $this->clients($start, $end);
        $totals = (clone $clients)->selectRaw('count(*) as clients, count(first_call) as callers,
            sum(is_new) as newcomers, sum(calls) as calls, sum(selections) as selections, sum(installations) as installations, sum(rentals) as rentals, sum(order_count) as orders,
            sum(purchases) as purchases, sum(spent) as spent, sum(converted) as converted, sum(purchased) as purchased,
            sum(is_repeat) as repeat_buyers, sum(lost) as lost, sum(pending) as pending,
            count(case when purchases > 0 then 1 end) as buyers')->first();

        // Reuse the aggregate counts instead of ranking the entire history again for pagination.
        [$clients, $count] = match ($segment) {
            'new' => [$clients->where('is_new', 1), $totals->newcomers],
            'returning' => [$clients->where('is_new', 0), $totals->clients - $totals->newcomers],
            'buyers' => [$clients->where('purchases', '>', 0), $totals->buyers],
            'repeat' => [$clients->where('is_repeat', 1), $totals->repeat_buyers],
            'calls' => [$clients->whereNotNull('first_call'), $totals->callers],
            'converted', 'purchased', 'pending', 'lost' => [$clients->where($segment, 1), $totals->$segment],
            default => [$clients, $totals->clients],
        };

        return [
            'totals' => $totals,
            'managers' => $this->managers(clone $activity),
            'trend' => $this->trend($activity, $from, $until),
            'clients' => $clients->orderByDesc('spent')->orderByDesc('last_at')->orderBy('customer_id')
                ->paginate(20, total: (int) $count)->withQueryString()->fragment('clients'),
        ];
    }

    private function clients(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        // Rank before applying the lower bound so earlier purchases and first contact are retained.
        $history = $this->history->records()->where('created_at', '<', $end)
            ->select('customer_id', 'created_at', 'kind', 'request_type', 'status', 'payment_status', 'spent')
            ->selectRaw('first_value(name) over (partition by customer_id order by created_at, kind, id) as contact_name,
                min(created_at) over (partition by customer_id) as first_at,
                count(case when spent > 0 then 1 end) over (partition by customer_id) as lifetime_purchases');

        $period = DB::query()->fromSub($history, 'activity')->where('created_at', '>=', $start)->groupBy('customer_id')
            ->selectRaw('customer_id, max(contact_name) as name, max(created_at) as last_at,
                case when min(first_at) >= ? then 1 else 0 end as is_new,
                max(lifetime_purchases) as lifetime_purchases, sum(spent) as spent,
                count(case when spent > 0 then 1 end) as purchases', [$start])
            ->selectRaw("count(case when kind = 'order' then 1 end) as order_count,
                count(case when kind = 'rental_request' then 1 end) as rentals,
                count(case when kind = 'callback_request' then 1 end) as calls,
                count(case when request_type = 'vehicle_selection' then 1 end) as selections,
                count(case when request_type = 'installation' then 1 end) as installations,
                min(case when kind = 'callback_request' then created_at end) as first_call,
                max(case when kind = 'callback_request' and status in ('new','in_progress') then 1 else 0 end) as open_call,
                max(case when kind = 'order' and status <> 'cancelled' and payment_status <> 'refunded' then created_at end) as last_order,
                max(case when spent > 0 then created_at end) as last_purchase");

        $flags = DB::query()->fromSub($period, 'period_data')->select('period_data.*')
            ->selectRaw('case when purchases > 0 and lifetime_purchases > 1 then 1 else 0 end as is_repeat,
                case when last_order >= first_call then 1 else 0 end as converted,
                case when last_purchase >= first_call then 1 else 0 end as purchased,
                case when first_call is not null and open_call = 0 and (last_order is null or last_order < first_call) then 1 else 0 end as lost,
                case when open_call = 1 and (last_order is null or last_order < first_call) then 1 else 0 end as pending');

        return DB::query()->fromSub($flags, 'clients');
    }

    private function managers(Builder $activity): Collection
    {
        return $activity->leftJoin('users', 'users.id', '=', 'records.assignee_id')
            ->groupBy('assignee_id', 'users.name')
            ->selectRaw('assignee_id, users.name as manager, count(*) as interactions, count(distinct customer_id) as clients,
                count(first_response_at) as answered, sum(spent) as spent,
                count(case when spent > 0 then 1 end) as purchases,
                count(case when first_response_at <= response_due_at then 1 end) as on_time,
                count(case when first_response_at is not null and response_due_at is not null then 1 end) as timed')
            ->selectRaw("count(case when first_response_at is null and response_due_at < ?
                and status not in ('completed','cancelled','purchased') then 1 end) as overdue", [now()])
            ->orderByDesc('interactions')->orderBy('manager')->get();
    }

    private function trend(Builder $activity, CarbonImmutable $from, CarbonImmutable $until): array
    {
        // Local calendar boundaries keep the same grouping on SQLite and MySQL.
        $days = max(1, (int) ceil($from->diffInDays($until) / 10));
        $points = $bounds = [];
        $format = $from->year === $until->subDay()->year ? 'd.m' : 'd.m.y';
        for ($date = $from; $date < $until; $date = $next) {
            $next = $date->addDays($days)->min($until);
            $last = $next->subDay();
            $points[] = [
                'label' => $date->format($format).($date->isSameDay($last) ? '' : '–'.$last->format($format)),
                'dates' => ['date_from' => $date->toDateString(), 'date_to' => $last->toDateString()],
            ];
            $bounds[] = $next->utc();
        }
        $cases = '';
        foreach (array_keys($bounds) as $index) {
            $cases .= " when created_at < ? then $index";
        }
        $counts = $activity->selectRaw("case $cases end as bucket, count(distinct customer_id) as clients", $bounds)
            ->groupBy('bucket')->pluck('clients', 'bucket');

        foreach ($points as $index => $point) {
            $points[$index]['count'] = $counts->get($index, 0);
        }

        return $points;
    }
}
