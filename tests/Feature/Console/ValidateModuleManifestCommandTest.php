<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ValidateModuleManifestCommandTest extends TestCase
{
    public function test_valid_manifest_command_succeeds(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'manifest');
        file_put_contents($path, json_encode([
            'package_name' => 'demo',
            'display_name' => 'Demo',
            'version' => '1.0.0',
            'author' => 'Spikster',
        ]));

        $this->assertSame(0, Artisan::call('module:validate-manifest', ['file' => $path]));

        unlink($path);
    }

    public function test_invalid_manifest_command_fails(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'manifest');
        file_put_contents($path, '{}');

        $this->assertSame(1, Artisan::call('module:validate-manifest', ['file' => $path]));

        unlink($path);
    }
}
