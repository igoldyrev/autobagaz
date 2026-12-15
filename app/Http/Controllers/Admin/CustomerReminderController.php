<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerReminder;
use App\Services\CustomerHistory;
use App\Services\OrderWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerReminderController extends Controller
{
    private const FILTERS = [
        'mine' => 'Мои открытые',
        'due' => 'Мои на сегодня и просроченные',
        'overdue' => 'Все просроченные',
        'open' => 'Все открытые',
        'closed' => 'Завершённые и отменённые',
    ];

    public function index(Request $request, CustomerHistory $history): View
    {
        $filter = $request->validate(['filter' => ['nullable', Rule::in(array_keys(self::FILTERS))]])['filter'] ?? 'mine';
        $query = CustomerReminder::query()->with('assignee')
            ->joinSub($history->summary(), 'contacts', 'contacts.customer_id', '=', 'customer_reminders.customer_id')
            ->select('customer_reminders.*', 'contacts.name', 'contacts.phone', 'contacts.names_count');
        if ($filter === 'closed') {
            $query->where('status', '!=', 'open')->latest('customer_reminders.updated_at');
        } else {
            $query->open()->orderBy('due_at');
            if (in_array($filter, ['mine', 'due'], true)) {
                $query->where('assignee_id', $request->user()->id);
            }
            if ($filter === 'due') {
                $query->throughToday();
            } elseif ($filter === 'overdue') {
                $query->where('due_at', '<', now());
            }
        }

        return view('admin.customers.reminders', [
            'reminders' => $query->orderBy('customer_reminders.id')->paginate(30)->withQueryString(),
            'filters' => self::FILTERS,
            'filter' => $filter,
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $customer->reminders()->create([
            ...$this->schedule($request),
            'author_name' => $request->user()->name,
        ]);

        return to_route('admin.customers.show', $customer)->with('success', 'Напоминание создано.');
    }

    public function update(Request $request, Customer $customer, CustomerReminder $reminder): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['reschedule', 'done', 'cancelled'])],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $changes = $data['action'] === 'reschedule'
            ? $this->schedule($request)
            : ['status' => $data['action'], 'closed_by' => $request->user()->name];

        $updated = $customer->reminders()->open()->whereKey($reminder->id)->where('version', $data['version'])
            ->update([...$changes, 'version' => DB::raw('version + 1')]);
        if (! $updated) {
            return back()->with('error', 'Напоминание уже изменено. Проверьте актуальные данные.');
        }

        return back()->with('success', 'Напоминание обновлено.');
    }

    private function schedule(Request $request): array
    {
        $data = $request->validate([
            'task' => ['required', 'string', 'max:255'],
            'assignee_id' => ['required', 'integer', Rule::in(app(OrderWorkflow::class)->managers()->pluck('id'))],
            'due_at' => ['required', 'date_format:Y-m-d\TH:i'],
        ], [
            'assignee_id.in' => 'У сотрудника нет доступа к заказам.',
            'task.required' => 'Укажите задачу.',
            'due_at.*' => 'Укажите дату и время напоминания.',
        ]);
        $data['due_at'] = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['due_at'], config('app.display_timezone'))->utc();
        if (! $data['due_at']->isFuture()) {
            throw ValidationException::withMessages(['due_at' => 'Выберите время в будущем.']);
        }

        return $data;
    }
}
