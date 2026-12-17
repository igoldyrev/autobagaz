<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveVehicleConfiguration;
use App\Models\Fitment;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPageInformation;
use App\Models\ProductType;
use App\Models\User;
use App\Models\VehicleBodyStyle;
use App\Models\VehicleConfiguration;
use App\Models\VehicleGeneration;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Models\VehicleRoofType;
use App\Services\RoofRackRecommendationService;
use App\Services\VehicleCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VehicleFitmentPickerTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_home_page_contains_configuration_picker(): void
    {
        $configuration = $this->configuration();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Багажники и автобоксы для вашего автомобиля')
            ->assertSee('action="'.route('catalog.vehicle-fitment.index').'"', escape: false)
            ->assertSee('data-vehicle-configuration', escape: false)
            ->assertSee('data-vehicle-bodywork', escape: false)
            ->assertSee('data-vehicle-mounting', escape: false)
            ->assertDontSee('data-vehicle-year', escape: false)
            ->assertDontSee('data-vehicle-generation', escape: false)
            ->assertDontSee('data-vehicle-body-style', escape: false)
            ->assertDontSee('data-vehicle-roof-type', escape: false)
            ->assertSee($configuration->generation->vehicleModel->make->name);
    }

    public function test_home_page_shows_compatible_products_for_selected_vehicle(): void
    {
        $configuration = $this->configuration();
        $rack = $this->roofRack('Багажник для главной страницы', 'home-compatible-roof-rack', 80, 25);
        $fitment = Fitment::query()->create([
            'code' => 'HOME-FITMENT',
            'name' => 'Применяемость для главной страницы',
            'verification_status' => 'verified',
            'is_active' => true,
        ]);
        $fitment->configurations()->attach($configuration, [
            'crossbar_spacing_min_mm' => 600,
            'crossbar_spacing_max_mm' => 900,
        ]);
        $fitment->products()->attach($rack, ['status' => 'active']);

        $this->get(route('home', ['vehicle_configuration_id' => $configuration->id]))
            ->assertOk()
            ->assertSee('Популярные товары для вашего автомобиля')
            ->assertSee('Оборудование для '.$configuration->vehicle_label)
            ->assertSee($rack->name)
            ->assertSee('Все варианты оборудования');
    }

    public function test_picker_batches_current_availability_for_all_product_types_even_with_cached_summary(): void
    {
        $this->freezeTime();
        $configuration = $this->configuration();
        $rack = $this->roofRack('Reserved rack', 'reserved-picker-rack', 80, 25);
        $products = [
            'baseProducts' => $rack,
            'dependentProducts' => $this->autoBox('Reserved box', 'reserved-picker-box', 20, 90, 40, 550, 900),
            'bikeRackProducts' => $this->bikeRack('Reserved bike rack', 'reserved-picker-bike'),
            'skiRackProducts' => $this->skiRack('Reserved ski rack', 'reserved-picker-ski'),
        ];
        $fitment = Fitment::query()->create(['code' => 'RESERVED-PICKER', 'name' => 'Reserved picker', 'is_active' => true]);
        $fitment->configurations()->attach($configuration);
        $fitment->products()->attach($rack, ['status' => 'active']);
        foreach ($products as $product) {
            $product->update(['stock' => 5]);
        }
        foreach (['active', 'paid', 'expired', 'released'] as $state) {
            $order = Order::query()->create([
                'number' => 'PICKER-'.$state, 'customer_name' => 'Test', 'phone' => '+79990000000',
                'delivery_method' => 'pickup', 'status' => 'new', 'total' => 0,
            ]);
            foreach ($products as $product) {
                $order->reservations()->create([
                    'product_id' => $product->id, 'quantity' => 1, 'state' => $state,
                    'expires_at' => $state === 'active' ? now()->addMinute() : now()->subMinute(),
                ]);
            }
        }
        $url = route('catalog.vehicle-fitment.index', ['vehicle_configuration_id' => $configuration->id]);
        foreach ([3, 4] as $expectedStock) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $response = $this->get($url)->assertOk();
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            foreach ($products as $viewKey => $product) {
                $loaded = $response->viewData($viewKey)->firstWhere('id', $product->id);
                $this->assertNotNull($loaded);
                $this->assertSame($expectedStock, $loaded->available_stock);
            }
            $this->assertCount(0, array_filter($queries, fn ($query) => str_starts_with(strtolower($query['query']), 'select sum(')
                && str_contains($query['query'], 'order_reservations')));
            $this->travel(2)->minutes();
        }
    }

    public function test_picker_returns_models_and_new_configurations(): void
    {
        $configuration = $this->configuration();
        $model = $configuration->generation->vehicleModel;
        $configuration->bodyStyle->update(['name' => 'Кроссовер']);

        $this->getJson(route('catalog.vehicle-fitment.models', ['make_id' => $model->vehicle_make_id]))
            ->assertOk()
            ->assertJsonFragment(['id' => $model->id, 'name' => $model->name]);

        $this->getJson(route('catalog.vehicle-fitment.configurations', ['model_id' => $model->id]))
            ->assertOk()
            ->assertJsonFragment([
                'id' => $configuration->id,
                'display_name' => $configuration->display_name,
                'year_from' => 2021,
            ])
            ->assertJsonPath('0.generation.id', $configuration->generation->id)
            ->assertJsonPath('0.body_style.id', $configuration->bodyStyle->id)
            ->assertJsonPath('0.roof_type.id', $configuration->roofType->id)
            ->assertJsonPath('0.bodywork.label', 'Кроссовер — 2021–н.в.')
            ->assertJsonPath('0.mounting.label', $configuration->roofType->name);
    }

    public function test_picker_lists_active_makes_and_models_without_configurations(): void
    {
        $make = VehicleMake::query()->create([
            'name' => 'Марка без конфигураций',
            'slug' => 'make-without-configurations',
            'is_active' => true,
        ]);
        $model = $make->models()->create([
            'name' => 'Модель без конфигураций',
            'slug' => 'model-without-configurations',
            'is_active' => true,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee($make->name);

        $this->getJson(route('catalog.vehicle-fitment.models', ['make_id' => $make->id]))
            ->assertOk()
            ->assertJsonFragment(['id' => $model->id, 'name' => $model->name]);

        $this->getJson(route('catalog.vehicle-fitment.configurations', ['model_id' => $model->id]))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_selection_is_saved_in_cookie_and_displayed_in_header(): void
    {
        $configuration = $this->configuration();

        $this->get(route('catalog.vehicle-fitment.index', [
            'vehicle_configuration_id' => $configuration->id,
            'vehicle_year' => 2022,
        ]))
            ->assertOk()
            ->assertSee('vehicle-picker--hero', escape: false)
            ->assertCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->assertCookie(ResolveVehicleConfiguration::YEAR_COOKIE_NAME, '2022')
            ->assertSee('<strong>'.$configuration->vehicle_label.'</strong>', escape: false)
            ->assertSee('Lada (ВАЗ) Vesta 2022')
            ->assertSee('изменить')
            ->assertSee('сбросить');

        $this->withCookies([
            ResolveVehicleConfiguration::COOKIE_NAME => (string) $configuration->id,
            ResolveVehicleConfiguration::YEAR_COOKIE_NAME => '2022',
        ])
            ->get(route('catalog.auto-boxes.index'))
            ->assertOk()
            ->assertSee('<strong>'.$configuration->vehicle_label.'</strong>', escape: false)
            ->assertSee('Lada (ВАЗ) Vesta 2022');
    }

    public function test_picker_can_redirect_to_roof_racks_after_selection(): void
    {
        $configuration = $this->configuration();

        $this->get(route('catalog.vehicle-fitment.index', [
            'vehicle_configuration_id' => $configuration->id,
            'vehicle_year' => 2022,
            'redirect_to' => 'roof-racks',
        ]))
            ->assertRedirect(route('catalog.autobagazhniki.index', [
                'vehicle_configuration_id' => $configuration->id,
                'vehicle_year' => 2022,
            ]))
            ->assertCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->assertCookie(ResolveVehicleConfiguration::YEAR_COOKIE_NAME, '2022');
    }

    public function test_picker_keeps_cross_sell_flow_open_for_saved_vehicle(): void
    {
        $configuration = $this->configuration();

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->get(route('catalog.vehicle-fitment.index', ['redirect_to' => 'roof-racks']))
            ->assertOk()
            ->assertSee('name="redirect_to" value="roof-racks"', escape: false);
    }

    public function test_picker_shows_category_counts_and_only_confirmed_products(): void
    {
        $configuration = $this->configuration();
        $rack = $this->roofRack('Подходящий автобагажник', 'compatible-roof-rack', 80, 25);
        $fitment = Fitment::query()->create([
            'code' => 'TEST-FITMENT',
            'name' => 'Тестовый Fitment',
            'verification_status' => 'verified',
            'is_active' => true,
        ]);
        $fitment->configurations()->attach($configuration, [
            'crossbar_spacing_min_mm' => 600,
            'crossbar_spacing_max_mm' => 900,
        ]);
        $fitment->products()->attach($rack, ['status' => 'active']);

        $box = $this->autoBox('Подходящий автобокс', 'compatible-auto-box', 60, 100, 35, 500, 800);
        $unrelatedRack = $this->roofRack('Неподходящий автобагажник', 'incompatible-roof-rack', 80, 25);
        $unrelatedBox = $this->autoBox('Универсальный автобокс', 'universal-auto-box', 20, 60, 20, 500, 800);
        $bikeRack = $this->bikeRack('Подходящее велокрепление', 'compatible-bike-rack');
        $skiRack = $this->skiRack('Подходящее крепление для лыж', 'compatible-ski-rack');

        $response = $this->get(route('catalog.vehicle-fitment.index', [
            'vehicle_configuration_id' => $configuration->id,
        ]));

        $response
            ->assertOk()
            ->assertSee('Оборудование для '.$configuration->vehicle_label)
            ->assertSee('Подходит для вашей '.$configuration->vehicle_label)
            ->assertSee($rack->name)
            ->assertSee($box->name)
            ->assertDontSee($unrelatedRack->name)
            ->assertSee($unrelatedBox->name)
            ->assertSee($bikeRack->name)
            ->assertSee($skiRack->name)
            ->assertSeeInOrder(['Багажники', '1', 'Автобоксы', '2', 'Велокрепления', '1', 'Крепления для лыж и сноубордов', '1']);

        $this->get(route('catalog.autobagazhniki.index', ['vehicle_configuration_id' => $configuration->id]))
            ->assertOk()
            ->assertSee('catalog-filters--horizontal', escape: false)
            ->assertSeeInOrder(['Фильтры товаров', $rack->name])
            ->assertSee($rack->name)
            ->assertSeeText('Показать все багажники')
            ->assertDontSee($unrelatedRack->name);

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->get(route('catalog.autobagazhniki.index', ['show_all' => 1, 'price_from' => 500]))
            ->assertOk()
            ->assertViewHas('selectedVehicle', fn ($vehicle) => $vehicle->is($configuration))
            ->assertSeeText('Показать только подходящие')
            ->assertSee('name="show_all" value="1"', escape: false)
            ->assertSee($rack->name)
            ->assertSee($unrelatedRack->name)
            ->assertSeeText('Не подходит для выбранного автомобиля')
            ->assertSeeText('Подходит для вашей '.$configuration->vehicle_label)
            ->assertDontSee($box->name);

        $this->get(route('catalog.auto-boxes.index', ['vehicle_configuration_id' => $configuration->id]))
            ->assertOk()
            ->assertSee($box->name)
            ->assertSee($unrelatedBox->name);

        $this->get(route('products.show', [
            'product' => $rack,
            'vehicle_configuration_id' => $configuration->id,
        ]))
            ->assertOk()
            ->assertSee('Ваш автомобиль:')
            ->assertSee('Подходит для вашей Lada (ВАЗ) Vesta')
            ->assertSee('Подходит для 1 автомобиля')
            ->assertSee($configuration->bodyStyle->name)
            ->assertSee($configuration->roofType->name)
            ->assertDontSee('Совместимость с автомобилями');

        $this->get(route('products.show', [
            'product' => $unrelatedRack,
            'vehicle_configuration_id' => $configuration->id,
        ]))
            ->assertOk()
            ->assertSee('Не подходит для выбранного автомобиля')
            ->assertSee('Показать подходящие аналоги')
            ->assertSee(route('catalog.autobagazhniki.index', [
                'vehicle_configuration_id' => $configuration->id,
            ]));

        $this->get(route('products.show', [
            'product' => $box,
            'vehicle_configuration_id' => $configuration->id,
        ]))
            ->assertOk()
            ->assertSee('Подходит для вашей Lada (ВАЗ) Vesta')
            ->assertSee('Всё необходимое для установки')
            ->assertSee($rack->name)
            ->assertSee('Добавить комплект')
            ->assertSee('Итого: 2 000 ₽')
            ->assertSee(route('cart.store-kit', ['product' => $box, 'roofRack' => $rack]));

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->post(route('cart.store', $bikeRack))
            ->assertRedirect(route('cart.index'));

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Всё необходимое для установки')
            ->assertSee($rack->name)
            ->assertSee('Добавить багажник')
            ->assertSee('Итого с багажником: 2 000 ₽');

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->post(route('cart.store-kit', ['product' => $box, 'roofRack' => $rack]))
            ->assertRedirect(route('cart.index'));

        $this->assertSame([
            (string) $bikeRack->id => 1,
            (string) $box->id => 1,
            (string) $rack->id => 1,
        ], session('cart.items'));

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Багажник и аксессуар в корзине')
            ->assertSeeText('Совместимость подтверждена: «'.$box->name.'» подходит к багажнику «'.$rack->name.'»')
            ->assertDontSee('Подобрать совместимый багажник');

        $box->autoBox()->update(['clamp_width_max_mm' => 70]);
        $this->get(route('cart.index'))->assertOk()
            ->assertDontSeeText('Совместимость подтверждена')
            ->assertSeeText('Перед покупкой сверьте требования к установке товара «'.$box->name.'»');

        $this->delete(route('cart.destroy', $bikeRack))->assertRedirect(route('cart.index'));
        $this->delete(route('cart.destroy', $rack))->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()->assertDontSee('Добавить багажник');

        $box->autoBox()->update(['clamp_width_max_mm' => null]);
        $this->get(route('cart.index'))->assertOk()->assertDontSee('Добавить багажник');

        $box->autoBox()->update(['clamp_width_max_mm' => 100]);
        $this->get(route('cart.index'))->assertOk()->assertSee('Добавить багажник');
        $this->post(route('cart.store', $rack))->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()
            ->assertSeeText('Совместимость подтверждена')
            ->assertDontSeeText('Перед покупкой сверьте требования');

        $this->post(route('cart.crossbars.update'), ['owns_crossbars' => 1])->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()
            ->assertSeeText('Установка на собственные поперечины')
            ->assertDontSeeText('Совместимость подтверждена');
    }

    public function test_clear_query_removes_selected_vehicle_cookie(): void
    {
        $configuration = $this->configuration();

        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
            ->get(route('home', ['vehicle_configuration_id' => 'clear']))
            ->assertOk()
            ->assertCookieExpired(ResolveVehicleConfiguration::COOKIE_NAME)
            ->assertDontSee('selected-vehicle', escape: false);
    }

    public function test_product_page_displays_shared_purchase_information(): void
    {
        $product = $this->roofRack('Товар с условиями', 'product-with-information', 80, 25);
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSeeText('Товары можно оплатить онлайн сразу после оформления заказа.')
            ->assertDontSeeText('Способ оплаты согласуется при подтверждении заказа.');

        ProductPageInformation::query()->firstOrFail()->update([
            'delivery_content' => 'Черновик доставки для Перми',
            'payment_content' => 'Черновик оплаты',
            'warranty_content' => 'Черновик гарантии',
        ]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Доставка')
            ->assertSee('Оплата')
            ->assertSee('Гарантия')
            ->assertSee('Черновик доставки для Перми')
            ->assertSee('Черновик оплаты')
            ->assertSee('Черновик гарантии');
    }

    public function test_roof_rack_editor_uses_fitments_without_legacy_compatibility_fields(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)
            ->get(route('admin.products.roof-racks.create'))
            ->assertOk()
            ->assertSee('Группы применяемости')
            ->assertDontSee('name="vehicle_model_ids[]"', escape: false)
            ->assertDontSee('name="vehicle_body_type_ids[]"', escape: false)
            ->assertDontSee('name="compatibility_product_ids[]"', escape: false);
    }

    public function test_legacy_product_compatibility_tables_are_removed(): void
    {
        $this->assertFalse(Schema::hasTable('product_vehicle_model'));
        $this->assertFalse(Schema::hasTable('product_vehicle_body_type'));
        $this->assertFalse(Schema::hasTable('product_base_product'));
        $this->assertFalse(Schema::hasTable('vehicle_body_types'));
    }

    public function test_vehicle_catalog_cache_is_invalidated_when_a_product_changes(): void
    {
        $configuration = $this->configuration();
        $rack = $this->roofRack('Кэшируемый багажник', 'cached-roof-rack', 80, 25);
        $fitment = Fitment::query()->create([
            'code' => 'CACHE-FITMENT',
            'name' => 'Кэшируемая применяемость',
            'is_active' => true,
        ]);
        $fitment->configurations()->attach($configuration);
        $fitment->products()->attach($rack, ['status' => 'active']);

        $catalog = app(VehicleCatalogService::class);
        $this->assertSame(1, $catalog->summary($configuration)['roof_rack_count']);

        $rack->update(['is_active' => false]);

        $this->assertSame(0, $catalog->summary($configuration)['roof_rack_count']);
    }

    public function test_towbar_rack_requires_a_towbar_instead_of_unconditional_vehicle_confirmation(): void
    {
        $configuration = $this->configuration();
        $product = $this->product('Крепление на фаркоп', 'towbar-condition', 'bike_rack');
        $product->bikeRack()->create(['mounting_type' => 'На фаркоп']);

        foreach ([route('products.show', $product), route('catalog.bike-racks.index')] as $url) {
            $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id)
                ->get($url)
                ->assertOk()
                ->assertSee('Для установки необходим совместимый фаркоп')
                ->assertDontSee('Подходит для вашей')
                ->assertDontSee('У меня уже есть поперечины');
        }

        $this->post(route('products.crossbars.update', $product), ['owns_crossbars' => '1'])->assertNotFound();
        $this->post(route('cart.store', $product))->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()->assertSee('Для установки необходим совместимый фаркоп');
    }

    public function test_own_crossbars_selection_is_shared_by_all_roof_accessories_and_can_be_reset(): void
    {
        $box = $this->autoBox('Бокс для своих дуг', 'own-crossbars-box', 60, 100, 35, 500, 800);
        $box->autoBox->update(['required_t_slot_width_mm' => 20, 'mounting_type' => 'U-скоба']);
        $bike = $this->bikeRack('Велокрепление для своих дуг', 'own-crossbars-bike');
        $ski = $this->skiRack('Лыжное крепление для своих дуг', 'own-crossbars-ski');

        $this->post(route('products.crossbars.update', $box), ['owns_crossbars' => '1'])
            ->assertRedirect(route('products.show', $box))
            ->assertSessionHas(RoofRackRecommendationService::OWN_CROSSBARS_SESSION_KEY, true);

        foreach ([$box, $bike, $ski] as $product) {
            $this->get(route('products.show', $product))
                ->assertOk()
                ->assertSee('Установка на собственные поперечины')
                ->assertSee('Совместимость с ними пока не подтверждена')
                ->assertSee('Подобрать багажник')
                ->assertDontSee('Добавить комплект')
                ->assertDontSee('У меня уже есть поперечины');
            $this->post(route('cart.store', $product))->assertRedirect(route('cart.index'));
        }

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee($box->name)->assertSee($bike->name)->assertSee($ski->name)
            ->assertSee('Ширина профиля: от 60 до 100 мм.')
            ->assertSee('Высота профиля: до 35 мм.')
            ->assertSee('Расстояние между поперечинами: от 500 до 800 мм.')
            ->assertSee('Ширина T-паза: не менее 20 мм.')
            ->assertSee('Тип крепления: U-скоба.')
            ->assertDontSee('Итого с багажником');

        foreach (['catalog.auto-boxes.index', 'catalog.bike-racks.index', 'catalog.ski-racks.index'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('Совместимость с вашими поперечинами пока не подтверждена');
        }

        $this->post(route('cart.crossbars.update'), ['owns_crossbars' => '0'])
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas(RoofRackRecommendationService::OWN_CROSSBARS_SESSION_KEY, false);
        $this->get(route('products.show', $ski))->assertOk()
            ->assertSee('У меня уже есть поперечины')
            ->assertDontSee('Установка на собственные поперечины');
    }

    public function test_own_crossbars_hides_a_recommendation_and_restores_it_without_changing_the_cart(): void
    {
        $configuration = $this->configuration();
        $rack = $this->roofRack('Рекомендованные дуги', 'conditional-rack', 80, 25);
        $fitment = Fitment::query()->create(['code' => 'CROSSBARS', 'name' => 'Поперечины', 'is_active' => true]);
        $fitment->configurations()->attach($configuration, [
            'crossbar_spacing_min_mm' => 600,
            'crossbar_spacing_max_mm' => 900,
        ]);
        $fitment->products()->attach($rack, ['status' => 'active']);
        $box = $this->autoBox('Бокс с условием', 'conditional-box', 60, 100, 35, 500, 800);
        $this->withCookie(ResolveVehicleConfiguration::COOKIE_NAME, (string) $configuration->id);

        $installationNotes = [
            route('products.show', $box) => 'Для установки нужны поперечины этого багажника',
            route('catalog.auto-boxes.index') => 'Для установки необходимы поперечины указанного багажника.',
        ];
        foreach ($installationNotes as $url => $note) {
            $this->get($url)->assertOk()
                ->assertSee('href="'.route('products.show', $rack).'">'.$rack->name.'</a>', false)
                ->assertSee($note);
        }

        $this->post(route('cart.store', $box));
        $this->get(route('cart.index'))->assertOk()->assertSee('Добавить багажник');
        $this->post(route('cart.crossbars.update'), ['owns_crossbars' => '1'])->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()
            ->assertSee('Установка на собственные поперечины')->assertDontSee('Добавить багажник');
        $this->get(route('products.show', $box))->assertOk()
            ->assertSee('Совместимость с вашими поперечинами пока не подтверждена')
            ->assertDontSee('Добавить комплект')->assertDontSee('Подходит для вашей');
        $this->assertEquals([$box->id => 1], session('cart.items'));

        $this->post(route('products.crossbars.update', $box), ['owns_crossbars' => '0']);
        $this->get(route('products.show', $box))->assertOk()->assertSee('Добавить комплект');
        $this->get(route('cart.index'))->assertOk()->assertSee('Добавить багажник');
    }

    public function test_crossbars_preference_rejects_invalid_values(): void
    {
        $this->post(route('cart.crossbars.update'), ['owns_crossbars' => 'yes'])
            ->assertSessionHasErrors('owns_crossbars');
        $this->assertNull(session(RoofRackRecommendationService::OWN_CROSSBARS_SESSION_KEY));
    }

    private function configuration(): VehicleConfiguration
    {
        $model = VehicleModel::query()
            ->whereHas('make', fn ($query) => $query->where('slug', 'lada-vaz'))
            ->where('slug', 'vesta')
            ->firstOrFail();
        $generation = VehicleGeneration::query()->create([
            'vehicle_model_id' => $model->id,
            'name' => 'I поколение',
            'slug' => 'test-generation',
            'year_from' => 2021,
            'is_active' => true,
        ]);
        $bodyStyle = VehicleBodyStyle::query()->create(['name' => 'Универсал', 'slug' => 'test-wagon', 'is_active' => true]);
        $roofType = VehicleRoofType::query()->create(['name' => 'Интегрированные рейлинги', 'slug' => 'test-integrated-rails', 'is_active' => true]);

        return VehicleConfiguration::query()->create([
            'vehicle_generation_id' => $generation->id,
            'vehicle_body_style_id' => $bodyStyle->id,
            'vehicle_roof_type_id' => $roofType->id,
            'slug' => 'test-configuration',
            'display_name' => 'Универсал с интегрированными рейлингами',
            'year_from' => 2021,
            'verification_status' => 'verified',
            'is_active' => true,
        ])->load(['generation.vehicleModel.make', 'bodyStyle', 'roofType']);
    }

    private function roofRack(string $name, string $slug, int $width, int $height): Product
    {
        $product = $this->product($name, $slug, 'roof_rack');
        $product->roofRack()->create([
            'bar_length_mm' => 1200,
            'bar_width_mm' => $width,
            'bar_height_mm' => $height,
        ]);

        return $product;
    }

    private function autoBox(string $name, string $slug, int $minWidth, int $maxWidth, int $maxHeight, int $minSpacing, int $maxSpacing): Product
    {
        $product = $this->product($name, $slug, 'roof_box');
        $product->autoBox()->create([
            'clamp_width_min_mm' => $minWidth,
            'clamp_width_max_mm' => $maxWidth,
            'clamp_height_max_mm' => $maxHeight,
            'crossbar_spacing_min_mm' => $minSpacing,
            'crossbar_spacing_max_mm' => $maxSpacing,
        ]);

        return $product;
    }

    private function bikeRack(string $name, string $slug): Product
    {
        $product = $this->product($name, $slug, 'bike_rack');
        $product->bikeRack()->create(['mounting_type' => 'На крышу', 'bike_capacity' => 2]);

        return $product;
    }

    private function skiRack(string $name, string $slug): Product
    {
        $product = $this->product($name, $slug, 'ski_rack');
        $product->skiRack()->create(['ski_pairs_capacity' => 4, 'snowboard_capacity' => 2]);

        return $product;
    }

    private function product(string $name, string $slug, string $type): Product
    {
        return Product::query()->create([
            'product_type_id' => ProductType::query()->where('code', $type)->value('id'),
            'name' => $name,
            'slug' => $slug,
            'price' => 1000,
            'stock' => 1,
            'is_active' => true,
        ]);
    }
}
