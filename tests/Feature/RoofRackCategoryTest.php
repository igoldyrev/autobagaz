<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\Fitment;
use App\Models\Product;
use App\Models\RoofRackManufacturer;
use App\Models\User;
use App\Models\VehicleBodyStyle;
use App\Models\VehicleConfiguration;
use App\Models\VehicleGeneration;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Models\VehicleRoofType;
use App\Services\SitemapUrls;
use App\Services\VehicleCatalogQuality;
use Database\Seeders\RoofRackCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoofRackCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_catalog_has_a_root_category_and_top_level_categories(): void
    {
        $rootCategory = CatalogCategory::query()
            ->whereNull('parent_id')
            ->where('slug', 'autobagazhniki')
            ->firstOrFail();

        $this->assertSame(3, $rootCategory->children()->count());
        $this->assertSame(87, $rootCategory->vehicleMakes()->count());
        $this->assertSame(3, $rootCategory->children()->where('kind', 'special')->count());
        $this->assertSame(879, VehicleModel::query()->count());

        foreach ($rootCategory->vehicleMakes as $make) {
            $this->assertGreaterThan(0, $make->models()->count());
        }
    }

    public function test_catalog_page_lists_special_categories_and_only_populated_makes(): void
    {
        $this->addRackForModels('audi', 'a4');
        $this->addRackForModels('lada-vaz', 'vesta');
        $response = $this->get(route('catalog.autobagazhniki.index'));

        $response
            ->assertOk()
            ->assertSee('Багажники на крышу автомобиля')
            ->assertSee('Audi')
            ->assertSee('Lada (ВАЗ)')
            ->assertSee('Багажники на рейлинги')
            ->assertDontSee('Марка автомобиля')
            ->assertSee('data-brand-search', escape: false)
            ->assertDontSee('>Категория<', escape: false);

        $this->assertSame(5, substr_count($response->getContent(), 'data-category-card'));
    }

    public function test_empty_branches_stay_accessible_and_return_when_a_rack_is_linked(): void
    {
        $make = VehicleMake::query()->where('slug', 'toyota')->firstOrFail();
        $model = $make->models()->where('slug', 'camry')->firstOrFail();
        $configuration = $this->configurationFor($model);
        $empty = $this->configurationFor($model);
        $index = route('catalog.autobagazhniki.index');
        $makeUrl = route('catalog.autobagazhniki.show', 'toyota');
        $modelUrl = route('catalog.autobagazhniki.model.show', ['toyota', 'camry']);
        $generationUrl = route('catalog.autobagazhniki.generation.show', ['toyota', 'camry', 'test-generation']);

        $this->get($index)->assertOk()->assertDontSee($makeUrl);
        $this->get($makeUrl)->assertOk()->assertDontSee($modelUrl);
        $this->get($modelUrl)->assertOk()->assertDontSee($generationUrl);
        $this->get($generationUrl)->assertOk()->assertDontSee('data-configuration-card');
        $this->get($generationUrl.'/'.$empty->slug)->assertOk();
        $this->getJson('/podbor-avto/configurations?model_id='.$model->id)->assertJsonFragment(['id' => $empty->id]);

        $rack = $this->addRack($configuration);
        $this->get($index)->assertSee($makeUrl);
        $this->get($makeUrl.'?bar_type[]=other')->assertSee($modelUrl)->assertDontSee('Corolla');
        $generations = $this->get($modelUrl)->assertSee($generationUrl)->viewData('generations');
        $this->assertSame(1, $generations->sole()->configurations_count);
        $this->get($generationUrl)->assertSee($generationUrl.'/'.$configuration->slug)->assertDontSee($generationUrl.'/'.$empty->slug);

        $fitment = $rack->fitments()->sole();
        $fitment->products()->updateExistingPivot($rack->id, ['status' => 'inactive']);
        $this->get($index)->assertOk()->assertDontSee($makeUrl);
        $fitment->products()->updateExistingPivot($rack->id, ['status' => 'active']);
        $this->get($index)->assertOk()->assertSee($makeUrl);
    }

    public function test_disabled_links_and_inactive_descendants_cannot_keep_a_branch_visible(): void
    {
        $model = VehicleMake::query()->where('slug', 'audi')->firstOrFail()->models()->firstOrFail();
        $configuration = $this->configurationFor($model);
        $rack = $this->addRack($configuration);
        $url = route('catalog.autobagazhniki.show', 'audi');

        foreach ([$rack, $rack->fitments()->sole(), $configuration, $configuration->generation, $model] as $record) {
            $record->update(['is_active' => false]);
            $this->get($url)->assertOk()->assertDontSee('data-model-card')->assertDontSee($rack->name);
            $record->update(['is_active' => true]);
        }

        $this->get($url)->assertOk()->assertSee('data-model-card')->assertSee($rack->name);
    }

    public function test_sitemap_and_robots_follow_the_last_rack_on_each_vehicle_level(): void
    {
        config(['seo.indexing_enabled' => true, 'seo.canonical_url' => 'https://autobagaz.ru']);
        $make = VehicleMake::query()->where('slug', 'toyota')->firstOrFail();
        $model = $make->models()->where('slug', 'camry')->firstOrFail();
        $configuration = $this->configurationFor($model);
        $other = $this->configurationFor($model);
        $makeUrl = 'https://autobagaz.ru/autobagazhniki/toyota';
        $modelUrl = $makeUrl.'/camry';
        $generationUrl = $modelUrl.'/test-generation';
        $branch = [$makeUrl, $modelUrl, $generationUrl, $generationUrl.'/'.$configuration->slug];
        $sitemap = app(SitemapUrls::class);

        $rack = $this->addRack($configuration);
        $rack->update(['is_active' => false]);
        $urls = $sitemap->all();
        foreach ($branch as $url) {
            $this->assertNotContains($url, $urls);
            $this->get($url)->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, follow')
                ->assertSee('<meta name="robots" content="noindex,follow">', false)
                ->assertSee('rel="canonical" href="'.$url.'"', false);
        }

        $rack->update(['is_active' => true]);
        $urls = $sitemap->all();
        $this->assertNotContains($generationUrl.'/'.$other->slug, $urls);
        $this->get($generationUrl.'/'.$other->slug)->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->withCookie('vehicle_configuration_id', (string) $other->id);
        foreach ($branch as $url) {
            $this->assertContains($url, $urls);
            $this->get($url.'?utm_source=test')->assertOk()
                ->assertHeaderMissing('X-Robots-Tag')
                ->assertSee('<meta name="robots" content="index,follow">', false)
                ->assertSee('rel="canonical" href="'.$url.'"', false);
        }

        $this->get($modelUrl.'?sort=price')->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('https://autobagaz.ru/autobagazhniki/bagazhniki-aps')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get('https://new.autobagaz.ru/autobagazhniki/acura')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_catalog_quality_lists_primary_causes_separately_and_preserves_filters(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $make = VehicleMake::create(['name' => 'Quality Make', 'slug' => 'quality-make', 'is_active' => true]);
        $make->catalogCategories()->attach(CatalogCategory::where('slug', 'autobagazhniki')->firstOrFail());
        $report = route('admin.compatibility.quality', ['catalog' => 1, 'make' => $make->id]);
        $this->get($report)->assertOk()->assertSeeText('Нет активных моделей')
            ->assertSee(route('admin.vehicles.vehicle-models.create', $make));
        foreach (range(1, 31) as $i) {
            $model = $make->models()->create(['name' => 'Model '.$i, 'slug' => 'model-'.$i, 'is_active' => true]);
        }
        $pages = $this->get($report.'&reason=no_generations')->assertOk()->viewData('pages');
        $this->assertSame(31, $pages->total());
        $this->get($pages->nextPageUrl())->assertOk()->assertViewHas('pages', fn ($items) => $items->count() === 1);
        $generation = $model->generations()->create(['name' => 'Test', 'slug' => 'test', 'is_active' => true]);
        $this->get($report.'&reason=no_configurations')->assertOk()
            ->assertSee(route('admin.vehicles.vehicle-configurations.create', [$make, $model, $generation]));
        $this->get($report.'&reason=empty')->assertOk()->assertViewHas('pages', fn ($items) => $items->total() === 2);
        $model->update(['is_active' => false]);
        $this->get($report.'&reason=parent')->assertOk()->assertSee(route('admin.vehicles.vehicle-models.edit', [$make, $model]));
    }

    public function test_catalog_quality_tracks_a_repaired_branch_in_navigation_and_sitemap(): void
    {
        config(['seo.canonical_url' => 'https://autobagaz.ru', 'seo.indexing_enabled' => true]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $make = VehicleMake::where('slug', 'toyota')->firstOrFail();
        $model = $make->models()->where('slug', 'camry')->firstOrFail();
        $configuration = $this->configurationFor($model);
        $configuration->update(['verification_status' => 'needs_review']);
        $generation = $configuration->generation;
        $filter = ['catalog' => 1, 'make' => $make->id, 'model' => $model->id, 'level' => 'configuration', 'reason' => 'no_fitments'];
        $report = route('admin.compatibility.quality', $filter);
        $this->get(route('admin.compatibility.quality'))->assertOk()->assertSeeText('Наполнение каталога')
            ->assertSee(route('admin.compatibility.quality', ['catalog' => 1, 'reason' => 'no_fitments']));
        $this->get($report)->assertOk()->assertSee(route('admin.fitments.index', ['vehicle_configuration_id' => $configuration->id]))
            ->assertSee('data-make="'.$make->id.'" value="'.$model->id.'"', false)
            ->assertSee('catalog-status--hidden')
            ->assertViewHas('pages', fn ($pages) => $pages->contains('id', $configuration->id));

        $url = 'https://autobagaz.ru/autobagazhniki/toyota/camry/test-generation/'.$configuration->slug;
        $this->assertNotContains($url, app(SitemapUrls::class)->all());
        $this->get(route('catalog.autobagazhniki.index'))->assertDontSee(route('catalog.autobagazhniki.show', 'toyota'));
        $rack = $this->addRack($configuration);
        $this->assertSame(0, $rack->stock);
        $this->get($report)->assertOk()->assertViewHas('pages', fn ($pages) => ! $pages->contains('id', $configuration->id));
        $this->assertContains($url, app(SitemapUrls::class)->all());
        $this->get(route('catalog.autobagazhniki.index'))->assertSee(route('catalog.autobagazhniki.show', 'toyota'));

        $this->configurationFor($model);
        $this->get(route('admin.vehicles.vehicle-generations.index', [$make, $model, 'reason' => 'partial']))
            ->assertOk()->assertSeeText('1 из 2')->assertSee(route('admin.vehicles.vehicle-configurations.index', [$make, $model, $generation, 'status' => 'hidden']));
        $linked = route('admin.fitments.index', ['vehicle_configuration_id' => $configuration->id, 'quality' => 'linked']);
        $this->get(route('admin.vehicles.vehicle-configurations.index', [$make, $model, $generation, 'status' => 'visible']))
            ->assertOk()->assertSee($linked)->assertSee('catalog-status--visible')
            ->assertSeeText('Требует проверки')->assertDontSeeText('needs_review')
            ->assertViewHas('vehicleConfigurations', fn ($items) => $items->total() === 1);
        $this->get($linked)->assertOk()->assertSee(route('admin.fitments.edit', $rack->fitments()->sole()))
            ->assertViewHas('fitments', fn ($items) => $items->total() === 1);
    }

    public function test_catalog_quality_distinguishes_excluded_branches_and_counts_only_distinct_active_racks(): void
    {
        $make = VehicleMake::where('slug', 'toyota')->firstOrFail();
        $model = $make->models()->where('slug', 'camry')->firstOrFail();
        $configuration = $this->configurationFor($model);
        $quality = app(VehicleCatalogQuality::class);
        $row = fn () => $quality->levels()['configuration'][$configuration->id];
        $universal = Product::create(['name' => 'Автобокс', 'slug' => 'box-test', 'price' => 100, 'stock' => 1, 'is_active' => true]);
        $this->attachFitment($universal, [$configuration]);
        $group = $universal->fitments()->sole();
        $this->assertSame('no_racks', $row()->reason);
        $group->update(['is_active' => false]);
        $this->assertSame('inactive_fitments', $row()->reason);
        $rack = $this->addRack($configuration);
        $link = $rack->fitments()->sole();
        $link->products()->updateExistingPivot($rack->id, ['status' => 'inactive']);
        $this->assertSame('no_racks', $row()->reason);
        $link->products()->updateExistingPivot($rack->id, ['status' => 'active']);
        $group->update(['is_active' => true]);
        $group->products()->attach($rack, ['status' => 'active']);
        $this->assertSame(1, $row()->count);
        $rack->update(['is_active' => false]);
        $this->assertSame('no_racks', $row()->reason);
        $rack->update(['is_active' => true]);
        $model->update(['is_active' => false]);
        $this->assertSame('disabled', $quality->levels()['model'][$model->id]->reason);
        $this->assertSame('parent', $row()->reason);
        $this->assertSame('excluded', $row()->status);
        $model->update(['is_active' => true]);
        $make->catalogCategories()->detach();
        $this->assertSame('outside', $row()->reason);
    }

    public function test_brand_logos_use_small_variants_and_keep_noscript_fallback(): void
    {
        $this->addRackForModels('audi', 'a4');
        $audi = VehicleMake::query()->where('slug', 'audi')->firstOrFail();
        $response = $this->get(route('catalog.autobagazhniki.index'))->assertOk();
        $thumbnail = 'images/catalog/autobagazhniki/brands/thumbnails/'.pathinfo($audi->image_path, PATHINFO_FILENAME).'.webp';
        $response->assertSee('data-brand-src="'.asset($thumbnail).'"', escape: false)
            ->assertSee('<noscript>', escape: false);
        $this->assertMatchesRegularExpression('/<noscript>\s*<img\b[^>]*\bsrc="'.preg_quote(asset($thumbnail), '/').'"/', $response->getContent());

        $audi->update(['image_path' => 'images/custom-audi.png']);
        $this->get(route('catalog.autobagazhniki.index'))->assertOk()
            ->assertSee('data-brand-src="'.asset('images/custom-audi.png').'"', escape: false);
    }

    public function test_vehicle_makes_are_alphabetical_regardless_of_pivot_sort_order(): void
    {
        $this->addRackForModels('audi', 'a4');
        $this->addRackForModels('zeekr');
        $root = CatalogCategory::query()->where('slug', 'autobagazhniki')->firstOrFail();
        $audi = VehicleMake::query()->where('slug', 'audi')->firstOrFail();
        $zeekr = VehicleMake::query()->where('slug', 'zeekr')->firstOrFail();
        $root->vehicleMakes()->updateExistingPivot($audi->id, ['sort_order' => 999]);
        $root->vehicleMakes()->updateExistingPivot($zeekr->id, ['sort_order' => 0]);

        $response = $this->get(route('catalog.autobagazhniki.index'))->assertOk();
        $makes = $response->viewData('categories')->filter(fn ($category) => $category instanceof VehicleMake);
        $this->assertSame([$audi->name, $zeekr->name], $makes->pluck('name')->values()->all());
        $response->assertSeeInOrder(['data-brand-name="audi"', 'data-brand-name="zeekr"'], escape: false);
    }

    public function test_catalog_without_a_vehicle_lists_paginated_roof_racks_and_preserves_filters(): void
    {
        Product::query()->update(['is_active' => false]);
        for ($number = 1; $number <= 14; $number++) {
            $this->createRoofRackProduct('Багажник '.$number, 'catalog-rack-'.$number, $number * 1000, 'LUX', 1, 75, 'Аэродинамическая', 120);
        }
        Product::query()->create(['name' => 'Посторонний товар', 'slug' => 'unrelated', 'price' => 100, 'stock' => 1, 'is_active' => true]);

        $response = $this->get(route('catalog.autobagazhniki.index', ['sort' => 'price_asc', 'price_from' => 1000]));
        $response->assertOk()
            ->assertSeeInOrder(['Подбор по марке автомобиля', 'Каталог автобагажников', 'Как выбрать багажник на крышу'])
            ->assertSee('чтобы проверить совместимость')
            ->assertSee('data-brand-toggle', escape: false)
            ->assertDontSee('Подходит для вашей')
            ->assertDontSee('Посторонний товар');
        $products = $response->viewData('products');
        $this->assertSame(14, $products->total());
        $this->assertCount(12, $products);
        $this->assertSame('Багажник 1', $products->first()->name);
        $this->assertSame('Багажник 12', $products->last()->name);

        $this->get($products->nextPageUrl())->assertOk()
            ->assertViewHas('products', fn ($page) => $page->count() === 2 && $page->first()->name === 'Багажник 13')
            ->assertViewHas('filters', fn ($filters) => $filters['sort'] === 'price_asc' && $filters['price_from'] === '1000');

        $this->get(route('catalog.autobagazhniki.index', ['price_from' => 13000, 'price_to' => 14000, 'sort' => 'price_desc', 'bar_type' => ['Аэродинамическая']]))
            ->assertOk()
            ->assertViewHas('products', fn ($page) => $page->total() === 2 && $page->first()->name === 'Багажник 14');
        $this->get(route('catalog.autobagazhniki.index', ['price_from' => 15000]))
            ->assertOk()->assertSee('По выбранным параметрам товаров не найдено');
    }

    public function test_empty_catalog_keeps_brand_picker_and_selection_guide(): void
    {
        Product::query()->update(['is_active' => false]);

        $this->get(route('catalog.autobagazhniki.index'))->assertOk()
            ->assertSee('В этом разделе пока нет товаров.')
            ->assertSee('Подбор по марке автомобиля')
            ->assertSee('Как выбрать багажник на крышу');
    }

    public function test_audi_category_page_lists_models(): void
    {
        $this->addRackForModels('audi', 'a4', '80-90');
        $this->get(route('catalog.autobagazhniki.show', 'audi'))
            ->assertOk()
            ->assertSee('Багажники для автомобилей Audi')
            ->assertSee('Audi A4')
            ->assertSee('80/90')
            ->assertDontSee('Нет записей')
            ->assertSee(route('catalog.autobagazhniki.model.show', ['audi', 'a4']));

        $audi = VehicleMake::query()->where('slug', 'audi')->firstOrFail();

        $this->assertSame(16, $audi->models()->count());
    }

    public function test_vehicle_make_page_has_a_searchable_collapsed_model_list(): void
    {
        $this->addRackForModels('toyota', 'camry', 'rav-4');
        $this->get(route('catalog.autobagazhniki.show', 'toyota'))
            ->assertOk()
            ->assertSee('data-model-search', escape: false)
            ->assertSee('Все модели')
            ->assertSee('data-model-list', escape: false)
            ->assertSee('data-model-name="camry"', escape: false)
            ->assertSee('Camry')
            ->assertSee('RAV 4');
    }

    public function test_popular_model_links_follow_active_rack_connections(): void
    {
        $make = VehicleMake::whereSlug('toyota')->firstOrFail();
        $camry = $make->models()->whereSlug('camry')->firstOrFail();
        $rack = $this->addRack($this->configurationFor($camry));
        $this->addRackForModels('toyota', 'rav-4');
        $group = $rack->fitments()->sole();
        $url = route('catalog.autobagazhniki.show', $make->slug);

        foreach (['active', 'inactive', 'active'] as $status) {
            $group->products()->updateExistingPivot($rack->id, ['status' => $status]);
            $page = $this->get($url)->assertOk()->assertSee('model-picker__popular');
            $expected = $status === 'active' ? ['camry', 'rav-4'] : ['rav-4'];
            $this->assertEqualsCanonicalizing($expected, $page->viewData('popularModels')->pluck('slug')->all());
            foreach (['camry', 'rav-4'] as $slug) {
                $link = route('catalog.autobagazhniki.model.show', [$make->slug, $slug]);
                $this->assertSame(in_array($slug, $expected, true) ? 2 : 0, substr_count($page->getContent(), 'href="'.$link.'"'));
            }
        }
    }

    public function test_special_category_without_models_is_available(): void
    {
        $this->get(route('catalog.autobagazhniki.show', 'bagazhniki-aps'))
            ->assertOk()
            ->assertSee('Багажники АПС')
            ->assertSee('Нет записей');
    }

    public function test_audi_model_page_is_available(): void
    {
        $this->get(route('catalog.autobagazhniki.model.show', ['audi', 'a4']))
            ->assertOk()
            ->assertSee('Багажники для Audi A4')
            ->assertSee('Заказать индивидуальный подбор');

        $this->get(route('catalog.autobagazhniki.model.show', ['audi', 'unknown']))
            ->assertNotFound();
    }

    public function test_model_page_lists_generations_with_local_images(): void
    {
        $vesta = VehicleModel::query()
            ->whereHas('make', fn ($query) => $query->where('slug', 'lada-vaz'))
            ->where('slug', 'vesta')
            ->firstOrFail();

        $this->assertGreaterThanOrEqual(1, $vesta->generations()->count());

        $generation = $vesta->generations()->firstOrFail();
        $this->addRack($generation->configurations()->firstOrFail());
        $response = $this->get(route('catalog.autobagazhniki.model.show', ['lada-vaz', 'vesta']));

        $response
            ->assertOk()
            ->assertSee('2015')
            ->assertDontSee('vehicle-fitment-meta', escape: false)
            ->assertSee('data-generation-card', escape: false);

        $response->assertSee(route('catalog.autobagazhniki.generation.show', [
            'lada-vaz',
            'vesta',
            $generation->slug,
        ]));
    }

    public function test_configuration_page_lists_only_products_compatible_with_the_selected_variant(): void
    {
        $vesta = VehicleModel::query()
            ->whereHas('make', fn ($query) => $query->where('slug', 'lada-vaz'))
            ->where('slug', 'vesta')
            ->firstOrFail();
        $sedanConfiguration = VehicleConfiguration::query()
            ->whereHas('generation', fn ($query) => $query->where('vehicle_model_id', $vesta->id))
            ->whereHas('bodyStyle', fn ($query) => $query->where('name', 'Седан'))
            ->with('generation')
            ->firstOrFail();
        $wagonConfiguration = VehicleConfiguration::query()
            ->whereHas('generation', fn ($query) => $query->where('vehicle_model_id', $vesta->id))
            ->whereHas('bodyStyle', fn ($query) => $query->where('name', 'Универсал'))
            ->with('generation')
            ->firstOrFail();
        $allBodies = $this->createRoofRackProduct('Для всех Vesta', 'all-vesta-bodies', 5000, 'Inter', 1, 75, 'Аэродинамическая', 120);
        $sedanOnly = $this->createRoofRackProduct('Только для седана', 'vesta-sedan-only', 6000, 'Inter', 1, 75, 'Аэродинамическая', 120);
        $wagonOnly = $this->createRoofRackProduct('Только для универсала', 'vesta-wagon-only', 7000, 'Inter', 1, 75, 'Аэродинамическая', 120);
        $this->attachFitment($allBodies, [$sedanConfiguration, $wagonConfiguration]);
        $this->attachFitment($sedanOnly, [$sedanConfiguration]);
        $this->attachFitment($wagonOnly, [$wagonConfiguration]);

        $this->get(route('catalog.autobagazhniki.configuration.show', [
            $vesta->make->slug,
            $vesta->slug,
            $sedanConfiguration->generation->slug,
            $sedanConfiguration->slug,
        ]))
            ->assertOk()
            ->assertSee('<title>Багажники на крышу Lada (ВАЗ) Vesta ', false)
            ->assertDontSee('Vesta Vesta')
            ->assertSee($sedanConfiguration->display_name)
            ->assertSee('Кузов')
            ->assertSee('Годы выпуска')
            ->assertSee($allBodies->name)
            ->assertSee($sedanOnly->name)
            ->assertDontSee($wagonOnly->name);

        $this->get(route('catalog.autobagazhniki.configuration.show', [
            $vesta->make->slug,
            $vesta->slug,
            $sedanConfiguration->generation->slug,
            'unknown-configuration',
        ]))->assertNotFound();
    }

    public function test_legacy_variant_url_redirects_to_the_configuration_page(): void
    {
        $configuration = VehicleConfiguration::query()
            ->whereHas('generation.vehicleModel.make', fn ($query) => $query->where('slug', 'lada-vaz'))
            ->whereHas('generation.vehicleModel', fn ($query) => $query->where('slug', 'vesta'))
            ->with('generation.vehicleModel.make')
            ->firstOrFail();
        $model = $configuration->generation->vehicleModel;

        $this->get('/autobagazhniki/'.$model->make->slug.'/'.$model->slug.'/'.$configuration->slug)
            ->assertRedirectToRoute('catalog.autobagazhniki.configuration.show', [
                $model->make->slug,
                $model->slug,
                $configuration->generation->slug,
                $configuration->slug,
            ], 301);
    }

    public function test_imported_generation_images_exist(): void
    {
        $this->assertGreaterThan(1000, VehicleGeneration::query()->count());

        foreach (VehicleGeneration::query()->get() as $generation) {
            if ($generation->image_path) {
                $this->assertFileExists(public_path($generation->image_path));
            }
        }
    }

    public function test_imported_configurations_are_unique_per_source_card(): void
    {
        $duplicates = VehicleConfiguration::query()
            ->selectRaw('source, source_reference, count(*) as total')
            ->whereNotNull('source_reference')
            ->groupBy('source', 'source_reference')
            ->havingRaw('count(*) > 1')
            ->count();

        $this->assertSame(0, $duplicates);

        $priora = VehicleModel::query()
            ->whereHas('make', fn ($query) => $query->where('slug', 'lada-vaz'))
            ->where('slug', 'priora')
            ->firstOrFail();

        $prioraConfigurations = VehicleConfiguration::query()
            ->whereHas('generation', fn ($query) => $query->where('vehicle_model_id', $priora->id));
        $this->assertSame(1, (clone $prioraConfigurations)->where('display_name', 'Приора 4/5дв. Седан/Хэтчбек 2007-2018')->count());
        $this->assertSame('Седан / Хэтчбек', (clone $prioraConfigurations)
            ->where('display_name', 'Приора 4/5дв. Седан/Хэтчбек 2007-2018')
            ->firstOrFail()
            ->bodyStyle
            ->name);

        $this->addRack($prioraConfigurations->firstOrFail());
        $response = $this->get(route('catalog.autobagazhniki.model.show', ['lada-vaz', 'priora']));

        $response->assertOk()->assertSee('data-generation-card', escape: false);
    }

    public function test_models_are_available_for_other_vehicle_makes(): void
    {
        $this->addRackForModels('toyota', 'camry');
        $response = $this->get(route('catalog.autobagazhniki.show', 'toyota'));

        $response
            ->assertOk()
            ->assertSee('Багажники для автомобилей Toyota')
            ->assertSee('Camry')
            ->assertSee(route('catalog.autobagazhniki.model.show', ['toyota', 'camry']));

        $this->assertSame(1, substr_count($response->getContent(), 'data-model-card'));
    }

    public function test_model_products_can_be_filtered_by_common_and_roof_rack_fields(): void
    {
        $a4 = VehicleModel::query()->whereHas('make', fn ($query) => $query->where('slug', 'audi'))->where('slug', 'a4')->firstOrFail();
        $available = $this->createRoofRackProduct('Аэродинамический багажник', 'aero-rack', 12500, 'Thule', 3, 75, 'Аэродинамическая', 120);
        $toOrder = $this->createRoofRackProduct('Прямоугольный багажник', 'square-rack', 18900, 'Amos', 0, 100, 'Прямоугольная', 130);
        $configuration = $this->configurationFor($a4);
        $this->attachFitment($available, [$configuration]);
        $this->attachFitment($toOrder, [$configuration]);

        $response = $this->get(route('catalog.autobagazhniki.model.show', ['audi', 'a4']));

        $response
            ->assertOk()
            ->assertSee('Фильтры товаров')
            ->assertSee('catalog-filters--horizontal', escape: false)
            ->assertSee('data-catalog-filters-toggle', escape: false)
            ->assertSee('Производитель')
            ->assertSee('Цена, ₽')
            ->assertSee('Товар')
            ->assertSee('В наличии')
            ->assertSee('Под заказ')
            ->assertSee('Нагрузка, кг')
            ->assertSee('Тип дуги')
            ->assertSee('Длина дуги, см')
            ->assertSee($available->name)
            ->assertSee($toOrder->name);

        $this->get(route('catalog.autobagazhniki.model.show', [
            'audi',
            'a4',
            'manufacturer' => [(string) $available->roofRack->manufacturer_id],
            'price_from' => 12000,
            'price_to' => 13000,
            'availability' => ['in_stock'],
            'load_capacity' => ['75.0'],
            'bar_type' => ['Аэродинамическая'],
            'bar_length' => ['120.0'],
        ]))
            ->assertOk()
            ->assertSee($available->name)
            ->assertDontSee($toOrder->name)
            ->assertSee('Найдено товаров: 1');

        $this->get(route('catalog.autobagazhniki.model.show', [
            'audi',
            'a4',
            'availability' => ['to_order'],
        ]))
            ->assertOk()
            ->assertSee($toOrder->name)
            ->assertSee('Под заказ')
            ->assertDontSee($available->name);
    }

    public function test_make_page_collects_and_filters_products_from_all_its_models(): void
    {
        $audi = VehicleMake::query()->where('slug', 'audi')->firstOrFail();
        $models = $audi->models()->take(2)->get();
        $aero = $this->createRoofRackProduct('Товар для первой модели', 'first-model-rack', 10000, 'Thule', 2, 75, 'Аэродинамическая', 120);
        $square = $this->createRoofRackProduct('Товар для второй модели', 'second-model-rack', 15000, 'Amos', 0, 100, 'Прямоугольная', 130);
        $this->attachFitment($aero, [$this->configurationFor($models[0])]);
        $this->attachFitment($square, [$this->configurationFor($models[1])]);

        $response = $this->get(route('catalog.autobagazhniki.show', 'audi'));

        $response
            ->assertOk()
            ->assertDontSee('Товары для Audi')
            ->assertSee($aero->name)
            ->assertSee($square->name);

        $this->assertLessThan(
            strpos($response->getContent(), 'data-model-card'),
            strpos($response->getContent(), 'Фильтры товаров'),
        );

        $this->get(route('catalog.autobagazhniki.show', [
            'category' => 'audi',
            'bar_type' => ['Прямоугольная'],
        ]))
            ->assertOk()
            ->assertSee($square->name)
            ->assertDontSee($aero->name)
            ->assertSee('Найдено товаров: 1');
    }

    public function test_unknown_or_inactive_category_is_not_available(): void
    {
        $this->get(route('catalog.autobagazhniki.show', 'unknown'))->assertNotFound();

        VehicleMake::query()->where('slug', 'audi')->update(['is_active' => false]);

        $this->get(route('catalog.autobagazhniki.show', 'audi'))->assertNotFound();
    }

    public function test_category_seeder_is_idempotent(): void
    {
        $categoryCount = CatalogCategory::query()->count();
        $makeCount = VehicleMake::query()->count();
        $modelCount = VehicleModel::query()->count();
        $audi = VehicleMake::query()->where('slug', 'audi')->firstOrFail();
        $rootCategory = CatalogCategory::query()->where('slug', 'autobagazhniki')->firstOrFail();
        $audi->update(['name' => 'Audi edited']);
        $rootCategory->vehicleMakes()->updateExistingPivot($audi->id, ['sort_order' => 999]);
        $audi->models()->create([
            'name' => 'Admin model',
            'slug' => 'admin-model',
            'sort_order' => 999,
            'is_active' => true,
        ]);

        $this->seed(RoofRackCategorySeeder::class);

        $this->assertSame($categoryCount, CatalogCategory::query()->count());
        $this->assertSame($makeCount, VehicleMake::query()->count());
        $this->assertSame($modelCount + 1, VehicleModel::query()->count());
        $this->assertSame('Audi edited', $audi->fresh()->name);
        $this->assertSame(999, $rootCategory->vehicleMakes()->findOrFail($audi->id)->pivot->sort_order);
        $this->assertTrue($audi->models()->where('slug', 'admin-model')->exists());
    }

    public function test_category_image_exists(): void
    {
        $category = VehicleMake::query()->where('slug', 'audi')->firstOrFail();

        $this->assertFileExists(public_path($category->image_path));
        $this->assertStringEndsWith('bagazhniki_dlya_audi-1.png', $category->image_path);
    }

    public function test_vehicle_model_images_exist(): void
    {
        foreach (VehicleModel::query()->get() as $model) {
            $this->assertFileExists(public_path($model->image_path));
            $this->assertStringContainsString('/models/', $model->image_path);
        }
    }

    public function test_only_categories_without_provided_images_use_the_placeholder(): void
    {
        $placeholder = 'images/catalog/autobagazhniki/category-background.webp';
        $expectedPlaceholderSlugs = ['forthing', 'omoda'];

        $categories = VehicleMake::query()->get();

        $this->assertEqualsCanonicalizing(
            $expectedPlaceholderSlugs,
            $categories->where('image_path', $placeholder)->pluck('slug')->all(),
        );

        foreach ($categories->where('image_path', '!=', $placeholder) as $category) {
            $this->assertFileExists(public_path($category->image_path));
        }
    }

    private function addRackForModels(string $makeSlug, string ...$modelSlugs): void
    {
        $make = VehicleMake::query()->where('slug', $makeSlug)->firstOrFail();
        $models = $modelSlugs ? $make->models()->whereIn('slug', $modelSlugs)->get() : $make->models()->limit(1)->get();
        $this->addRack(...$models->map(fn (VehicleModel $model) => $this->configurationFor($model)));
    }

    private function addRack(VehicleConfiguration ...$configurations): Product
    {
        $product = $this->createRoofRackProduct('Багажник под заказ', 'rack-'.$configurations[0]->id, 5000, 'Inter', 0, 75, 'Аэро', 120);
        $this->attachFitment($product, $configurations);

        return $product;
    }

    private function createRoofRackProduct(
        string $name,
        string $slug,
        float $price,
        string $manufacturer,
        int $stock,
        float $loadCapacity,
        string $barType,
        float $barLength,
    ): Product {
        $roofRackManufacturer = RoofRackManufacturer::query()->firstOrCreate(['name' => $manufacturer]);
        $product = Product::query()->create([
            'name' => $name,
            'slug' => $slug,
            'price' => $price,
            'stock' => $stock,
            'is_active' => true,
        ]);
        $product->roofRack()->create([
            'manufacturer_id' => $roofRackManufacturer->id,
            'load_capacity_kg' => $loadCapacity,
            'bar_type' => $barType,
            'bar_length_cm' => $barLength,
        ]);

        return $product;
    }

    private function configurationFor(VehicleModel $model): VehicleConfiguration
    {
        $generation = VehicleGeneration::query()->firstOrCreate(
            ['vehicle_model_id' => $model->id, 'slug' => 'test-generation'],
            ['name' => 'Тестовое поколение', 'year_from' => 2020, 'is_active' => true],
        );
        $bodyStyle = VehicleBodyStyle::query()->firstOrCreate(
            ['slug' => 'test-'.$model->id],
            ['name' => 'Кузов', 'is_active' => true],
        );
        $roofType = VehicleRoofType::query()->firstOrCreate(
            ['slug' => 'test-roof'],
            ['name' => 'Гладкая крыша', 'is_active' => true],
        );

        return VehicleConfiguration::query()->create([
            'vehicle_generation_id' => $generation->id,
            'vehicle_body_style_id' => $bodyStyle->id,
            'vehicle_roof_type_id' => $roofType->id,
            'slug' => 'test-configuration-'.VehicleConfiguration::query()->count(),
            'display_name' => 'Тестовая конфигурация',
            'year_from' => 2020,
            'is_active' => true,
        ]);
    }

    /** @param array<int, VehicleConfiguration> $configurations */
    private function attachFitment(Product $product, array $configurations): void
    {
        $fitment = Fitment::query()->create([
            'code' => 'TEST-'.$product->id.'-'.count($configurations),
            'name' => 'Тестовая применяемость',
            'is_active' => true,
        ]);
        $fitment->products()->attach($product, ['status' => 'active']);
        $fitment->configurations()->attach(collect($configurations)->pluck('id')->all());
    }
}
