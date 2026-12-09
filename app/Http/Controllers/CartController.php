<?php

namespace App\Http\Controllers;

use App\Compatibility\CompatibilityResult;
use App\Http\Requests\CartItemRequest;
use App\Models\Product;
use App\Services\CartService;
use App\Services\CompatibilityService;
use App\Services\RecentlyViewedProductService;
use App\Services\RoofRackRecommendationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(Request $request, CartService $cart, RecentlyViewedProductService $recentlyViewed, RoofRackRecommendationService $roofRackRecommendations, CompatibilityService $compatibility): View
    {
        $items = $cart->contents();
        $products = new Collection($items->pluck('product')->all());
        $products->load(['productType', 'autoBox', 'bikeRack', 'skiRack', 'roofRack']);
        $roofRackAccessories = $products->filter(fn (Product $product): bool => $roofRackRecommendations->requiresRoofRack($product));
        $accessory = $roofRackAccessories->first();
        $ownsCrossbars = $roofRackRecommendations->ownsCrossbars();
        $roofRacks = $products->filter(fn (Product $product): bool => $product->roofRack !== null);
        $hasRoofRack = $roofRacks->isNotEmpty();
        $selectedVehicle = $request->attributes->get('vehicleConfiguration');
        $incompatibleRoofRackIds = $cart->incompatibleRoofRackIds($selectedVehicle);
        $recommendedRoofRack = $selectedVehicle && $accessory && ! $hasRoofRack && ! $ownsCrossbars
            ? $roofRackRecommendations->recommend($accessory, $selectedVehicle)
            : null;
        $installationService = $cart->selectedInstallationService();
        $compatibleRacksByBox = [];
        if ($selectedVehicle && ! $ownsCrossbars && $hasRoofRack && $incompatibleRoofRackIds === []) {
            $roofRacks->load(['fitments.configurations' => fn ($query) => $query->whereKey($selectedVehicle->id)]);
            foreach ($roofRackAccessories->filter(fn (Product $product): bool => $product->autoBox !== null) as $box) {
                $compatibleRacksByBox[$box->id] = $roofRacks->first(
                    fn (Product $rack): bool => $compatibility->checkTechnicalPair($box, $rack, $selectedVehicle)->status === CompatibilityResult::COMPATIBLE,
                );
            }
        }

        return view('cart.index', [
            'items' => $items,
            'total' => $cart->total($installationService),
            'installationService' => $installationService,
            'recentProducts' => $recentlyViewed->products(),
            'roofRackAccessory' => $accessory,
            'roofRackAccessories' => $roofRackAccessories,
            'ownsCrossbars' => $ownsCrossbars,
            'recommendedRoofRack' => $recommendedRoofRack,
            'hasRackAndAccessory' => $accessory !== null && $hasRoofRack,
            'compatibleRacksByBox' => $compatibleRacksByBox,
            'incompatibleRoofRackIds' => $incompatibleRoofRackIds,
            'pendingCompatibilityConfirmation' => $cart->pendingCompatibilityConfirmation($selectedVehicle, $incompatibleRoofRackIds),
        ]);
    }

    public function confirmCompatibility(Request $request, CartService $cart): RedirectResponse
    {
        $data = $request->validate(['confirmation' => ['required', 'string', 'size:64']]);
        if (! $cart->confirmCompatibility($request->attributes->get('vehicleConfiguration'), $data['confirmation'])) {
            return to_route('cart.index')->with('error', 'Условия проверки изменились. Проверьте совместимость товаров в корзине.');
        }

        return to_route('checkout.create');
    }

    public function updateCrossbars(Request $request, RoofRackRecommendationService $recommendations): RedirectResponse
    {
        $request->validate(['owns_crossbars' => ['required', 'boolean']]);
        $recommendations->setOwnCrossbars($request->boolean('owns_crossbars'));

        return to_route('cart.index');
    }

    public function store(CartItemRequest $request, Product $product, CartService $cart): RedirectResponse
    {
        abort_unless($product->is_active, 404);

        $cart->add($product, $request->integer('quantity', 1));

        if ($request->boolean('installation_service') && $product->roofRack) {
            $cart->addInstallationService();
        }

        return to_route('cart.index')->with('success', 'Товар добавлен в корзину.');
    }

    public function storeKit(Request $request, Product $product, Product $roofRack, CartService $cart, RoofRackRecommendationService $roofRackRecommendations): RedirectResponse
    {
        abort_unless($product->is_active && $roofRack->is_active && $roofRack->roofRack, 404);

        $vehicle = $request->attributes->get('vehicleConfiguration');
        $recommendedRoofRack = $vehicle ? $roofRackRecommendations->recommend($product, $vehicle) : null;
        if (! $recommendedRoofRack || $recommendedRoofRack->isNot($roofRack)) {
            return to_route('products.show', $product)->with('error', 'Не удалось подтвердить совместимость комплекта. Выберите автомобиль и попробуйте снова.');
        }

        $cart->add($product);
        $cart->add($roofRack);

        if ($request->boolean('installation_service')) {
            $cart->addInstallationService();
        }

        return to_route('cart.index')->with('success', 'Комплект добавлен в корзину.');
    }

    public function update(CartItemRequest $request, Product $product, CartService $cart): RedirectResponse|JsonResponse
    {
        $quantity = $request->integer('quantity');
        $cart->update($product, $quantity);

        if ($request->expectsJson()) {
            return response()->json([
                'line_total' => (float) $product->price * $quantity,
                'stock' => $product->available_stock,
                'cart_total' => $cart->total(),
                'cart_count' => $cart->count(),
            ]);
        }

        return to_route('cart.index')->with('success', 'Корзина обновлена.');
    }

    public function destroy(Product $product, CartService $cart): RedirectResponse
    {
        $cart->remove($product);

        return to_route('cart.index')->with('success', 'Товар удалён из корзины.');
    }

    public function destroyInstallationService(CartService $cart): RedirectResponse
    {
        $cart->removeInstallationService();

        return to_route('cart.index')->with('success', 'Услуга установки удалена из корзины.');
    }
}
