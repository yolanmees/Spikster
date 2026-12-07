<?php

namespace Tests\Feature\Livewire;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\WordPress\Livewire\PluginManager;
use Modules\WordPress\Livewire\ThemeManager;
use Modules\WordPress\Models\WordPressInstallation;
use Modules\WordPress\Services\WPCLIService;
use Tests\TestCase;

class WordPressBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    private function installation(Site $site): WordPressInstallation
    {
        return WordPressInstallation::create([
            'site_id' => $site->site_id,
            'path' => '/blog',
            'url' => $site->domain,
            'version' => '6.5.1',
            'admin_username' => 'admin',
            'admin_password' => 'secret',
            'database_id' => Database::create([
                'site_id' => $site->site_id,
                'user_id' => User::factory()->create()->getKey(),
                'database_name' => 'wp_bulk_test',
            ])->getKey(),
            'database_user_id' => tap(new DatabaseUser, function (DatabaseUser $user) use ($site): void {
                $user->site_id = $site->site_id;
                $user->user_id = User::factory()->create()->getKey();
                $user->username = 'wp_bulk_user';
                $user->password = 'secret';
                $user->save();
            })->getKey(),
        ]);
    }

    public function test_service_sends_the_bulk_plugin_update_command(): void
    {
        $site = Site::factory()->create();
        $installation = $this->installation($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'wordpress.cli',
                $this->callback(fn ($params) => $params['command'] === 'plugin update --all'
                    && $params['username'] === $site->username)
            )
            ->willReturn(['success' => true, 'output' => 'All plugins updated.']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WPCLIService::class)->updateAllPlugins($installation);

        $this->assertTrue($result['success']);
        $this->assertSame('All plugins updated.', $result['output']);
    }

    public function test_service_sends_the_bulk_theme_update_command(): void
    {
        $site = Site::factory()->create();
        $installation = $this->installation($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'wordpress.cli',
                $this->callback(fn ($params) => $params['command'] === 'theme update --all')
            )
            ->willReturn(['success' => true, 'output' => 'All themes updated.']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WPCLIService::class)->updateAllThemes($installation);

        $this->assertTrue($result['success']);
        $this->assertSame('All themes updated.', $result['output']);
    }

    public function test_plugin_manager_offers_and_runs_bulk_update(): void
    {
        $site = Site::factory()->create();
        $installation = $this->installation($site);
        $wpCli = $this->createMock(WPCLIService::class);
        $wpCli->expects($this->once())->method('updateAllPlugins')
            ->with($this->callback(fn ($arg) => $arg->getKey() === $installation->getKey()))
            ->willReturn(['success' => true, 'output' => 'done']);
        $wpCli->expects($this->once())->method('syncPlugins')
            ->willReturn(['success' => true, 'count' => 0]);
        $this->app->instance(WPCLIService::class, $wpCli);

        Livewire::test(PluginManager::class, ['installation' => $installation])
            ->assertSee('wire:click="updateAllPlugins"', false)
            ->call('updateAllPlugins')
            ->assertSee('All plugins updated successfully');
    }

    public function test_theme_manager_offers_and_runs_bulk_update(): void
    {
        $site = Site::factory()->create();
        $installation = $this->installation($site);
        $wpCli = $this->createMock(WPCLIService::class);
        $wpCli->expects($this->once())->method('updateAllThemes')
            ->with($this->callback(fn ($arg) => $arg->getKey() === $installation->getKey()))
            ->willReturn(['success' => true, 'output' => 'done']);
        $wpCli->expects($this->once())->method('syncThemes')
            ->willReturn(['success' => true, 'count' => 0]);
        $this->app->instance(WPCLIService::class, $wpCli);

        Livewire::test(ThemeManager::class, ['installation' => $installation])
            ->assertSee('wire:click="updateAllThemes"', false)
            ->call('updateAllThemes')
            ->assertSee('All themes updated successfully');
    }

    public function test_failed_bulk_update_keeps_the_old_list(): void
    {
        $site = Site::factory()->create();
        $installation = $this->installation($site);
        $wpCli = $this->createMock(WPCLIService::class);
        $wpCli->expects($this->once())->method('updateAllPlugins')
            ->willReturn(['success' => false, 'output' => 'Update failed.']);
        $wpCli->expects($this->never())->method('syncPlugins');
        $this->app->instance(WPCLIService::class, $wpCli);

        Livewire::test(PluginManager::class, ['installation' => $installation])
            ->call('updateAllPlugins')
            ->assertSee('Bulk update failed: Update failed.');
    }
}
