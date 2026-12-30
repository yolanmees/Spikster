<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleFilterByCommandTest extends TestCase
{
    public function test_counts_per_value(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
            ['slug' => 'pkg-b', 'category' => 'cms'],
            ['slug' => 'pkg-c', 'category' => 'tools'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:filter-by', ['--path' => $path, '--group' => 'category']));
    }

    public function test_fails_on_unknown_group(): void
    {
        $entries = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(1, Artisan::call('module:filter-by', ['--path' => $path, '--group' => 'nonexistent']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:filter-by', ['--path' => $path]));
    }
}
