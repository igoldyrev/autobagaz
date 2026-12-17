<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\Request;

class Seo
{
    public const PUBLIC_ROUTES = [
        'home', 'rental', 'installation', 'promotions.index', 'contacts',
        'delivery-payment', 'warranty', 'privacy-policy', 'personal-data-consent',
        'catalog.auto-boxes.index', 'catalog.bike-racks.index', 'catalog.ski-racks.index',
        'catalog.vehicle-fitment.index', 'catalog.autobagazhniki.*', 'products.show',
    ];

    public function vehicleName(string $make, string $model, string $detail = ''): string
    {
        $name = $this->joinVehicleLabels($make, $model);

        $label = $this->joinVehicleLabels($name, $detail);

        return preg_replace([
            '/\bс ((?:19|20)\d{2})\s*[-–]\s*н\.?в\.?/iu',
            '/\b((?:19|20)\d{2})\s*[-–]\s*н\.?в\.?/iu',
            '/\b((?:19|20)\d{2})\s*-\s*((?:19|20)\d{2})\b/u',
        ], ['с $1 года', '$1–н.в.', '$1–$2'], $label);
    }

    private function joinVehicleLabels(string $left, string $right): string
    {
        // Imported labels can repeat the entire name or only its last words.
        $words = fn ($value) => preg_split('~\s+~u', str_replace('/', ' / ', $value), -1, PREG_SPLIT_NO_EMPTY);
        $first = $words($left);
        $second = $words($right);
        // Compare lookalike Cyrillic and Latin letters without changing the displayed spelling.
        $key = fn ($word) => strtr(mb_strtoupper($word), [
            'А' => 'A', 'В' => 'B', 'Е' => 'E', 'К' => 'K', 'М' => 'M', 'Н' => 'H',
            'О' => 'O', 'Р' => 'P', 'С' => 'C', 'Т' => 'T', 'Х' => 'X',
        ]);
        for ($size = min(count($first), count($second)); $size > 0; $size--) {
            if (array_map($key, array_slice($first, -$size)) === array_map($key, array_slice($second, 0, $size))) {
                $second = array_slice($second, $size);
                break;
            }
        }

        return str_replace(' / ', '/', implode(' ', [...$first, ...$second]));
    }

    public function productDescription(Product $product): string
    {
        if (filled($product->meta_description)) {
            return $product->meta_description;
        }

        $facts = [];
        $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 1, ',', ' '), '0'), ',');
        if ($box = $product->autoBox) {
            if ($box->volume_l > 0) {
                $facts[] = 'Объём '.$number($box->volume_l).' л';
            }
            if (filled($box->opening_type)) {
                $facts[] = 'Открывание — '.mb_strtolower($box->opening_type);
            }
            if (filled($box->mounting_type)) {
                $facts[] = 'Крепление — '.$box->mounting_type;
            }
        } elseif ($rack = $product->roofRack) {
            if ($rack->bar_length_cm > 0) {
                $facts[] = 'Длина дуг '.$number($rack->bar_length_cm).' см';
            }
            if (filled($rack->installation_method)) {
                $facts[] = 'Установка — '.mb_strtolower($rack->installation_method);
            }
        } elseif ($bike = $product->bikeRack) {
            if ($bike->bike_capacity > 0) {
                $facts[] = 'Количество велосипедов — '.$bike->bike_capacity;
            }
            if (filled($bike->mounting_type)) {
                $facts[] = 'Крепление — '.mb_strtolower($bike->mounting_type);
            }
        } elseif ($ski = $product->skiRack) {
            if ($ski->ski_pairs_capacity > 0) {
                $facts[] = 'Пар лыж — '.$ski->ski_pairs_capacity;
            }
            if ($ski->snowboard_capacity > 0) {
                $facts[] = 'Сноубордов — '.$ski->snowboard_capacity;
            }
        }

        $load = $product->roofRack?->load_capacity_kg ?? $product->autoBox?->load_capacity_kg ?? $product->bikeRack?->load_capacity_kg;
        if ($load > 0) {
            $facts[] = 'Грузоподъёмность '.$number($load).' кг';
        }

        if (! $facts) {
            return (string) str($product->description)->stripTags()->squish()->limit(155) ?: $product->name;
        }

        $description = rtrim($product->name, '. ').'.';
        foreach ($facts as $fact) {
            if (mb_strlen($description.' '.$fact.'.') <= 160) {
                $description .= ' '.$fact.'.';
            }
        }

        return $description;
    }

    public function url(string $path = '/'): string
    {
        return rtrim(config('seo.canonical_url'), '/').'/'.ltrim($path, '/');
    }

    public function indexingEnabled(Request $request): bool
    {
        return config('seo.indexing_enabled')
            && $request->getHost() === parse_url(config('seo.canonical_url'), PHP_URL_HOST);
    }

    public function robots(Request $request): string
    {
        if (! $this->indexingEnabled($request)) {
            return 'noindex,nofollow';
        }

        if ($request->routeIs('legacy.redirect.*', 'seo.*')) {
            return 'index,follow';
        }

        if (! $request->routeIs(...self::PUBLIC_ROUTES)) {
            return 'noindex,nofollow';
        }

        if ($request->attributes->get('emptyRoofRackBranch')) {
            return 'noindex,follow';
        }

        // Tracking parameters do not create new pages; filters and sorting do.
        foreach (array_keys($request->query()) as $key) {
            if ($key !== 'page' && ! str_starts_with($key, 'utm_') && ! in_array($key, ['gclid', 'yclid', '_openstat'], true)) {
                return 'noindex,follow';
            }
        }

        return 'index,follow';
    }

    public function canonical(Request $request): ?string
    {
        if (! $request->routeIs(...self::PUBLIC_ROUTES)) {
            return null;
        }

        $url = $this->url($request->getPathInfo());
        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT);

        if ($page > 1 && $request->routeIs('catalog.autobagazhniki.*', 'catalog.auto-boxes.index', 'catalog.bike-racks.index', 'catalog.ski-racks.index', 'promotions.index')) {
            $url .= '?page='.$page;
        }

        return $url;
    }
}
