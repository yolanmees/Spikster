<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldPruneCommandTest extends TestCase
{
    public function test_prunes_orphan_backups(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/orphan-manifest.json.bak', 'backup');
        File::put($dir.'/kept-manifest.json', json_encode(['package_name' => 'kept']));
        File::put($dir.'/kept-manifest.json.bak', 'backup');

        $this->assertSame(0, Artisan::call('module:scaffold-prune', ['--path' => $dir]));

        $this->assertFileDoesNotExist($dir.'/orphan-manifest.json.bak');
        $this->assertFileExists($dir.'/kept-manifest.json.bak');
    }

    public function test_dry_run_does_not_delete(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/orphan-manifest.json.bak', 'backup');

        $this->assertSame(0, Artisan::call('module:scaffold-prune', [
            '--path' => $dir,
            '--dry-run' => true,
        ]));

        $this->assertFileExists($dir.'/orphan-manifest.json.bak');
    }

    public function test_fails_when_directory_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-prune', ['--path' => $path]));
    }
}
