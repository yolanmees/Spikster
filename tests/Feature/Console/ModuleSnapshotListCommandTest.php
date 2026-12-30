<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSnapshotListCommandTest extends TestCase
{
    public function test_lists_snapshot_files(): void
    {
        $dir = sys_get_temp_dir().'/snaps-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a.json', json_encode([['file' => 'a.seal.json']]));
        File::put($dir.'/b.json', json_encode([]));

        $this->assertSame(0, Artisan::call('module:snapshot-list', ['--path' => $dir]));
    }

    public function test_reports_empty_directory(): void
    {
        $dir = sys_get_temp_dir().'/snaps-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(0, Artisan::call('module:snapshot-list', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:snapshot-list', ['--path' => $dir]));
    }
}
