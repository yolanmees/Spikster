<?php

namespace Tests\Unit;

use App\Models\Module;
use App\Models\ModuleDependency;
use App\Models\ModuleMarketplace;
use App\Services\ModuleConflictService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleConflictServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_installed_package_is_a_conflict(): void
    {
        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        $package = new ModuleMarketplace([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'version' => '1.0.0',
        ]);

        $result = app(ModuleConflictService::class)->check($package);

        $this->assertTrue($result['has_conflicts']);
        $this->assertSame('installed', $result['conflicts'][0]['type']);
    }

    public function test_dependency_version_conflict_is_reported(): void
    {
        $module = Module::create([
            'name' => 'Consumer',
            'alias' => 'consumer',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        ModuleDependency::create([
            'module_id' => $module->id,
            'required_package' => 'demo',
            'required_version' => '2.0.0',
            'dependency_type' => 'package',
        ]);

        $package = new ModuleMarketplace([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'version' => '1.0.0',
        ]);

        $result = app(ModuleConflictService::class)->check($package);

        $this->assertTrue($result['has_conflicts']);
        $this->assertSame('dependency', $result['conflicts'][0]['type']);
    }
}
