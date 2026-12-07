<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiBuildSettingsTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_site_patch_saves_build_command_and_publish_dir(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDocumentRoot')
            ->with($site->username, '/dist')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->patchJson("/api/sites/{$site->site_id}", [
            'build_command' => 'npm run build',
            'publish_dir' => 'dist',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('build_command', 'npm run build')
            ->assertJsonPath('publish_dir', 'dist');

        $site->refresh();
        $this->assertSame('npm run build', $site->build_command);
        $this->assertSame('dist', $site->publish_dir);
    }

    public function test_site_patch_rejects_an_unsafe_command(): void
    {
        $site = Site::factory()->create();

        $this->patchJson("/api/sites/{$site->site_id}", [
            'build_command' => 'npm run build && rm -rf /',
        ], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('errors', 'invalid_build_settings');

        $this->assertNull($site->fresh()->build_command);
    }

    public function test_show_returns_the_saved_build_settings(): void
    {
        $site = Site::factory()->create([
            'build_command' => 'php artisan optimize',
            'publish_dir' => 'public/build',
        ]);

        $this->getJson("/api/sites/{$site->site_id}", $this->headers)
            ->assertOk()
            ->assertJsonPath('build_command', 'php artisan optimize')
            ->assertJsonPath('publish_dir', 'public/build');
    }

    public function test_deploy_passes_build_settings_to_the_daemon(): void
    {
        $site = Site::factory()->withRepository()->create([
            'build_command' => 'npm run build',
            'publish_dir' => 'dist',
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())
            ->method('deploySite')
            ->with($this->anything(), $this->callback(fn (array $params): bool => $params['build_command'] === 'npm run build'
                && $params['publish_dir'] === 'dist'))
            ->willReturn(['success' => true, 'output' => 'deployed']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/deploy", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
