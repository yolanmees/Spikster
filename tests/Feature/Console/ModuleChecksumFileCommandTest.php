<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleChecksumFileCommandTest extends TestCase
{
    public function test_computes_sha256_by_default(): void
    {
        $path = storage_path('app/test-checksum-file.json');

        File::put($path, '{"demo":true}');

        $this->assertSame(0, Artisan::call('module:checksum-file', ['--path' => $path]));

        @unlink($path);
    }

    public function test_supports_md5(): void
    {
        $path = storage_path('app/test-checksum-file-md5.json');

        File::put($path, '{"demo":true}');

        $this->assertSame(0, Artisan::call('module:checksum-file', ['--path' => $path, '--algo' => 'md5']));

        @unlink($path);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:checksum-file', ['--path' => storage_path('app/missing.json')]));
    }

    public function test_fails_for_unknown_algorithm(): void
    {
        $path = storage_path('app/test-checksum-file-algo.json');

        File::put($path, '{"demo":true}');

        $this->assertSame(1, Artisan::call('module:checksum-file', ['--path' => $path, '--algo' => 'sha1']));

        @unlink($path);
    }
}
