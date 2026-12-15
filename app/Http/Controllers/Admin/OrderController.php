<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderStatusRequest;
use App\Http\Requests\Admin\OrderTermsRequest;
use App\Models\Order;
use App\Models\Product;
use App\Services\CustomerHistory;
use App\Services\OrderReservations;
use App\Services\OrderTerms;
use App\Services\OrderWorkflow;
use App\Services\YookassaSettlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $archived = $request->routeIs('admin.orders.archive');
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'response' => ['nullable', Rule::in(['waiting', 'overdue', 'answered'])]]);
        $search = trim($filters['search'] ?? '');
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
        $phoneDigits = preg_match('/^[+0-9()\s-]+$/', $search) ? preg_replace('/\D/', '', $search) : '';

        if (strlen($phoneDigits) === 11 && in_array($phoneDigits[0], ['7', '8'], true)) {
            $phoneDigits = substr($phoneDigits, 1);
        }

        $orders = Order::query()->with('assignee', 'acceptedTermsVersion', 'reservations')
            ->when($archived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->unarchived())
            ->responseState($filters['response'] ?? null)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->boolean('mine'), fn ($query) => $query->where('assignee_id', $request->user()->id))
            ->when(! $request->boolean('mine') && $request->filled('assignee_id'), fn ($query) => $query->where('assignee_id', $request->input('assignee_id')))
            ->when($search !== '', function ($query) use ($pattern, $phoneDigits) {
                $query->where(function ($query) use ($pattern, $phoneDigits) {
                    $query->whereRaw("LOWER(number) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]);
                    if ($phoneDigits !== '') {
                        $phoneSql = 'phone';
                        $bindings = [];
                        foreach (['+', '(', ')', '-', ' ', "\t", "\r", "\n", "\v", "\f"] as $separator) {
                            $phoneSql = "REPLACE($phoneSql, ?, '')";
                            $bindings[] = $separator;
                        }
                        $query->orWhereRaw($phoneSql.' LIKE ?', [...$bindings, '%'.$phoneDigits.'%']);
                    }
                });
            })
            ->latest($archived ? 'archived_at' : 'created_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'previous' => app(CustomerHistory::class)->previous($orders->getCollection()),
            'archived' => $archived,
            'managers' => app(OrderWorkflow::class)->managers(),
        ]);
    }

    public function show(Request $request, Order $order, YookassaSettlements $settlements): View
    {
        $filters = $request->validate(['product_search' => ['nullable', 'string', 'max:120']]);
        $search = trim($filters['product_search'] ?? '');
        $products = $search === '' ? collect() : Product::query()->active()
            ->where('name', 'like', '%'.$search.'%')->orderBy('name')->limit(20)->get(['id', 'name', 'price']);
        $oldProductIds = collect(array_keys((array) $request->old('additional_items', [])))
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false && (int) $id > 0)->take(100)->all();
        if ($oldProductIds !== []) {
            $products = $products->merge(Product::query()->whereIn('id', $oldProductIds)->get(['id', 'name', 'price']))->unique('id');
        }

        $payment = $settlements->payment($order);

        $receiptError = null;
        $receiptLines = [];
        if ($payment && $order->payment_status === 'paid') {
            try {
                $receiptLines = $settlements->lines($order, $payment);
            } catch (ValidationException $exception) {
                $receiptError = $exception->errors()['receipt'][0];
            }
        }

        return view('admin.orders.show', [
            'previous' => app(CustomerHistory::class)->previous(collect([$order])),
            'receiptError' => $receiptError,
            'settlements' => $payment?->settlements ?? collect(),
            'receiptLines' => $receiptLines,
            'additionalProducts' => $products,
            'productSearch' => $search,
            'order' => $order->load('items.product', 'assignee', 'reservations.product'),
            'managers' => app(OrderWorkflow::class)->managers(),
            'history' => app(OrderWorkflow::class)->history($order),
            'latestTerms' => $order->termsVersions()->first(),
            'acceptedTerms' => $order->acceptedTermsVersion,
            'paymentEvents' => $order->paymentEvents()->latest()->latest('id')
                ->get(['type', 'provider', 'amount', 'created_at', 'reference']),
            'paymentAttempts' => $order->yookassaPayments()->latest()->latest('id')
                ->get(['status', 'amount', 'created_at', 'request_id', 'payment_id']),
        ]);
    }

    public function storeTerms(OrderTermsRequest $request, Order $order): RedirectResponse
    {
        app(OrderTerms::class)->propose($order, $request->user(), $request->validated());

        return to_route('admin.orders.show', $order)->with('success', 'Изменения сохранены. Передайте покупателю ссылку на заказ для подтверждения.');
    }

    public function update(OrderStatusRequest $request, Order $order): RedirectResponse
    {
        app(OrderWorkflow::class)->update($order, $request->user(), $request->validated());

        return to_route('admin.orders.show', $order)->with('success', 'Заказ обновлён.');
    }

    public function settle(Request $request, Order $order, YookassaSettlements $settlements): RedirectResponse
    {
        $data = $request->validate([
            'confirmed' => ['accepted'], 'quantities' => ['required', 'array', 'max:100'],
            'quantities.*' => ['required', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($request, $order, $settlements, $data) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $receipt = $settlements->record($locked, $data['quantities']);
            if ($receipt) {
                app(OrderReservations::class)->log($locked, 'Подтверждена передача для чека зачёта №'.$receipt->id.'.', $request->user());
            }
        }, 3);

        return back()->with('success', 'Подтверждённое количество учтено для зачёта предоплаты.');
    }

    public function reserve(Request $request, Order $order): RedirectResponse
    {
        app(OrderReservations::class)->reserveArrived($order, $request->user());

        return back()->with('success', 'Резерв поступивших товаров проверен.');
    }

    public function fulfill(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'expected_status' => ['required', Rule::in(array_keys(Order::statusLabels()))],
            'expected_terms_version' => ['required', 'integer', 'min:0'],
            'expected_fulfillment_version' => ['required', 'integer', 'min:0'],
            'quantities' => ['required', 'array', 'max:100'],
            'quantities.*' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'fulfilled' => ['required', 'accepted'],
        ]);
        app(OrderReservations::class)->fulfillPart($order, $request->user(), $data);

        return back()->with('success', 'Передача товаров учтена. Резерв оставшегося количества сохранён.');
    }

    public function receiveReturn(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'reason' => ['required', 'string', 'max:1000'], 'received' => ['required', 'accepted'],
            'expected_returned' => ['required', 'integer', 'min:0'],
        ]);
        app(OrderReservations::class)->receiveReturn($order, $request->user(), (int) $data['product_id'], (int) $data['quantity'], $data['reason'], (int) $data['expected_returned']);

        return back()->with('success', 'Фактический возврат принят, физический остаток увеличен.');
    }
}
