<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_unknown_page_uses_branded_404_and_keeps_legacy_redirects(): void
    {
        $this->get('/missing-page-for-error-test')->assertNotFound()
            ->assertSeeText('Страница не найдена')
            ->assertSee('href="/"', false)
            ->assertSee('content="noindex,nofollow"', false);

        $this->get('/reelings/solaris')->assertNotFound()->assertSeeText('Страница не найдена');
        $this->get('/guestbook')->assertNotFound()->assertSeeText('Страница не найдена');
        $this->get('/user-agreement')->assertStatus(301)->assertRedirect(route('privacy-policy'));
    }

    public function test_other_client_errors_use_the_same_design(): void
    {
        Route::get('/error-page-test/{status}', fn (string $status) => abort((int) $status));

        foreach ([401, 402, 403, 405, 419, 429] as $status) {
            $this->get('/error-page-test/'.$status)->assertStatus($status)
                ->assertSeeText('Ошибка '.$status)
                ->assertSee('/src/common.blocks/header/img/logo.jpg');
        }
    }

    public function test_server_errors_keep_their_status_and_hide_exception_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/error-page-test', fn () => throw new RuntimeException('Internal test detail'));
        Route::get('/bad-gateway-test', fn () => abort(502));
        Route::get('/maintenance-test', fn () => abort(503, '', ['Retry-After' => '60']));

        $this->get('/error-page-test')->assertStatus(500)
            ->assertSeeText('Ошибка на сайте')
            ->assertDontSeeText('Internal test detail');
        $this->get('/bad-gateway-test')->assertStatus(502)->assertSeeText('Ошибка 502');
        $this->get('/maintenance-test')->assertStatus(503)
            ->assertHeader('Retry-After', '60')
            ->assertSeeText('Сайт временно недоступен');
    }

    public function test_maintenance_template_can_be_prerendered_without_an_exception(): void
    {
        $this->assertStringContainsString('Сайт временно недоступен', view('errors.503')->render());
    }

    public function test_api_errors_remain_json(): void
    {
        $this->getJson('/api/missing-page-for-error-test')->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }
}
