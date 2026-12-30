<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleFilterCheckCommandTest extends TestCase
{
    public function test_validates_known_group_and_value(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
            ['slug' => 'pkg-b', 'category' => 'tools'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:filter-check', ['--path' => $path, '--group' => 'category', '--value' => 'cms']));
    }

    public function test_fails_on_unknown_group(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(1, Artisan::call('module:filter-check', ['--path' => $path, '--group' => 'nonexistent', '--value' => 'cms']));
    }

    public function test_fails_on_unknown_value(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(1, Artisan::call('module:filter-check', ['--path' => $path, '--group' => 'category', '--value' => 'nonexistent']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:filter-check', ['--path' => $path]));
    }
}
