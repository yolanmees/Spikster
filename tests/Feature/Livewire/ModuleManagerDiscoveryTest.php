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
        $registry = Mockery::mock(ModuleRegistry::class);
        $registry->shouldReceive('discover')->andReturn([
            ['name' => 'Notes', 'alias' => 'notes', 'description' => 'A small notes module'],
            ['name' => 'Greeter', 'alias' => 'greeter', 'description' => 'Another module on disk'],
            ['name' => 'Billing', 'alias' => 'billing', 'description' => 'A billing module'],
            ['name' => 'Notes', 'alias' => 'notes', 'description' => 'A small notes module'],
        ]);
        $this->app->instance(ModuleRegistry::class, $registry);

        Livewire::test(ModuleManager::class)
            ->assertSee('Available extensions')
            ->assertSee('A small notes module')
            ->assertSeeHtml("installModule('notes')")
            ->assertSeeHtml("installModule('greeter')")
            ->assertSeeHtml("installModule('billing')");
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
