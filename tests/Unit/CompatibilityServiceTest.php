<?php

namespace Tests\Unit;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Services\CompatibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompatibilityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_package_without_requirements_is_compatible(): void
    {
        $package = new ModuleMarketplace([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'compatibility' => [],
        ]);

        $result = app(CompatibilityService::class)->check($package);

        $this->assertTrue($result['compatible']);
        $this->assertArrayHasKey('php_version', $result['checks']);
    }

    public function test_package_with_impossible_php_requirement_is_incompatible(): void
    {
        $package = new ModuleMarketplace([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'compatibility' => ['php' => '99.0'],
        ]);

        $result = app(CompatibilityService::class)->check($package);

        $this->assertFalse($result['compatible']);
        $this->assertFalse($result['checks']['php_version']['ok']);
    }

    public function test_installed_package_is_reported_as_conflict(): void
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
            'compatibility' => [],
        ]);

        $result = app(CompatibilityService::class)->check($package);

        $this->assertFalse($result['compatible']);
        $this->assertFalse($result['checks']['conflicts']['ok']);
    }
}
