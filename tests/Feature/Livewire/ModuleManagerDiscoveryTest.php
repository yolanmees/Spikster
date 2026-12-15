<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ModuleManager;
use App\Models\Module;
use App\Models\User;
use App\Services\ModuleRegistry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class ModuleManagerDiscoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_lists_modules_found_on_disk_that_are_not_installed(): void
    {
        $installedAlias = 'disc-test-installed';
        Module::query()->create([
            'name' => 'Installed module',
            'alias' => $installedAlias,
            'version' => '1.0.0',
            'is_active' => true,
            'is_installed' => true,
        ]);

        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([
            ['name' => 'New module', 'alias' => 'disc-test-new', 'description' => 'A fresh module'],
            ['name' => 'Installed module', 'alias' => $installedAlias, 'description' => 'Already installed'],
        ]);
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->assertSee('Available extensions')
            ->assertSee('A fresh module')
            ->assertSeeHtml("installModule('disc-test-new')")
            ->assertDontSeeHtml("installModule('{$installedAlias}')");
    }

    public function test_installs_a_discovered_module(): void
    {
        $installed = new Module([
            'name' => 'Notes',
            'alias' => 'notes',
            'is_active' => false,
            'is_installed' => true,
        ]);

        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([]);
        $registry->shouldReceive('register')->once()->with('notes')->andReturn($installed);
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->call('installModule', 'notes')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? '') === 'success'
                && str_contains($params[0]['message'] ?? '', 'installed'));
    }

    public function test_rejects_an_invalid_alias(): void
    {
        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([]);
        $registry->shouldNotReceive('register');
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->call('installModule', '../bad')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? '') === 'error');
    }

    public function test_bulk_enables_selected_modules(): void
    {
        $first = Module::query()->create(['name' => 'One', 'alias' => 'bulk-one', 'version' => '1.0.0', 'is_installed' => true]);
        $second = Module::query()->create(['name' => 'Two', 'alias' => 'bulk-two', 'version' => '1.0.0', 'is_installed' => true]);

        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([]);
        $registry->shouldReceive('enable')->twice()->andReturnTrue();
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->set('selected', [$first->id, $second->id])
            ->call('bulkEnable')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? '') === 'success'
                && str_contains($params[0]['message'] ?? '', '2 module(s) enabled'))
            ->assertSet('selected', []);
    }

    public function test_bulk_disable_with_empty_selection_shows_error(): void
    {
        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([]);
        $registry->shouldNotReceive('disable');
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->call('bulkDisable')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? '') === 'error');
    }

    public function test_bulk_health_check_counts_results(): void
    {
        $first = Module::query()->create(['name' => 'One', 'alias' => 'health-one', 'version' => '1.0.0', 'is_installed' => true]);
        $second = Module::query()->create(['name' => 'Two', 'alias' => 'health-two', 'version' => '1.0.0', 'is_installed' => true]);

        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([]);
        $registry->shouldReceive('checkHealth')->twice()->andReturn(['status' => 'healthy']);
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->set('selected', [$first->id, $second->id])
            ->call('bulkHealthCheck')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? '') === 'success'
                && str_contains($params[0]['message'] ?? '', '2 healthy, 0 not healthy'));
    }

    public function test_shows_an_error_when_install_fails(): void
    {
        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([]);
        $registry->shouldReceive('register')->once()->with('notes')->andThrow(new \Exception('Module not found'));
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->call('installModule', 'notes')
            ->assertDispatched('notify', fn (string $name, array $params): bool => ($params[0]['type'] ?? '') === 'error'
                && ($params[0]['message'] ?? '') === 'Module not found');
    }
}
