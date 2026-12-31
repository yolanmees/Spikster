<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleScaffoldDuplicateCommandTest extends TestCase
{
    public function test_duplicates_manifest(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $path = $dir.'/old-manifest.json';
        File::put($path, json_encode(['package_name' => 'old', 'slug' => 'old']));

        $this->assertSame(0, Artisan::call('module:scaffold-duplicate', [
            'name' => 'New Name',
            '--path' => $path,
        ]));

        $this->assertFileExists($path);

        $newPath = $dir.'/new-name-manifest.json';
        $this->assertFileExists($newPath);

        $data = json_decode(File::get($newPath), true);
        $this->assertSame('new-name', $data['package_name']);
        $this->assertSame('new-name', $data['slug']);
    }

    public function test_refuses_existing_target(): void
    {
        $dir = sys_get_temp_dir().'/scaffolds-'.uniqid();
        File::makeDirectory($dir);

        $path = $dir.'/old-manifest.json';
        File::put($path, json_encode(['package_name' => 'old']));
        File::put($dir.'/new-name-manifest.json', json_encode(['package_name' => 'new-name']));

        $this->assertSame(1, Artisan::call('module:scaffold-duplicate', [
            'name' => 'New Name',
            '--path' => $path,
        ]));
    }

    public function test_fails_when_file_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:scaffold-duplicate', [
            'name' => 'New Name',
            '--path' => $path,
        ]));
    }
}
