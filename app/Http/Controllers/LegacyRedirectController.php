<?php

namespace App\Http\Controllers;

use App\Models\AutoBoxManufacturer;
use App\Models\CatalogCategory;
use App\Models\Product;
use App\Models\RoofRackManufacturer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LegacyRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $mapping = config('legacy_urls.'.$request->getPathInfo());
        abort_unless(is_array($mapping), 404);
        $parameters = $mapping['parameters'] ?? [];

        if (isset($mapping['manufacturer'])) {
            $roofRackCatalog = $mapping['route'] === 'catalog.autobagazhniki.index';
            $manufacturerQuery = $roofRackCatalog ? RoofRackManufacturer::query() : AutoBoxManufacturer::query();
            $manufacturer = $manufacturerQuery->active()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($mapping['manufacturer'])])->first();

            if (! $manufacturer) {
                abort_unless($mapping['catalog_if_missing'] ?? false, 404);

                return redirect()->route($mapping['route']);
            }

            if ($mapping['catalog_if_empty'] ?? false) {
                $products = $roofRackCatalog ? $manufacturer->roofRackProducts() : $manufacturer->autoBoxProducts();
                if (! $products->whereHas('product', fn ($query) => $query->active())->exists()) {
                    return redirect()->route($mapping['route']);
                }
            }

            $parameters['manufacturer'] = [$manufacturer->id];
        }

        if (isset($parameters['category'])) {
            CatalogCategory::query()->active()->where('slug', $parameters['category'])
                ->whereHas('parent', fn ($query) => $query->active()->where('slug', 'autobagazhniki'))
                ->firstOrFail();
        }

        if ($mapping['route'] === 'products.show') {
            abort_unless(Product::query()->active()->where('slug', $parameters['product'])->exists(), 404);
        }

        return redirect()->route($mapping['route'], $parameters, 301);
    }
}
