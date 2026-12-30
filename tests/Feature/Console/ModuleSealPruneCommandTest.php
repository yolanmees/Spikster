<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSealPruneCommandTest extends TestCase
{
    public function test_reports_orphans_without_write(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/orphan.seal.json', json_encode(['sha256' => 'abc', 'key_id' => 'k']));
        File::put($dir.'/ok.catalog', 'data');
        File::put($dir.'/ok.seal.json', json_encode(['sha256' => 'def', 'key_id' => 'k']));

        $this->assertSame(0, Artisan::call('module:seal-prune', ['--path' => $dir]));
        $this->assertFileExists($dir.'/orphan.seal.json');
    }

    public function test_deletes_orphans_with_write(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/orphan.seal.json', json_encode(['sha256' => 'abc', 'key_id' => 'k']));
        File::put($dir.'/ok.catalog', 'data');
        File::put($dir.'/ok.seal.json', json_encode(['sha256' => 'def', 'key_id' => 'k']));

        $this->assertSame(0, Artisan::call('module:seal-prune', ['--path' => $dir, '--write' => true]));
        $this->assertFileDoesNotExist($dir.'/orphan.seal.json');
        $this->assertFileExists($dir.'/ok.seal.json');
        $this->assertFileExists($dir.'/ok.catalog');
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:seal-prune', ['--path' => $dir]));
    }
}
