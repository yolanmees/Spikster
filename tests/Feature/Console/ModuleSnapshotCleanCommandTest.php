<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSnapshotCleanCommandTest extends TestCase
{
    public function test_reports_without_write(): void
    {
        $dir = sys_get_temp_dir().'/snaps-'.uniqid();
        File::makeDirectory($dir);

        $old = $dir.'/old.json';
        $new = $dir.'/new.json';
        File::put($old, json_encode([]));
        File::put($new, json_encode([]));
        touch($old, time() - (100 * 86400));
        touch($new, time());

        $this->assertSame(0, Artisan::call('module:snapshot-clean', ['--path' => $dir, '--days' => 30]));
        $this->assertFileExists($old);
    }

    public function test_deletes_with_write(): void
    {
        $dir = sys_get_temp_dir().'/snaps-'.uniqid();
        File::makeDirectory($dir);

        $old = $dir.'/old.json';
        $new = $dir.'/new.json';
        File::put($old, json_encode([]));
        File::put($new, json_encode([]));
        touch($old, time() - (100 * 86400));
        touch($new, time());

        $this->assertSame(0, Artisan::call('module:snapshot-clean', ['--path' => $dir, '--days' => 30, '--write' => true]));
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($new);
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:snapshot-clean', ['--path' => $dir]));
    }
}
