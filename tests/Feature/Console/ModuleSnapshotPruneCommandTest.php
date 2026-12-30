<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSnapshotPruneCommandTest extends TestCase
{
    public function test_reports_without_write(): void
    {
        $dir = sys_get_temp_dir().'/snaps-'.uniqid();
        File::makeDirectory($dir);

        for ($i = 0; $i < 3; $i++) {
            File::put($dir.'/snap-'.$i.'.json', json_encode([]));
            touch($dir.'/snap-'.$i.'.json', time() + $i);
        }

        $this->assertSame(0, Artisan::call('module:snapshot-prune', ['--path' => $dir, '--keep' => 1]));
    }

    public function test_deletes_with_write(): void
    {
        $dir = sys_get_temp_dir().'/snaps-'.uniqid();
        File::makeDirectory($dir);

        for ($i = 0; $i < 3; $i++) {
            File::put($dir.'/snap-'.$i.'.json', json_encode([]));
            touch($dir.'/snap-'.$i.'.json', time() + $i);
        }

        $this->assertSame(0, Artisan::call('module:snapshot-prune', ['--path' => $dir, '--keep' => 1, '--write' => true]));

        $remaining = File::files($dir);
        $this->assertCount(1, $remaining);
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:snapshot-prune', ['--path' => $dir]));
    }
}
