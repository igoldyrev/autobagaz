<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\CallbackRequest;
use App\Models\CustomerReminder;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VehicleConfiguration;
use App\Services\AdminRequestCounts;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        /** @var User $user */
        $user = auth()->user();
        $canManageProducts = $user->hasPermission(User::PERMISSION_PRODUCTS);
        $canManageVehicles = $user->hasPermission(User::PERMISSION_VEHICLES);
        $canManageOrders = $user->hasPermission(User::PERMISSION_ORDERS);

        $attentionItems = [];
        $newRequests = $canManageOrders ? AdminRequestCounts::get() : null;
        $metrics = [];
        $orderStatistics = [];
        $recentOrders = [];

        if ($canManageOrders) {
            $totals = Order::query()->unarchived()
                ->selectRaw('status, count(*) as quantity, sum(total) as amount')
                ->groupBy('status')->get()->keyBy('status');

            $orderStatistics = collect(Order::statusLabels())->map(fn (string $label, string $status) => [
                'label' => $label,
                'total' => (int) ($totals[$status]->quantity ?? 0),
                'amount' => (float) ($totals[$status]->amount ?? 0),
                'url' => route('admin.orders.index', ['status' => $status]),
            ])->values();

            $recentOrders = Order::query()->unarchived()->with('acceptedTermsVersion')
                ->latest('created_at')->latest('id')->limit(5)
                ->get(['id', 'number', 'status', 'delivery_method', 'total', 'created_at']);

            $metrics = [
                ['icon' => 'orders', 'label' => 'Новые заказы', 'count' => $newRequests->orders,
                    'url' => route('admin.orders.index', ['status' => Order::STATUS_NEW])],
                ['priority' => false, 'icon' => 'box', 'label' => 'Заказы в работе', 'count' => (int) ($totals[Order::STATUS_IN_PROGRESS]->quantity ?? 0),
                    'url' => route('admin.orders.index', ['status' => Order::STATUS_IN_PROGRESS])],
                ['icon' => 'phone', 'label' => 'Перезвонить', 'count' => $newRequests->callbacks,
                    'url' => route('admin.callback-requests.index', ['status' => CallbackRequest::STATUS_NEW])],
                ['icon' => 'calendar', 'label' => 'Новые заявки на прокат', 'count' => $newRequests->rentals,
                    'url' => route('admin.rental-requests.index', ['status' => 'new'])],
            ];

            $due = CustomerReminder::query()->open()->throughToday()->where('assignee_id', $user->id)->count();
            if ($due) {
                $attentionItems[] = [
                    'label' => 'Мои напоминания на сегодня и просроченные', 'count' => $due,
                    'url' => route('admin.customers.reminders.index', ['filter' => 'due']), 'priority' => true,
                ];
            }

            foreach ($metrics as $metric) {
                if ($metric['count'] > 0 && ($metric['priority'] ?? true)) {
                    $attentionItems[] = $metric + ['priority' => true];
                }
            }
        }

        if ($canManageProducts) {
            $productsWithoutImages = Product::query()->doesntHave('images')->count();
            $inactiveProducts = Product::query()->where('is_active', false)->count();
            $roofRacksWithoutFitments = Product::query()
                ->whereHas('roofRack')
                ->where('is_active', true)
                ->whereDoesntHave('fitments', fn ($query) => $query->active()->where('fitment_product.status', 'active'))
                ->count();

            if ($productsWithoutImages > 0) {
                $attentionItems[] = [
                    'count' => $productsWithoutImages,
                    'label' => 'Товары без фотографий',
                    'url' => route('admin.products.index'),
                ];
            }

            if ($inactiveProducts > 0) {
                $attentionItems[] = [
                    'count' => $inactiveProducts,
                    'label' => 'Скрытые товары',
                    'url' => route('admin.products.index'),
                ];
            }

            if ($roofRacksWithoutFitments > 0) {
                $attentionItems[] = [
                    'count' => $roofRacksWithoutFitments,
                    'label' => 'Опубликованные багажники без применяемости',
                    'url' => route('admin.products.roof-racks.index', ['quality' => 'without_fitments']),
                ];
            }
        }

        if ($canManageVehicles) {
            $configurationsWithoutFitments = VehicleConfiguration::query()->whereDoesntHave('fitments', fn ($query) => $query->active())->count();

            if ($configurationsWithoutFitments > 0) {
                $attentionItems[] = [
                    'count' => $configurationsWithoutFitments,
                    'label' => 'Конфигурации без совместимости',
                    'url' => route('admin.vehicles.configurations.quality'),
                ];
            }
        }

        return view('admin.dashboard', [
            'productStatistics' => $canManageProducts ? [
                $this->productStatistic('roofRack', 'Автобагажники', 'admin.products.roof-racks.index'),
                $this->productStatistic('autoBox', 'Автомобильные боксы', 'admin.products.auto-boxes.index'),
                $this->productStatistic('bikeRack', 'Велокрепления', 'admin.products.bike-racks.index'),
                $this->productStatistic('skiRack', 'Лыжные крепления', 'admin.products.ski-racks.index'),
            ] : [],
            'newRequests' => $newRequests,
            'orderStatistics' => $orderStatistics,
            'metrics' => $metrics,
            'recentOrders' => $recentOrders,
            'attentionItems' => $attentionItems,
            'canManageProducts' => $canManageProducts,
            'canManageVehicles' => $canManageVehicles,
            'canManageOrders' => $canManageOrders,
            'recentActivities' => $user->isSuperAdmin()
                ? AdminActivityLog::query()->latest('created_at')->latest('id')->limit(5)->get()
                : null,
        ]);
    }

    /** @return array{label: string, total: int, active: int, url: string} */
    private function productStatistic(string $relation, string $label, string $routeName): array
    {
        $query = Product::query()->whereHas($relation);

        return [
            'label' => $label,
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('is_active', true)->count(),
            'url' => route($routeName),
        ];
    }
}
