<?php

namespace Tests\Unit;

use App\Services\ModuleManifestValidator;
use Tests\TestCase;

class ModuleManifestValidatorTest extends TestCase
{
    public function test_valid_manifest_passes(): void
    {
        $result = app(ModuleManifestValidator::class)->validate([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'version' => '1.2.3',
            'author' => 'Spikster',
            'category' => 'tools',
            'license_type' => 'free',
            'compatibility' => ['php' => '8.2'],
        ]);

        $this->assertTrue($result['valid']);
        $this->assertSame([], $result['errors']);
    }

    public function test_missing_required_fields_fail(): void
    {
        $result = app(ModuleManifestValidator::class)->validate([]);

        $this->assertFalse($result['valid']);
        $this->assertNotEmpty($result['errors']);
    }

    public function test_invalid_version_fails(): void
    {
        $result = app(ModuleManifestValidator::class)->validate([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'version' => 'not-semver',
            'author' => 'Spikster',
            'category' => 'tools',
        ]);

        $this->assertFalse($result['valid']);
    }
}
