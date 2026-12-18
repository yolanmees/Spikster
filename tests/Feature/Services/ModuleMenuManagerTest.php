<?php

namespace Tests\Feature\Services;

use App\Models\Module;
use App\Models\ModuleMenuItem;
use App\Services\ModuleMenuManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleMenuManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_one_row(): void
    {
        $module = Module::create([
            'alias' => 'test-module',
            'name' => 'Test Module',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        $manager = app(ModuleMenuManager::class);

        $item = $manager->registerMenuItem($module, [
            'title' => 'WordPress',
            'route_name' => 'modules.show',
            'icon' => 'heroicon-o-globe',
        ]);

        $this->assertNotNull($item);
        $this->assertEquals(1, ModuleMenuItem::where('module_id', $module->id)->where('title', 'WordPress')->count());
    }

    public function test_duplicate_registration_yields_one_row(): void
    {
        $module = Module::create([
            'alias' => 'test-module',
            'name' => 'Test Module',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        $manager = app(ModuleMenuManager::class);

        $manager->registerMenuItem($module, [
            'title' => 'WordPress',
            'route_name' => 'modules.show',
            'icon' => 'heroicon-o-globe',
        ]);

        $manager->registerMenuItem($module, [
            'title' => 'WordPress',
            'route_name' => 'modules.show',
            'icon' => 'heroicon-o-globe-alt',
        ]);

        $this->assertEquals(1, ModuleMenuItem::where('module_id', $module->id)->where('title', 'WordPress')->count());
    }
}
