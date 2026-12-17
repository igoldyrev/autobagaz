<?php

namespace App\Http\Controllers;

use App\Compatibility\CompatibilityContext;
use App\Models\CatalogCategory;
use App\Models\Product;
use App\Models\VehicleMake;
use App\Services\CatalogProductFilter;
use App\Services\CompatibilityService;
use App\Services\VehicleCatalogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RoofRackCategoryController extends Controller
{
    public function index(Request $request, CatalogProductFilter $productFilter, CompatibilityService $compatibility): View
    {
        $rootCategory = $this->rootCategory();
        $specialCategories = $rootCategory->children()
            ->active()
            ->where('kind', 'special')
            ->get();
        $vehicleMakes = $rootCategory->vehicleMakes()
            ->visibleInRoofRackCatalog()
            ->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        $categories = $specialCategories->concat($vehicleMakes)->values();

        $selectedVehicle = $request->attributes->get('vehicleConfiguration');
        $showAllRoofRacks = $selectedVehicle && $request->boolean('show_all');
        [$products, $filterOptions, $filters, $unfilteredProductCount] = $this->filteredProducts(
            $request,
            Product::query()->active()->whereHas('roofRack'),
            $productFilter,
            perPage: 12,
            showAllRoofRacks: $showAllRoofRacks,
        );

        $roofRackCompatibility = null;
        if ($showAllRoofRacks) {
            $pageProducts = $products->getCollection()->loadMissing([
                'productType', 'fitments.configurations' => fn ($query) => $query->whereKey($selectedVehicle->id),
            ]);
            $roofRackCompatibility = $compatibility->checkMany($pageProducts, new CompatibilityContext($selectedVehicle));
        }

        return view('catalog.categories.index', compact(
            'rootCategory', 'categories', 'selectedVehicle', 'products', 'filterOptions', 'filters', 'unfilteredProductCount',
            'showAllRoofRacks', 'roofRackCompatibility',
        ));
    }

    public function show(Request $request, string $category, CatalogProductFilter $productFilter): View
    {
        $rootCategory = $this->rootCategory();
        $currentCategory = $rootCategory->vehicleMakes()
            ->active()
            ->where('slug', $category)
            ->first();

        if ($currentCategory) {
            $models = $currentCategory->models()->visibleInRoofRackCatalog()->get();
            $popularModels = $this->popularModels($currentCategory, $models);
            $productQuery = Product::query()
                ->active()
                ->whereHas('roofRack')
                ->whereHas('fitments', fn (Builder $fitments) => $fitments
                    ->active()
                    ->where('fitment_product.status', 'active')
                    ->whereHas('configurations', fn (Builder $configurations) => $configurations
                        ->active()
                        ->whereHas('generation', fn (Builder $generations) => $generations
                            ->active()
                            ->whereHas('vehicleModel', fn (Builder $models) => $models
                                ->active()
                                ->where('vehicle_make_id', $currentCategory->id)))));
            $isVehicleMake = true;
        } else {
            $currentCategory = $rootCategory->children()
                ->active()
                ->where('kind', 'special')
                ->where('slug', $category)
                ->firstOrFail();
            $models = collect();
            $popularModels = collect();
            $productQuery = Product::query()
                ->active()
                ->whereHas('categories', fn (Builder $query) => $query->whereKey($currentCategory->id));
            $isVehicleMake = false;
        }

        [$products, $filterOptions, $filters, $unfilteredProductCount] = $this->filteredProducts($request, $productQuery, $productFilter);

        $request->attributes->set('emptyRoofRackBranch', $isVehicleMake && $models->isEmpty());

        return view('catalog.categories.show', compact(
            'rootCategory',
            'currentCategory',
            'models',
            'popularModels',
            'products',
            'isVehicleMake',
            'filterOptions',
            'filters',
            'unfilteredProductCount',
        ));
    }

    public function showModel(Request $request, string $category, string $model, CatalogProductFilter $productFilter): View
    {
        $rootCategory = $this->rootCategory();
        $currentCategory = $rootCategory->vehicleMakes()
            ->active()
            ->where('slug', $category)
            ->firstOrFail();
        $currentModel = $currentCategory->models()
            ->active()
            ->where('slug', $model)
            ->firstOrFail();
        $generations = $currentModel->generations()
            ->visibleInRoofRackCatalog()
            ->withCount(['configurations' => fn (Builder $configurations) => $configurations->visibleInRoofRackCatalog()])
            ->get();
        [$products, $filterOptions, $filters, $unfilteredProductCount] = $this->filteredProducts(
            $request,
            Product::query()
                ->active()
                ->whereHas('roofRack')
                ->whereHas('fitments', fn (Builder $fitments) => $fitments
                    ->active()
                    ->where('fitment_product.status', 'active')
                    ->whereHas('configurations', fn (Builder $configurations) => $configurations
                        ->active()
                        ->whereHas('generation', fn (Builder $generations) => $generations
                            ->active()
                            ->where('vehicle_model_id', $currentModel->id)))),
            $productFilter,
        );

        $request->attributes->set('emptyRoofRackBranch', $generations->isEmpty());

        return view('catalog.models.show', compact(
            'rootCategory',
            'currentCategory',
            'currentModel',
            'generations',
            'products',
            'filterOptions',
            'filters',
            'unfilteredProductCount',
        ));
    }

    public function showGeneration(
        Request $request,
        string $category,
        string $model,
        string $generation,
        CatalogProductFilter $productFilter,
    ): View|RedirectResponse {
        $rootCategory = $this->rootCategory();
        $currentCategory = $rootCategory->vehicleMakes()
            ->active()
            ->where('slug', $category)
            ->firstOrFail();
        $currentModel = $currentCategory->models()
            ->active()
            ->where('slug', $model)
            ->firstOrFail();
        $currentGeneration = $currentModel->generations()
            ->active()
            ->where('slug', $generation)
            ->first();

        if (! $currentGeneration) {
            $legacyConfiguration = $currentModel->generations()
                ->whereHas('configurations', fn (Builder $configurations) => $configurations
                    ->active()
                    ->where('slug', $generation))
                ->with(['configurations' => fn ($configurations) => $configurations
                    ->active()
                    ->where('slug', $generation)])
                ->firstOrFail();

            return redirect()->route('catalog.autobagazhniki.configuration.show', [
                $currentCategory->slug,
                $currentModel->slug,
                $legacyConfiguration->slug,
                $legacyConfiguration->configurations->first()->slug,
            ], 301);
        }

        $configurations = $currentGeneration->configurations()
            ->visibleInRoofRackCatalog()
            ->with(['bodyStyle', 'roofType'])
            ->get();

        [$products, $filterOptions, $filters, $unfilteredProductCount] = $this->filteredProducts(
            $request,
            Product::query()
                ->active()
                ->whereHas('roofRack')
                ->whereHas('fitments', fn (Builder $fitments) => $fitments
                    ->active()
                    ->where('fitment_product.status', 'active')
                    ->whereHas('configurations', fn (Builder $configurations) => $configurations
                        ->active()
                        ->where('vehicle_generation_id', $currentGeneration->id))),
            $productFilter,
        );

        $request->attributes->set('emptyRoofRackBranch', $configurations->isEmpty());

        return view('catalog.generations.show', compact(
            'rootCategory',
            'currentCategory',
            'currentModel',
            'currentGeneration',
            'configurations',
            'products',
            'filterOptions',
            'filters',
            'unfilteredProductCount',
        ));
    }

    public function showConfiguration(
        Request $request,
        string $category,
        string $model,
        string $generation,
        string $configuration,
        CatalogProductFilter $productFilter,
    ): View {
        $rootCategory = $this->rootCategory();
        $currentCategory = $rootCategory->vehicleMakes()->active()->where('slug', $category)->firstOrFail();
        $currentModel = $currentCategory->models()->active()->where('slug', $model)->firstOrFail();
        $currentGeneration = $currentModel->generations()->active()->where('slug', $generation)->firstOrFail();
        $currentConfiguration = $currentGeneration->configurations()
            ->active()
            ->with(['bodyStyle', 'roofType'])
            ->where('slug', $configuration)
            ->firstOrFail();

        [$products, $filterOptions, $filters, $unfilteredProductCount] = $this->filteredProducts(
            $request,
            Product::query()
                ->active()
                ->whereHas('roofRack')
                ->whereHas('fitments', fn (Builder $fitments) => $fitments
                    ->active()
                    ->where('fitment_product.status', 'active')
                    ->whereHas('configurations', fn (Builder $configurations) => $configurations
                        ->whereKey($currentConfiguration->id))),
            $productFilter,
        );

        // A saved vehicle can narrow the results even on a populated configuration page.
        if ($unfilteredProductCount === 0) {
            $empty = ! $request->attributes->get('vehicleConfiguration')
                || ! $currentConfiguration->newQuery()->whereKey($currentConfiguration->id)->visibleInRoofRackCatalog()->exists();
            $request->attributes->set('emptyRoofRackBranch', $empty);
        }

        return view('catalog.configurations.show', compact(
            'rootCategory', 'currentCategory', 'currentModel', 'currentGeneration', 'currentConfiguration',
            'products', 'filterOptions', 'filters', 'unfilteredProductCount',
        ));
    }

    /** @return array{0: Collection|LengthAwarePaginator, 1: array<string, mixed>, 2: array<string, mixed>, 3: int} */
    private function filteredProducts(Request $request, Builder $query, CatalogProductFilter $productFilter, ?int $perPage = null, bool $showAllRoofRacks = false): array
    {
        $selectedVehicle = $request->attributes->get('vehicleConfiguration');
        if ($selectedVehicle && ! $showAllRoofRacks) {
            $query->whereKey(app(VehicleCatalogService::class)->compatibleRoofRackIds($selectedVehicle));
        }

        $availableProducts = (clone $query)->with('roofRack.manufacturer')->orderBy('name')->get();
        $filters = $productFilter->values($request);
        $products = $productFilter->applySorting($productFilter->apply(clone $query, $filters), $filters)
            ->with(['images', 'roofRack.manufacturer', 'autoBox']);
        $products = $perPage
            ? $products->paginate($perPage)->withQueryString()->fragment('roof-rack-products')
            : $products->get();

        return [$products, $productFilter->options($availableProducts), $filters, $availableProducts->count()];
    }

    private function rootCategory(): CatalogCategory
    {
        return CatalogCategory::query()
            ->active()
            ->whereNull('parent_id')
            ->where('slug', 'autobagazhniki')
            ->firstOrFail();
    }

    /**
     * Быстрые ссылки на наиболее востребованные модели поддерживаются отдельно
     * от порядка полного справочника: сортировка в нём не означает популярность.
     */
    private function popularModels(VehicleMake $make, Collection $models): Collection
    {
        $popularModelNames = [
            'toyota' => ['Camry', 'RAV 4', 'Corolla', 'Land Cruiser', 'Highlander'],
        ];

        return $models
            ->toBase()
            ->keyBy('name')
            ->only($popularModelNames[$make->slug] ?? [])
            ->values();
    }
}
