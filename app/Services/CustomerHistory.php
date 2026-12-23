<?php

namespace App\Services;

use App\Models\CallbackRequest;
use App\Models\Order;
use App\Models\RentalRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerHistory
{
    private const TYPES = [
        'callback_request' => [CallbackRequest::class, 'Обратный звонок', 'admin.callback-requests.show'],
        'order' => [Order::class, 'Заказ', 'admin.orders.show'],
        'rental_request' => [RentalRequest::class, 'Прокат', 'admin.rental-requests.show'],
    ];

    // Keep personal details on the source records so anonymization also clears the history.
    public function records(?array $ids = null): Builder
    {
        $parts = [];
        foreach (self::TYPES as $type => [$model]) {
            $order = $type === 'order';
            $parts[] = DB::table((new $model)->getTable())
                ->whereNotNull('customer_id')
                ->when($ids !== null, fn ($query) => $query->whereIn('customer_id', $ids))
                ->select('customer_id', 'id', 'created_at', 'archived_at', 'status', 'assignee_id')
                ->addSelect('first_response_at', 'response_due_at')
                ->selectRaw('? as kind', [$type])
                ->selectRaw($model === CallbackRequest::class
                    ? 'request_type, vehicle_make, vehicle_model, vehicle_year'
                    : 'null as request_type, null as vehicle_make, null as vehicle_model, null as vehicle_year')
                ->selectRaw($order
                    ? "customer_name as name, number, email, total, payment_status, case when status = 'completed' and payment_status = 'paid' then paid_amount else 0 end as spent"
                    : 'name, null as number, null as email, null as total, null as payment_status, 0 as spent');
        }

        $records = array_shift($parts);
        foreach ($parts as $part) {
            $records->unionAll($part);
        }

        return DB::query()->fromSub($records, 'records');
    }

    public function summary(?int $id = null): Builder
    {
        $ranked = $this->records($id ? [$id] : null)->select('records.*')
            ->selectRaw('row_number() over (partition by customer_id order by created_at, kind, id) as position_no');

        return DB::query()->fromSub($ranked, 'r')->join('customers', 'customers.id', '=', 'r.customer_id')
            ->groupBy('customer_id', 'customers.phone')
            ->selectRaw('customer_id, customers.phone, max(case when position_no = 1 then name end) as name,
                count(distinct name) as names_count, min(r.created_at) as first_at, max(r.created_at) as last_at,
                count(*) as interactions, sum(spent) as spent')
            ->selectRaw("sum(case when kind = 'order' then 1 else 0 end) as orders,
                sum(case when kind = 'order' and status = 'completed' then 1 else 0 end) as completed,
                sum(case when kind = 'callback_request' then 1 else 0 end) as callbacks,
                sum(case when kind = 'rental_request' then 1 else 0 end) as rentals,
                sum(case when status = 'new' and archived_at is null then 1 else 0 end) as pending");
    }

    public function matchingContacts(string $pattern): Builder
    {
        $query = $this->records()->select('customer_id');
        foreach (array_unique([$pattern, mb_strtolower($pattern), Str::title($pattern), mb_strtoupper($pattern)]) as $variant) {
            $query->orWhereRaw("name like ? escape '!'", ['%'.$variant.'%']);
        }

        return $query->orWhereRaw("lower(email) like ? escape '!'", ['%'.mb_strtolower($pattern).'%']);
    }

    public function timeline(int $id): Builder
    {
        $records = $this->records([$id])->select('records.*', 'users.name as manager')
            ->leftJoin('users', 'users.id', '=', 'records.assignee_id')
            ->selectRaw('records.created_at as event_at, 0 as event_id, null as description');
        $changes = $this->records([$id])->join('admin_activity_logs as log', function ($join) {
            $join->on('log.subject_type', '=', 'records.kind')->on('log.subject_id', '=', 'records.id');
        })->select('records.*', 'log.user_name as manager', 'log.created_at as event_at', 'log.id as event_id', 'log.description');

        return DB::query()->fromSub($records->unionAll($changes), 'events')
            ->orderByDesc('event_at')->orderByDesc('event_id')->orderByDesc('kind')->orderByDesc('id');
    }

    public function describe(object $record): object
    {
        [$model, $label, $route] = self::TYPES[$record->kind];
        if ($model === CallbackRequest::class) {
            $label = CallbackRequest::TYPES[$record->request_type];
        }
        $record->date = Carbon::parse($record->event_at ?? $record->created_at)->timezone(config('app.display_timezone'))->format('d.m.Y H:i');
        $record->label = $label.' №'.($record->number ?? $record->id);
        $record->url = route($route, $record->id);
        $record->status_label = $model::statusLabels()[$record->status] ?? $record->status;

        return $record;
    }

    // One query per page, including earlier records outside the current queue or archive.
    public function previous(Collection $page): array
    {
        $ids = $page->pluck('customer_id')->filter()->unique()->values()->all();
        if (! $ids) {
            return [];
        }

        $sequence = $this->records($ids)->select('records.*')
            ->selectRaw('lead(id) over (partition by customer_id order by created_at, kind, id) as next_id')
            ->selectRaw('lead(kind) over (partition by customer_id order by created_at, kind, id) as next_kind');

        return DB::query()->fromSub($sequence, 'interactions')
            ->where('next_kind', Str::snake(class_basename($page->first())))
            ->whereIn('next_id', $page->pluck('id'))
            ->get()->map($this->describe(...))->keyBy('next_id')->all();
    }
}
