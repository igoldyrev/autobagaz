<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptOrderTermsRequest;
use App\Http\Requests\CheckoutOrderRequest;
use App\Models\Order;
use App\Models\VehicleConfiguration;
use App\Models\YookassaPayment;
use App\Services\CartService;
use App\Services\OrderNotifications;
use App\Services\OrderReservations;
use App\Services\OrderTerms;
use App\Services\OrderWorkflow;
use App\Services\YookassaPayments;
use App\Support\OrderCheckoutTerms;
use App\Support\PersonalDataConsent;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonException;

class CheckoutController extends Controller
{
    public function create(Request $request, CartService $cart): View|RedirectResponse
    {
        $snapshot = $cart->checkoutSnapshot();
        $previous = $request->session()->get('checkout.previous');
        if ($snapshot === [] && ! $previous && ! $request->old('checkout_snapshot')) {
            return to_route('cart.index')->with('error', 'Добавьте товар в корзину, чтобы оформить заказ.');
        }
        if ($cart->pendingCompatibilityConfirmation($request->attributes->get('vehicleConfiguration'))) {
            return $this->redirectForCompatibilityConfirmation();
        }

        $checkoutToken = $request->session()->get(CheckoutOrderRequest::TOKEN_SESSION_KEY);
        if (! $checkoutToken || Order::query()->where('checkout_token', $checkoutToken)->exists()) {
            $checkoutToken = (string) Str::uuid();
            $request->session()->put(CheckoutOrderRequest::TOKEN_SESSION_KEY, $checkoutToken);
        }

        // Validation errors must not hide changes that happened since the form was shown.
        $oldSnapshot = $request->old('checkout_snapshot');
        if (! $previous && is_string($oldSnapshot)) {
            try {
                $oldSnapshot = json_decode(Crypt::decryptString($oldSnapshot), true, 512, JSON_THROW_ON_ERROR);
                if (($oldSnapshot['token'] ?? null) === $checkoutToken && is_array($oldSnapshot['items'] ?? null)) {
                    $previous = $oldSnapshot['items'];
                }
            } catch (DecryptException|JsonException $exception) {
                // An invalid snapshot is reported by CheckoutOrderRequest; render fresh conditions.
            }
        }

        $changes = $previous ? $cart->checkoutChanges($previous, $snapshot) : [];
        $checkoutSnapshot = Crypt::encryptString(json_encode(['token' => $checkoutToken, 'items' => $snapshot], JSON_THROW_ON_ERROR));
        $total = array_sum(array_map(fn (array $item) => $item['price'] * $item['quantity'], $snapshot));
        $installationService = collect($snapshot)->first(fn (array $item) => $item['product_id'] === null);
        $canPayOnline = $total > 0 && YookassaPayments::enabled();

        return view('checkout.create', compact('snapshot', 'installationService', 'checkoutToken', 'checkoutSnapshot', 'changes', 'total', 'canPayOnline'));
    }

    public function store(CheckoutOrderRequest $request, CartService $cart, OrderNotifications $notifications): RedirectResponse
    {
        $checkoutToken = $request->validated('checkout_token');
        $existingOrder = Order::query()->where('checkout_token', $checkoutToken)->first();
        if ($existingOrder) {
            return $this->redirectToThanks($request, $existingOrder);
        }

        $confirmed = json_decode(Crypt::decryptString($request->validated('checkout_snapshot')), true, 512, JSON_THROW_ON_ERROR)['items'];

        try {
            $order = DB::transaction(function () use ($request, $cart, $confirmed, $notifications) {
                $snapshot = $cart->checkoutSnapshot(lock: true);
                // Another submission may have completed while we waited for the product locks.
                $existingOrder = Order::query()->where('checkout_token', $request->validated('checkout_token'))->first();
                if ($existingOrder) {
                    return $this->redirectToThanks($request, $existingOrder);
                }
                if ($cart->pendingCompatibilityConfirmation($request->attributes->get('vehicleConfiguration'))) {
                    return $this->redirectForCompatibilityConfirmation();
                }
                if ($snapshot !== $confirmed || $snapshot === []) {
                    return $snapshot;
                }

                $items = collect($snapshot)->map(fn (array $item) => [
                    'product_id' => $item['product_id'],
                    'product_name' => $item['name'],
                    'unit_price' => number_format($item['price'] / 100, 2, '.', ''),
                    'quantity' => $item['quantity'],
                    'total' => number_format($item['price'] * $item['quantity'] / 100, 2, '.', ''),
                ]);

                $order = Order::query()->create([
                    ...$request->safe()->except(['website', 'checkout_snapshot', 'personal_data_consent', 'consent_version']),
                    ...PersonalDataConsent::attributes(),
                    'assignee_id' => app(OrderWorkflow::class)->defaultAssigneeId(),
                    'total' => number_format(array_sum(array_map(fn (array $item) => $item['price'] * $item['quantity'], $snapshot)) / 100, 2, '.', ''),
                    'vehicle_snapshot' => $this->vehicleSnapshot($request),
                    'checkout_terms' => OrderCheckoutTerms::snapshot(),
                ]);
                $order->update(['number' => sprintf('AB-%06d', $order->id)]);
                $order->items()->createMany($items->all());
                app(OrderReservations::class)->create($order);
                $notifications->recordOrder($order);

                return $order->load('items');
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // A concurrent submission may have committed this checkout first.
            $existingOrder = Order::query()->where('checkout_token', $checkoutToken)->first();
            if (! $existingOrder) {
                throw $exception;
            }

            return $this->redirectToThanks($request, $existingOrder);
        }

        if ($order instanceof RedirectResponse) {
            return $order;
        }

        if (is_array($order)) {
            return to_route('checkout.create')
                ->withInput($request->except(['_token', 'website', 'checkout_snapshot']))
                ->with('checkout.previous', $confirmed);
        }

        $request->session()->forget('checkout.previous');
        $cart->clear();
        $notifications->dispatchPending(orderId: $order->id);

        $request->session()->put('checkout.created_order_id', $order->id);

        return $this->redirectToThanks($request, $order);
    }

    public function thanks(Request $request, YookassaPayments $payments): Response
    {
        $order = $this->sessionOrder($request);
        $checkoutGoal = $request->session()->pull('checkout.created_order_id') === $order->id
            ? ['name' => 'order_created', 'params' => ['order_price' => (float) $order->total, 'currency' => 'RUB']]
            : null;

        return response()->view('checkout.thanks', [
            'checkoutGoal' => $checkoutGoal,
            'completedOrderId' => $order->id,
            'onlinePaymentAmount' => $payments->amountFor($order),
        ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function openOrder(Request $request): RedirectResponse
    {
        return redirect()->to($this->sessionOrder($request)->customerUrl())
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function sessionOrder(Request $request): Order
    {
        return Order::query()->findOrFail($request->session()->get('checkout.completed_order_id'));
    }

    private function redirectToThanks(Request $request, Order $order): RedirectResponse
    {
        $request->session()->put('checkout.completed_order_id', $order->id);

        return to_route('checkout.thanks');
    }

    private function redirectForCompatibilityConfirmation(): RedirectResponse
    {
        return to_route('cart.index')->with('error', 'Подтвердите в корзине покупку багажника для другого автомобиля.');
    }

    public function success(Order $order, YookassaPayments $payments): Response
    {
        $order->load('items', 'reservations.product');

        return response()->view('checkout.success', [
            'order' => $order,
            'latestTerms' => $order->termsVersions()->first(),
            'acceptedTerms' => $order->termsVersions()->whereNotNull('accepted_at')->first(),
            'onlinePaymentAmount' => $payments->amountFor($order),
        ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function startCompletedOrderPayment(Request $request, YookassaPayments $payments): RedirectResponse
    {
        $order = $this->sessionOrder($request);
        $validated = $request->validate(['order_id' => ['required', 'integer']]);
        abort_unless((int) $validated['order_id'] === $order->id, 409, 'Страница заказа устарела. Откройте нужный заказ для оплаты.');

        return $this->startPayment($request, $order, $payments);
    }

    public function startPayment(Request $request, Order $order, YookassaPayments $payments): RedirectResponse
    {
        try {
            $url = $payments->start($order);
        } catch (ValidationException $exception) {
            return redirect()->to($order->customerUrl())->withErrors($exception->validator);
        }

        if ($url === null) {
            return redirect()->to($order->customerUrl());
        }

        $request->session()->put('checkout.payment_orders.'.$order->id, true);

        return redirect()->away($url)->header('Referrer-Policy', 'no-referrer');
    }

    public function returnFromPayment(Request $request, string $requestId, YookassaPayments $payments): RedirectResponse
    {
        $payment = YookassaPayment::query()->where('request_id', $requestId)->firstOrFail();
        if (! $request->session()->has('checkout.payment_orders.'.$payment->order_id)) {
            return to_route('home')->header('Referrer-Policy', 'no-referrer');
        }

        $order = Order::query()->findOrFail($payment->order_id);
        $destination = redirect()->to($order->customerUrl())->header('Referrer-Policy', 'no-referrer');
        try {
            $payments->refresh($payment);
        } catch (ValidationException) {
            return $destination->with('success', 'Проверяем результат оплаты. Обновите страницу через минуту.');
        }

        return $destination->with('success', match ($payment->fresh()->status) {
            'succeeded' => 'Оплата подтверждена.',
            'canceled' => 'Платёж отменён. Можно попробовать снова.',
            'review' => 'Для подтверждения оплаты нужна сверка с менеджером.',
            default => 'Проверяем результат оплаты. Обновите страницу через минуту.',
        });
    }

    public function acceptTerms(AcceptOrderTermsRequest $request, Order $order): RedirectResponse
    {
        app(OrderTerms::class)->accept($order, (int) $request->validated('version'));

        return redirect()->to($order->customerUrl())->with('success', 'Вы подтвердили предложенные условия заказа.')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** @return array<string, int|string|null>|null */
    private function vehicleSnapshot(Request $request): ?array
    {
        $vehicle = $request->attributes->get('vehicleConfiguration');
        if (! $vehicle instanceof VehicleConfiguration) {
            return null;
        }

        $year = $request->attributes->get('vehicleYear');

        return [
            'configuration_id' => $vehicle->id,
            'label' => $vehicle->labelForYear($year),
            'make' => $vehicle->generation?->vehicleModel?->make?->name,
            'model' => $vehicle->generation?->vehicleModel?->name,
            'generation' => $vehicle->generation?->display_name,
            'configuration' => $vehicle->display_name,
            'body_style' => $vehicle->bodyStyle?->name,
            'roof_type' => $vehicle->roofType?->name,
            'year' => $year,
        ];
    }
}
