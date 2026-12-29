<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleTrustCommandTest extends TestCase
{
    public function test_runs_for_package_with_manifest(): void
    {
        $dir = sys_get_temp_dir().'/pkg-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/module.json', json_encode([
            'key_id' => 'test-key',
            'checksum' => hash('sha256', 'hello'),
        ]));

        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $this->assertSame(0, Artisan::call('module:trust', ['package' => $dir]));
    }

    public function test_fails_for_missing_package(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:trust', ['package' => $path]));
    }

    public function test_runs_for_file_package(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pkg');
        File::put($path, 'hello');

        $this->assertSame(0, Artisan::call('module:trust', ['package' => $path]));
    }
}
