<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SeoUrlAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSeoDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_read_or_refresh_seo_reports(): void
    {
        $this->get(route('admin.seo.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_admin' => true]));
        $this->get(route('admin.seo.index'))->assertForbidden();
        $this->post(route('admin.seo.refresh'))->assertForbidden();
    }

    public function test_manual_refresh_matches_noindex_paths_and_keeps_successful_data_per_source(): void
    {
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.yandex_seo.token' => 'test-only', 'seo.canonical_url' => 'https://autobagaz.ru']);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_admin' => true]));

        [$branch, $otherBranch] = app(SeoUrlAudit::class)->branches(null, null);
        $matchingUrl = str_replace('https://autobagaz.ru', 'http://www.autobagaz.ru', $branch['url']).'/?utm_source=test';
        $webmasterCalls = 0;
        $metrikaUnavailable = false;
        Http::fake(function (Request $request) use ($matchingUrl, &$webmasterCalls, &$metrikaUnavailable) {
            $this->assertSame('OAuth test-only', $request->header('Authorization')[0]);
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            if ($path === '/stat/v1/data' && $metrikaUnavailable) {
                return Http::response(['message' => 'private upstream response'], 503);
            }

            return match (true) {
                $path === '/stat/v1/data' && isset($query['dimensions']) => Http::response([
                    'totals' => [9], 'total_rows' => 1,
                    'data' => [['dimensions' => [['name' => $matchingUrl]], 'metrics' => [9]]],
                ]),
                $path === '/stat/v1/data' => Http::response(['totals' => [4, 3]]),
                str_ends_with($path, '/goals') => Http::response(['goals' => [[
                    'id' => 42, 'type' => 'action', 'conditions' => [['type' => 'exact', 'url' => 'rental_request_sent']],
                ], [
                    'id' => 43, 'type' => 'action', 'conditions' => [['type' => 'contain', 'url' => 'order_created']],
                ]]]),
                $path === '/v4/user' => Http::response(['user_id' => 123]),
                str_ends_with($path, '/summary') => Http::response(['searchable_pages_count' => ++$webmasterCalls]),
                str_ends_with($path, '/sitemaps') => Http::response(['sitemaps' => [[
                    'sitemap_url' => 'https://autobagaz.ru/sitemap.xml', 'urls_count' => 28,
                ]]]),
                str_ends_with($path, '/indexing/history') => Http::response(['indicators' => ['HTTP_5XX' => [['value' => 2]]]]),
                str_contains($path, '/in-search/samples') => Http::response(['count' => 1, 'samples' => [['url' => $matchingUrl]]]),
                str_contains($path, '/http:autobagaz.ru:80/') => Http::response(['error_code' => 'HOST_NOT_VERIFIED'], 404),
                str_ends_with($path, '/links/external/samples') => Http::response([
                    'count' => 1, 'links' => [['destination_url' => $matchingUrl, 'source_url' => 'https://example.net/private']],
                ]),
            };
        });

        $this->get(route('admin.seo.index'))->assertOk()->assertSee('Первый отчёт появится')
            ->assertSee('С совпадениями: 0')->assertSee('В доступных данных совпадений нет.')
            ->assertDontSee($otherBranch['label']);
        Http::assertNothingSent();

        $dates = ['date_from' => '2026-01-01', 'date_to' => '2026-01-10'];
        $this->post(route('admin.seo.refresh'), $dates)->assertRedirect(route('admin.seo.index'))
            ->assertSessionHas('success');
        $this->get(route('admin.seo.index'))->assertOk()
            ->assertSee($branch['label'])->assertSee('С совпадениями: 1')->assertDontSee($otherBranch['label'])
            ->assertSee('href="'.e(route('admin.seo.index', ['matches' => 0])).'#noindex"', false);
        $this->get(route('admin.seo.index', ['matches' => 0]))->assertOk()
            ->assertSee($otherBranch['label'])->assertSee('Показать только совпадения')
            ->assertSee('href="'.e(route('admin.seo.index', ['matches' => 0, 'page' => 2])).'#noindex"', false);
        $this->get(route('admin.seo.index', ['matches' => 0, 'page' => 2]))->assertOk()->assertSee('Страница 2 из');

        $saved = fn () => json_decode(Storage::disk('local')->get('seo/report.json'), true, flags: JSON_THROW_ON_ERROR);
        $first = $saved();
        $this->assertSame(9, $first['metrika']['data']['visits']);
        $this->assertSame(4, $first['metrika']['data']['goals']['Заявка на прокат']);
        $this->assertSame(3, $first['metrika']['data']['goals']['Заказ оформлен']);
        $this->assertSame(1, $first['webmaster']['data']['external_count']);
        $this->assertSame(1, $first['webmaster']['data']['searchable']);
        $this->assertSame('example.net', $first['webmaster']['data']['external_examples'][0]['host']);
        $this->assertStringNotContainsString('example.net/private', Storage::disk('local')->get('seo/report.json'));
        $this->assertStringNotContainsString('utm_source', Storage::disk('local')->get('seo/report.json'));

        $metrikaUnavailable = true;
        $this->post(route('admin.seo.refresh'), $dates)->assertRedirect(route('admin.seo.index'))
            ->assertSessionHas('error');
        $second = $saved();
        $this->assertSame($first['metrika']['data'], $second['metrika']['data']);
        $this->assertSame($first['metrika']['updated_at'], $second['metrika']['updated_at']);
        $this->assertSame(2, $second['webmaster']['data']['searchable']);
        $this->get(route('admin.seo.index'))->assertOk()->assertSee('Показан последний успешный отчёт.')
            ->assertDontSee('private upstream response')->assertDontSee('test-only');
    }
}
