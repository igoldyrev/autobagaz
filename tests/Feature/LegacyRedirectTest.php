<?php

namespace Tests\Feature;

use App\Models\AutoBoxManufacturer;
use App\Models\CatalogCategory;
use App\Models\Product;
use App\Models\RoofRackManufacturer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_old_urls_redirect_once_to_the_correct_public_page(): void
    {
        config(['seo.canonical_url' => 'https://autobagaz.ru', 'seo.indexing_enabled' => true]);
        foreach (config('legacy_urls') as $path => $mapping) {
            if ($mapping['catalog_if_empty'] ?? false) {
                continue;
            }

            $parameters = $mapping['parameters'] ?? [];
            if (isset($mapping['manufacturer'])) {
                $manufacturer = AutoBoxManufacturer::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($mapping['manufacturer'])])->first()
                    ?? AutoBoxManufacturer::query()->create(['name' => $mapping['manufacturer'], 'is_active' => true]);
                $parameters['manufacturer'] = [$manufacturer->id];
            }
            $response = $this->get('https://autobagaz.ru'.$path.'?redirect=https://untrusted.example&manufacturer[0]=0');
            $response->assertStatus(301)->assertHeaderMissing('X-Robots-Tag');
            $target = route($mapping['route'], $parameters);
            $response->assertRedirect($target);
            $this->get($target)->assertOk();
            $this->assertStringNotContainsString('untrusted.example', $target);
        }
    }

    public function test_redirect_on_the_test_domain_stays_on_the_test_domain_and_is_not_indexed(): void
    {
        $this->get('https://new.autobagaz.ru/velokreplenya')
            ->assertRedirect('https://new.autobagaz.ru/velokrepleniya')
            ->assertStatus(301)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_historical_urls_follow_the_current_policy_on_the_test_domain(): void
    {
        $inventory = json_decode(file_get_contents(base_path('docs/releases/2026-10-26-url-mapping.json')), true, flags: JSON_THROW_ON_ERROR);
        $paths = array_column(array_filter($inventory['urls'], fn ($entry) => in_array($entry['decision'], ['no_equivalent_404', 'news_decision_deferred'], true)), 'path');
        $this->assertCount(148, $paths);

        foreach ($paths as $path) {
            $response = $this->get('https://new.autobagaz.ru'.$path.'?redirect=https://untrusted.example')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            match (true) {
                $path === '/expidition', str_starts_with($path, '/expidition/') => $response->assertNotFound()->assertHeaderMissing('Location'),
                str_starts_with($path, '/prokat/') => $response->assertRedirect('https://new.autobagaz.ru/prokat')->assertStatus(301),
                $path === '/podbor' => $response->assertRedirect('https://new.autobagaz.ru/autobox')->assertStatus(301),
                $path === '/inno/inno-basic' => $response->assertRedirect('https://new.autobagaz.ru/autobagazhniki')->assertStatus(302),
                $path === '/inno/inno-boxes' => $response->assertRedirect('https://new.autobagaz.ru/autobox')->assertStatus(302),
                default => $response->assertRedirect('https://new.autobagaz.ru')->assertStatus(301),
            };
        }

        $this->get('https://new.autobagaz.ru')->assertOk();
    }

    public function test_inno_redirects_use_the_manufacturer_filter_when_products_are_published(): void
    {
        $rackManufacturer = RoofRackManufacturer::query()->create(['name' => 'Inno', 'is_active' => true]);
        $boxManufacturer = AutoBoxManufacturer::query()->firstOrCreate(['name' => 'Inno'], ['is_active' => true]);
        $box = Product::query()->create(['name' => 'Бокс Inno', 'slug' => 'inno-box', 'price' => 10000, 'stock' => 0, 'is_active' => false]);
        $box->autoBox()->create(['manufacturer_id' => $boxManufacturer->id]);
        $rack = Product::query()->create(['name' => 'Багажник Inno', 'slug' => 'inno-rack', 'price' => 5000, 'stock' => 0, 'is_active' => false]);
        $rack->roofRack()->create(['manufacturer_id' => $rackManufacturer->id]);

        $this->get('/inno/inno-basic')->assertRedirectToRoute('catalog.autobagazhniki.index', [], 302);
        $this->get('/inno/inno-boxes')->assertRedirectToRoute('catalog.auto-boxes.index', [], 302);

        $rack->update(['is_active' => true]);
        $box->update(['is_active' => true]);

        $rackFilter = ['manufacturer' => [$rackManufacturer->id]];
        $boxFilter = ['manufacturer' => [$boxManufacturer->id]];
        $this->get('/inno/inno-basic')->assertRedirectToRoute('catalog.autobagazhniki.index', $rackFilter, 301);
        $this->get('/inno/inno-boxes')->assertRedirectToRoute('catalog.auto-boxes.index', $boxFilter, 301);
        $this->get(route('catalog.autobagazhniki.index', $rackFilter))->assertOk()->assertSee($rack->name);
        $this->get(route('catalog.auto-boxes.index', $boxFilter))->assertOk()->assertSee($box->name);
    }

    public function test_other_old_rental_urls_redirect_and_rental_documents_still_work(): void
    {
        $this->get('/prokat/inmaxspace460')->assertRedirect('/prokat')->assertStatus(301);
        $this->get('/prokat/documents/contract')->assertOk();
        $this->get('/prokat/documents/unknown')->assertNotFound();
        $this->get('/expidition/unknown')->assertNotFound()->assertHeaderMissing('Location');
    }

    public function test_old_auto_box_brand_urls_redirect_to_filters_only_while_products_are_published(): void
    {
        foreach (['terradrive' => 'Terra Drive', 'atlant' => 'Atlant', 'inmax' => 'Inmax', 'yuago' => 'Yuago', 'turino' => 'Turino'] as $slug => $name) {
            $manufacturer = AutoBoxManufacturer::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
            $path = '/autobox/'.$slug;
            $filter = ['manufacturer' => [$manufacturer->id]];

            $this->get($path)->assertRedirectToRoute('catalog.auto-boxes.index', [], 302);

            $product = Product::query()->create([
                'name' => 'Автобокс '.$name,
                'slug' => 'legacy-box-'.$slug,
                'price' => 10000,
                'stock' => 0,
                'is_active' => true,
            ]);
            $product->autoBox()->create(['manufacturer_id' => $manufacturer->id]);

            $this->get($path)->assertRedirectToRoute('catalog.auto-boxes.index', $filter, 301);
            $this->get(route('catalog.auto-boxes.index', $filter))->assertOk()->assertSee($product->name);

            $product->update(['is_active' => false]);
            $this->get($path)->assertRedirectToRoute('catalog.auto-boxes.index', [], 302);
        }
    }

    public function test_manufacturer_filter_is_resolved_from_data_and_inactive_manufacturers_return_404(): void
    {
        $manufacturer = AutoBoxManufacturer::query()->create(['name' => 'SEO migration manufacturer', 'is_active' => true]);
        config(['legacy_urls./autobox/vetlan.manufacturer' => $manufacturer->name]);
        $this->get('/autobox/vetlan')->assertRedirectToRoute('catalog.auto-boxes.index', ['manufacturer' => [$manufacturer->id]], 301);
        $manufacturer->update(['is_active' => false]);
        $this->get('/autobox/vetlan')->assertNotFound();
    }

    public function test_inactive_category_and_unknown_old_pages_do_not_redirect_to_an_unrelated_page(): void
    {
        CatalogCategory::query()->where('slug', 'na-reylingi')->update(['is_active' => false]);
        $this->get('/autobagazhnik/reelings')->assertNotFound();
        foreach (['/unknown-old-page', '/news/unknown-article', '/autobox/unknown-manufacturer', '/velokreplenya/unknown-mount', '/buy/unknown-product'] as $path) {
            $this->get($path)->assertNotFound()->assertHeaderMissing('Location');
        }
    }
}
