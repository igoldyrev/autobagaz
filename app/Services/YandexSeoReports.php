<?php

namespace App\Services;

use App\Support\Seo;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class YandexSeoReports
{
    private const METRIKA = 'https://api-metrika.yandex.net';

    private const WEBMASTER = 'https://api.webmaster.yandex.net/v4/user';

    private const GOALS = [
        'order_created' => 'Заказ оформлен',
        'rental_request_sent' => 'Заявка на прокат',
        'vehicle_selection_sent' => 'Заявка на подбор',
        'installation_request_sent' => 'Заявка на установку',
        'callback_sent' => 'Заявка на звонок',
    ];

    public function metrika(string $from, string $to, SeoUrlAudit $audit): array
    {
        $counter = (int) config('services.yandex_metrika.counter_id');
        $get = $this->reader(self::METRIKA);
        $query = [
            'ids' => $counter,
            'date1' => $from,
            'date2' => $to,
            'filters' => "ym:s:lastTrafficSource=='organic'",
            'accuracy' => 'full',
        ];

        $report = $get('/stat/v1/data', $query + [
            'dimensions' => 'ym:s:startURL',
            'metrics' => 'ym:s:visits',
            'sort' => '-ym:s:visits',
            'limit' => 10000,
        ]);

        if (! is_numeric($report['totals'][0] ?? null)) {
            throw new DomainException('API вернул неполный отчёт по визитам.');
        }

        $landings = [];
        foreach ($this->rows($report, 'data') as $row) {
            $path = $audit->path($row['dimensions'][0]['name'] ?? '');
            if ($path !== null) {
                $landings[$path] = ($landings[$path] ?? 0) + (int) ($row['metrics'][0] ?? 0);
            }
        }
        arsort($landings);

        $definitions = $this->rows($get("/management/v1/counter/{$counter}/goals"), 'goals');
        $goals = $this->goalCounts($get, $query, $definitions);

        return [
            'date_from' => $from,
            'date_to' => $to,
            'visits' => (int) $report['totals'][0],
            'landings' => $landings,
            'sampled' => ($report['sampled'] ?? false) || $goals['sampled'],
            'truncated' => ($report['total_rows'] ?? 0) > count($report['data']),
            'goals' => $goals['counts'],
        ];
    }

    private function goalCounts(callable $get, array $query, array $definitions): array
    {
        $ids = [];
        foreach ($definitions as $goal) {
            foreach ($goal['conditions'] ?? [] as $condition) {
                $event = $condition['url'] ?? '';
                if (isset(self::GOALS[$event]) && ($goal['type'] ?? '') === 'action'
                    && in_array($condition['type'] ?? '', ['action', 'exact', 'contain'], true) && (int) ($goal['id'] ?? 0) > 0) {
                    $ids[$event] ??= (int) $goal['id'];
                }
            }
        }

        $stats = $ids ? $get('/stat/v1/data', $query + [
            'metrics' => implode(',', array_map(fn ($id) => "ym:s:goal{$id}reaches", $ids)),
        ]) : [];
        $counts = array_fill_keys(array_keys(self::GOALS), null);
        foreach (array_keys($ids) as $index => $event) {
            if (! is_numeric($stats['totals'][$index] ?? null)) {
                throw new DomainException('API вернул неполный отчёт по целям.');
            }
            $counts[$event] = (int) $stats['totals'][$index];
        }

        return ['sampled' => $stats['sampled'] ?? false, 'counts' => array_combine(self::GOALS, $counts)];
    }

    public function webmaster(Seo $seo, SeoUrlAudit $audit): array
    {
        $get = $this->reader(self::WEBMASTER);
        $user = (int) ($get('')['user_id'] ?? 0);
        if (! $user) {
            throw new DomainException('API не вернул идентификатор пользователя.');
        }

        $site = rtrim($seo->url(), '/');
        $scheme = parse_url($site, PHP_URL_SCHEME);
        $host = parse_url($site, PHP_URL_HOST);
        $port = parse_url($site, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80);
        $prefix = "/{$user}/hosts/";
        $base = "{$prefix}{$scheme}:{$host}:{$port}";
        $summary = $get($base.'/summary');
        if (! is_numeric($summary['searchable_pages_count'] ?? null)) {
            throw new DomainException('API вернул неполную сводку индексирования.');
        }

        $sitemap = collect($this->rows($get($base.'/sitemaps'), 'sitemaps'))
            ->firstWhere('sitemap_url', $site.'/sitemap.xml');
        $today = now(config('app.display_timezone'))->startOfDay();
        $history = $this->rows($get($base.'/indexing/history', [
            'date_from' => $today->copy()->subDays(7)->toDateString(),
            'date_to' => $today->copy()->subDay()->toDateString(),
        ]), 'indicators');

        $indexed = $this->samples($get, $base.'/search-urls/in-search/samples', 'samples');
        $external = $this->samples($get, $base.'/links/external/samples', 'links');
        $insecure = $scheme === 'https' ? $this->samples($get, "{$prefix}http:{$host}:80/links/external/samples", 'links', optionalHost: true) : null;

        $destinations = [];
        $examples = [];
        foreach ([...$external['rows'], ...($insecure['rows'] ?? [])] as $link) {
            $path = $audit->path($link['destination_url'] ?? '');
            if ($path !== null) {
                $destinations[$path] = ($destinations[$path] ?? 0) + 1;
                $source = parse_url($link['source_url'] ?? '', PHP_URL_HOST);
                if (is_string($source) && count($examples) < 20) {
                    $examples[$source.' '.$path] = ['host' => $source, 'path' => $path];
                }
            }
        }
        arsort($destinations);

        return [
            'sitemap' => $sitemap ? array_intersect_key($sitemap, array_flip(['last_access_date', 'urls_count', 'children_count', 'errors_count'])) : null,
            'searchable' => (int) $summary['searchable_pages_count'],
            'excluded' => $summary['excluded_pages_count'] ?? null,
            'crawl_errors' => [
                '4xx' => collect($history['HTTP_4XX'] ?? [])->sum('value'),
                '5xx' => collect($history['HTTP_5XX'] ?? [])->sum('value'),
                'other' => collect($history['OTHER'] ?? [])->sum('value'),
            ],
            'indexed' => array_values(array_unique(array_filter(array_map(fn ($row) => $audit->path($row['url'] ?? ''), $indexed['rows'])))),
            'indexed_count' => count($indexed['rows']),
            'indexed_total' => $indexed['total'],
            'external' => $destinations,
            'external_examples' => array_values($examples),
            'external_count' => count($external['rows']) + count($insecure['rows'] ?? []),
            'external_total' => $external['total'] + ($insecure['total'] ?? 0),
            'http_available' => $insecure !== null,
        ];
    }

    private function samples(callable $get, string $path, string $key, bool $optionalHost = false): ?array
    {
        $items = [];
        $offset = 0;
        do {
            $page = $get($path, ['limit' => 100, 'offset' => $offset], $optionalHost && $offset === 0);
            if ($page === null) {
                return null;
            }

            $rows = $this->rows($page, $key);
            if (! is_numeric($page['count'] ?? null)) {
                throw new DomainException('API не вернул размер выборки.');
            }

            $total = (int) $page['count'];
            array_push($items, ...$rows);
            $offset += count($rows);
        } while ($rows && $offset < min($total, 2000));

        return ['rows' => $items, 'total' => $total];
    }

    private function rows(array $data, string $key): array
    {
        if (! is_array($data[$key] ?? null)) {
            throw new DomainException('API вернул неполный отчёт.');
        }

        return $data[$key];
    }

    public function configured(): bool
    {
        return $this->token() !== '';
    }

    private function token(): string
    {
        $token = trim((string) config('services.yandex_seo.token'));
        $path = config('services.yandex_seo.token_file');
        if ($token === '' && is_string($path) && is_file($path) && is_readable($path)) {
            return trim((string) @file_get_contents($path));
        }

        return $token;
    }

    private function reader(string $origin): callable
    {
        $token = $this->token();
        if ($token === '') {
            throw new DomainException('На сервере не настроен токен Яндекс API.');
        }

        // Bound each provider independently so a temporary outage leaves time for the other.
        $deadline = hrtime(true) + 12_000_000_000;
        $client = Http::acceptJson()->withToken($token, 'OAuth')->withoutRedirecting()->connectTimeout(3);

        return static function (string $path, array $query = [], bool $optionalHost = false) use ($client, $origin, $deadline): ?array {
            $remaining = ($deadline - hrtime(true)) / 1_000_000_000;
            if ($remaining < 0.1) {
                throw new DomainException('Истекло время ожидания Яндекс API.');
            }

            try {
                $response = $client->timeout(min(5, $remaining))->get($origin.$path, $query);
            } catch (ConnectionException) {
                throw new DomainException('Не удалось подключиться к Яндекс API.');
            }

            if ($optionalHost && $response->status() === 404
                && in_array($response->json('error_code'), ['HOST_NOT_VERIFIED', 'HOST_NOT_INDEXED', 'HOST_NOT_FOUND'], true)) {
                return null;
            }

            if (! $response->successful()) {
                throw new DomainException('Яндекс API ответил HTTP '.$response->status().'.');
            }

            $data = $response->json();
            if (! is_array($data)) {
                throw new DomainException('Яндекс API вернул ответ в неизвестном формате.');
            }

            return $data;
        };
    }
}
