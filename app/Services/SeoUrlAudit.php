<?php

namespace App\Services;

use App\Support\Seo;

class SeoUrlAudit
{
    private const ROUTES = [
        'make' => 'catalog.autobagazhniki.show',
        'model' => 'catalog.autobagazhniki.model.show',
        'generation' => 'catalog.autobagazhniki.generation.show',
        'configuration' => 'catalog.autobagazhniki.configuration.show',
    ];

    public function __construct(private VehicleCatalogQuality $catalog, private Seo $seo) {}

    public function path(string $url): ?string
    {
        $parts = parse_url($url);
        $siteHost = preg_replace('/^www\./i', '', (string) parse_url($this->seo->url(), PHP_URL_HOST));

        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || strcasecmp(preg_replace('/^www\./i', '', $parts['host'] ?? ''), $siteHost) !== 0
            || isset($parts['user'])) {
            return null;
        }

        $path = rtrim(rawurldecode($parts['path'] ?? '/'), '/') ?: '/';

        return preg_match('/[\x00-\x1f\x7f]/', $path) ? null : $path;
    }

    public function branches(?array $metrika, ?array $webmaster): array
    {
        $indexed = array_fill_keys($webmaster['indexed'] ?? [], true);
        $result = [];
        foreach ($this->catalog->levels() as $level => $rows) {
            foreach ($rows->where('status', 'hidden') as $row) {
                $url = $this->seo->url(route(self::ROUTES[$level], array_values($row->slugs), false));
                $path = $this->path($url);
                $result[] = [
                    'url' => $url,
                    'label' => $row->path,
                    'level' => VehicleCatalogQuality::LEVELS[$level],
                    'reason' => VehicleCatalogQuality::REASONS[$row->reason],
                    'visits' => $metrika === null ? null : ($metrika['landings'][$path] ?? 0),
                    'links' => $webmaster === null ? null : ($webmaster['external'][$path] ?? 0),
                    'in_search' => isset($indexed[$path]),
                ];
            }
        }

        return $result;
    }
}
