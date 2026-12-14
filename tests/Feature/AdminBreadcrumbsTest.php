<?php

namespace Tests\Feature;

use App\Models\CallbackRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBreadcrumbsTest extends TestCase
{
    use RefreshDatabase;

    public function test_breadcrumbs_are_shown_on_an_internal_admin_page(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->get(route('admin.profile.settings.edit'))
            ->assertOk()
            ->assertSee('admin-global-breadcrumbs', false)
            ->assertSee('admin-section-nav', false)
            ->assertSee('Главная')
            ->assertSee('Профиль');
    }

    public function test_breadcrumbs_are_hidden_on_the_admin_dashboard(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Статистика по товарам')
            ->assertSee('Требует внимания')
            ->assertSee('Быстрые действия')
            ->assertSee('Последние изменения')
            ->assertDontSee('admin-global-breadcrumbs', false);
    }

    public function test_product_manufacturer_breadcrumbs_link_to_the_product_section(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('admin.products.ski-racks.manufacturers.index'))
            ->assertOk()
            ->assertSee('Лыжные крепления')
            ->assertSee(route('admin.products.ski-racks.index'), false)
            ->assertSee('Производители');
    }

    public function test_sidebar_only_shows_sections_available_to_the_content_manager(): void
    {
        $manager = User::factory()->create([
            'is_admin' => true,
            'role' => User::ROLE_CONTENT_MANAGER,
            'permissions' => [User::PERMISSION_PRODUCTS],
        ]);

        $response = $this->actingAs($manager)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('id="admin-navigation"', false)
            ->assertSee('<details class="admin-help"', false)
            ->assertDontSee(route('admin.orders.index'), false)
            ->assertDontSee(route('admin.users.index'), false)
            ->assertDontSee(route('admin.catalog-categories.index'), false)
            ->assertDontSee(route('admin.vehicles.vehicle-makes.index'), false);

        $this->assertMatchesRegularExpression(
            '~href="'.preg_quote(route('admin.products.index'), '~').'"\s+aria-current="page"~',
            $response->getContent()
        );
    }

    public function test_navigation_counts_only_new_unarchived_callbacks(): void
    {
        $contact = ['name' => 'Клиент', 'phone' => '+79000000000'];
        $request = CallbackRequest::query()->create($contact + ['status' => CallbackRequest::STATUS_NEW]);
        CallbackRequest::query()->create($contact + ['status' => CallbackRequest::STATUS_IN_PROGRESS]);
        CallbackRequest::query()->create($contact + ['status' => CallbackRequest::STATUS_NEW])
            ->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->superAdmin())->get(route('admin.profile.show'))
            ->assertOk()->assertSee('Обратные звонки, новых 1');

        $request->update(['status' => CallbackRequest::STATUS_IN_PROGRESS]);
        $this->get(route('admin.profile.show'))->assertOk()->assertDontSee('admin-nav-count');
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'is_admin' => true,
            'role' => User::ROLE_SUPER_ADMIN,
            'permissions' => null,
        ]);
    }
}
