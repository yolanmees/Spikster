<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiErrorPagesTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setErrorPages')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);
    }

    public function test_index_returns_statuses_and_pages(): void
    {
        $site = Site::factory()->create([
            'error_pages' => [404 => '<h1>Missing</h1>'],
        ]);

        $this->getJson("/api/sites/{$site->site_id}/error-pages", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pages.404', '<h1>Missing</h1>')
            ->assertJsonPath('statuses', [403, 404, 500, 502, 503, 504]);
    }

    public function test_update_saves_pages_through_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setErrorPages')
            ->with($site->username, [
                403 => '<h1>Denied</h1>',
                504 => '<h1>Timeout</h1>',
            ])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/error-pages", [
            'pages' => [
                504 => '<h1>Timeout</h1>',
                403 => '<h1>Denied</h1>',
            ],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pages.403', '<h1>Denied</h1>');

        $this->assertSame([
            403 => '<h1>Denied</h1>',
            504 => '<h1>Timeout</h1>',
        ], $site->fresh()->error_pages);
    }

    public function test_update_rejects_unsupported_status(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setErrorPages');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/error-pages", [
            'pages' => [418 => '<h1>Teapot</h1>'],
        ], $this->headers)->assertStatus(422);
    }

    public function test_update_rejects_oversized_page(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setErrorPages');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/error-pages", [
            'pages' => [404 => str_repeat('x', 65537)],
        ], $this->headers)->assertStatus(422);
    }

    public function test_user_without_permission_is_denied(): void
    {
        $site = Site::factory()->create();
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson("/api/sites/{$site->site_id}/error-pages", $headers)->assertForbidden();
        $this->putJson("/api/sites/{$site->site_id}/error-pages", [
            'pages' => [404 => '<h1>Missing</h1>'],
        ], $headers)->assertForbidden();
    }

    public function test_missing_site_returns_not_found(): void
    {
        $this->getJson('/api/sites/site_missing/error-pages', $this->headers)
            ->assertNotFound();
    }
}
