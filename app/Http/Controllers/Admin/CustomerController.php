<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\CustomerVehicle;
use App\Services\CustomerHistory;
use App\Services\OrderWorkflow;
use App\Support\CustomerPhone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerController extends Controller
{
    private const FILTERS = [
        'first' => 'Одно обращение',
        'repeat' => 'Повторные обращения',
        'pending' => 'Есть новые обращения',
        'buyers' => 'Есть завершённые заказы',
        'prospects' => 'Без завершённых заказов',
        'regular' => 'Два и более завершённых заказа',
        'names' => 'Разные имена',
    ];

    public function index(Request $request, CustomerHistory $history): View
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'filter' => ['nullable', Rule::in(array_keys(self::FILTERS))],
        ]);
        $query = DB::query()->fromSub($history->summary(), 'contacts');
        match ($data['filter'] ?? null) {
            'first' => $query->where('interactions', 1),
            'repeat' => $query->where('interactions', '>', 1),
            'pending' => $query->where('pending', '>', 0),
            'buyers' => $query->where('completed', '>', 0),
            'prospects' => $query->where('completed', 0),
            'regular' => $query->where('completed', '>', 1),
            'names' => $query->where('names_count', '>', 1),
            default => null,
        };

        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            if (preg_match('/^[+\d()\h-]+$/u', $search)) {
                $phone = CustomerPhone::normalize($search) ?? preg_replace('/\D/', '', $search);
                $query->where('phone', 'like', $phone === '' ? '' : '%'.$phone.'%');
            } else {
                $pattern = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                $query->whereIn('customer_id', $history->matchingContacts($pattern));
            }
        }

        return view('admin.customers.index', [
            'customers' => $query->orderByDesc('last_at')->orderByDesc('customer_id')->paginate(30)->withQueryString(),
            'filters' => self::FILTERS,
        ]);
    }

    public function show(Request $request, Customer $customer, CustomerHistory $history): View
    {
        $summary = $history->summary($customer->id)->first();
        abort_unless($summary, 404);

        return view('admin.customers.show', [
            'contact' => $summary,
            'managers' => app(OrderWorkflow::class)->managers(),
            'vehicles' => $customer->vehicles()->latest('id')->get(),
            'sources' => $this->vehicleSources($customer),
            'notes' => $customer->notes()->latest('id')->paginate(10, ['*'], 'notes')->withQueryString()->fragment('notes'),
            'reminders' => $customer->reminders()->with('assignee')
                ->when($request->integer('focus'), fn ($query, $id) => $query->orderByRaw('case when id = ? then 0 else 1 end', [$id]))
                ->orderByRaw("case when status = 'open' then 0 else 1 end")
                ->orderByRaw("case when status = 'open' then due_at end")->latest('updated_at')->latest('id')
                ->paginate(10, ['*'], 'reminders')->withQueryString()->fragment('reminders'),
            'events' => $history->timeline($customer->id)->paginate(30)->withQueryString()->fragment('history')->through($history->describe(...)),
        ]);
    }

    private function vehicleSources(Customer $customer): array
    {
        $sources = [];
        foreach ($customer->orders()->whereNotNull('vehicle_snapshot')->latest('id')->get(['id', 'number', 'vehicle_snapshot']) as $order) {
            $snapshot = $order->vehicle_snapshot;
            if (! empty($snapshot['label'])) {
                $label = implode(' · ', array_filter([$snapshot['label'], $snapshot['body_style'] ?? null, $snapshot['roof_type'] ?? null]));
                $sources[$label][route('admin.orders.show', $order)] = 'Заказ №'.$order->number;
            }
        }
        foreach ($customer->rentals()->whereNotNull('vehicle')->where('vehicle', '!=', '')->latest('id')->get(['id', 'vehicle']) as $rental) {
            $sources[$rental->vehicle][route('admin.rental-requests.show', $rental)] = 'Прокат №'.$rental->id;
        }

        foreach ($customer->callbacks()->where('request_type', 'vehicle_selection')->latest('id')
            ->get(['id', 'vehicle_make', 'vehicle_model', 'vehicle_year']) as $callback) {
            $sources[$callback->vehicleLabel()][route('admin.callback-requests.show', $callback)] = 'Подбор №'.$callback->id;
        }

        return $sources;
    }

    public function storeVehicle(Request $request, Customer $customer): RedirectResponse
    {
        $customer->vehicles()->create($this->vehicleData($request, $customer));

        return to_route('admin.customers.show', $customer)->with('success', 'Автомобиль добавлен.');
    }

    public function updateVehicle(Request $request, Customer $customer, CustomerVehicle $vehicle): RedirectResponse
    {
        $vehicle->update($this->vehicleData($request, $customer, $vehicle));

        return back()->with('success', 'Автомобиль обновлён.');
    }

    private function vehicleData(Request $request, Customer $customer, ?CustomerVehicle $vehicle = null): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:180', Rule::unique('customer_vehicles')->where('customer_id', $customer->id)->ignore($vehicle?->id)],
            'details' => ['nullable', 'string', 'max:1000'],
        ], ['label.required' => 'Укажите автомобиль.', 'label.unique' => 'Такой автомобиль уже есть в карточке.']);
    }

    public function destroyVehicle(Customer $customer, CustomerVehicle $vehicle): RedirectResponse
    {
        $vehicle->delete();

        return back()->with('success', 'Автомобиль удалён из карточки.');
    }

    public function storeNote(Request $request, Customer $customer): RedirectResponse
    {
        $customer->notes()->create([
            ...$this->noteData($request),
            'author_id' => $request->user()->id,
            'author_name' => $request->user()->name,
        ]);

        return to_route('admin.customers.show', $customer)->with('success', 'Заметка добавлена.');
    }

    public function updateNote(Request $request, Customer $customer, CustomerNote $note): RedirectResponse
    {
        abort_unless($note->canEdit($request->user()), 403);
        $note->update($this->noteData($request));

        return back()->with('success', 'Заметка обновлена.');
    }

    private function noteData(Request $request): array
    {
        return $request->validate(['body' => ['required', 'string', 'max:3000']], ['body.required' => 'Введите текст заметки.']);
    }

    public function destroyNote(Request $request, Customer $customer, CustomerNote $note): RedirectResponse
    {
        abort_unless($note->canEdit($request->user()), 403);
        $note->delete();

        return back()->with('success', 'Заметка удалена.');
    }
}
