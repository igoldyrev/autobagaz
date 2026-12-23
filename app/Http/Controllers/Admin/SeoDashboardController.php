<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SeoUrlAudit;
use App\Services\SitemapUrls;
use App\Services\YandexSeoReports;
use App\Support\Seo;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SeoDashboardController extends Controller
{
    private const SOURCE_NAMES = ['metrika' => 'Яндекс Метрика', 'webmaster' => 'Яндекс Вебмастер'];

    public function index(Request $request, SeoUrlAudit $audit, SitemapUrls $sitemap, YandexSeoReports $reports): View
    {
        $report = $this->loadReport();
        $metrika = $report['metrika']['data'] ?? null;
        $webmaster = $report['webmaster']['data'] ?? null;
        $branches = collect($audit->branches($metrika, $webmaster));
        $matches = $branches->filter(fn ($row) => $row['visits'] || $row['links'] || $row['in_search']);
        $onlyMatches = $request->boolean('matches', true);
        $rows = ($onlyMatches ? $matches : $branches)
            ->sortByDesc(fn ($row) => (bool) ($row['visits'] || $row['links'] || $row['in_search']));
        $page = max(1, $request->integer('page', 1));
        $indexable = $sitemap->all();
        $indexedInSitemap = $webmaster === null ? null : count(array_intersect(
            array_map($audit->path(...), $indexable),
            $webmaster['indexed'],
        ));
        $today = now(config('app.display_timezone'))->startOfDay();

        return view('admin.seo.index', [
            'report' => $report,
            'tokenConfigured' => $reports->configured(),
            'sourceNames' => self::SOURCE_NAMES,
            'metrika' => $metrika,
            'webmaster' => $webmaster,
            'dateFrom' => $metrika['date_from'] ?? $today->copy()->subDays(30)->toDateString(),
            'dateTo' => $metrika['date_to'] ?? $today->copy()->subDay()->toDateString(),
            'today' => $today->toDateString(),
            'noindexCount' => $branches->count(),
            'matchCount' => $matches->count(),
            'onlyMatches' => $onlyMatches,
            'sitemapCount' => count($indexable),
            'indexedInSitemap' => $indexedInSitemap,
            'branches' => (new LengthAwarePaginator(
                $rows->forPage($page, 50)->values(), $rows->count(), 50, $page, ['path' => $request->url()],
            ))->withQueryString()->fragment('noindex'),
        ]);
    }

    public function refresh(Request $request, YandexSeoReports $reports, SeoUrlAudit $audit, Seo $seo): RedirectResponse
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $dates = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d', 'before_or_equal:date_to'],
            'date_to' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
        ]);
        if (strtotime($dates['date_to']) - strtotime($dates['date_from']) > 366 * 86400) {
            return back()->withInput()->withErrors(['date_from' => 'Выберите период не длиннее года.']);
        }

        $lock = Cache::lock('admin.seo.refresh', 60);
        if (! $lock->get()) {
            return back()->with('error', 'Обновление уже выполняется.');
        }

        try {
            $report = $this->loadReport();
            $failed = [];
            foreach ([
                'metrika' => fn () => $reports->metrika($dates['date_from'], $dates['date_to'], $audit),
                'webmaster' => fn () => $reports->webmaster($seo, $audit),
            ] as $source => $fetch) {
                try {
                    $report[$source] = ['data' => $fetch(), 'updated_at' => now()->toIso8601String()];
                } catch (DomainException $error) {
                    $report[$source]['error'] = $error->getMessage();
                    $failed[] = self::SOURCE_NAMES[$source];
                }
            }

            $path = $this->reportPath();
            File::ensureDirectoryExists(dirname($path), 0700);
            File::replace($path, json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0600);
        } finally {
            $lock->release();
        }

        if ($failed) {
            return redirect()->route('admin.seo.index')->withInput()
                ->with('error', 'Не удалось обновить: '.implode(', ', $failed).'.');
        }

        return redirect()->route('admin.seo.index')->with('success', 'Данные SEO обновлены.');
    }

    private function reportPath(): string
    {
        return Storage::disk('local')->path('seo/report.json');
    }

    private function loadReport(): array
    {
        $path = $this->reportPath();

        return File::exists($path) ? json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
