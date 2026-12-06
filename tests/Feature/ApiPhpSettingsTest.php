<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiPhpSettingsTest extends TestCase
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
        $daemon->method('updateSitePHPSettings')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);
    }

    public function test_show_returns_current_php_settings(): void
    {
        $site = Site::factory()->create([
            'php_memory_limit' => '512M',
            'php_max_execution_time' => '30',
        ]);

        $this->getJson("/api/sites/{$site->site_id}/php-settings", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('values.php_memory_limit', '512M')
            ->assertJsonPath('values.php_max_execution_time', '30')
            ->assertJsonPath('values.php_upload_max_filesize', '');
    }

    public function test_update_saves_php_settings_through_daemon(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('updateSitePHPSettings')
            ->with(
                $this->isInstanceOf(Site::class),
                $this->callback(fn (array $values): bool => $values === [
                    'php_memory_limit' => '512M',
                    'php_max_execution_time' => '30',
                ])
            )
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/php-settings", [
            'values' => [
                'memory_limit' => '512m',
                'max_execution_time' => '30',
            ],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('values.php_memory_limit', '512M');

        $this->assertDatabaseHas('sites', [
            'site_id' => $site->site_id,
            'php_memory_limit' => '512M',
            'php_max_execution_time' => '30',
        ]);
    }

    public function test_update_rejects_invalid_value(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/php-settings", [
            'values' => ['php_memory_limit' => '512M; deny all'],
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_memory_limit' => '256M']);
    }

    public function test_update_rejects_empty_value_map(): void
    {
        $site = Site::factory()->create();

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/php-settings", [
            'values' => [],
        ], $this->headers)->assertStatus(422);
    }

    public function test_update_keeps_old_values_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->putJson("/api/sites/{$site->site_id}/php-settings", [
            'values' => ['php_memory_limit' => '512M'],
        ], $this->headers)
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('sites', ['site_id' => $site->site_id, 'php_memory_limit' => '256M']);
    }

    public function test_user_without_permission_is_denied(): void
    {
        $site = Site::factory()->create();
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->getJson("/api/sites/{$site->site_id}/php-settings", $headers)->assertForbidden();
        $this->putJson("/api/sites/{$site->site_id}/php-settings", [
            'values' => ['php_memory_limit' => '512M'],
        ], $headers)->assertForbidden();
    }

    public function test_missing_site_returns_not_found(): void
    {
        $this->getJson('/api/sites/site_missing/php-settings', $this->headers)
            ->assertNotFound();
    }
}
