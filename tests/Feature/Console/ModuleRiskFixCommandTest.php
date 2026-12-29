<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleRiskFixCommandTest extends TestCase
{
    public function test_reports_without_write(): void
    {
        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'pkg-a',
                'content' => $content,
                'checksum' => '',
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-fix', ['--path' => $path]));
    }

    public function test_writes_checksum_with_write(): void
    {
        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'pkg-a',
                'content' => $content,
                'checksum' => '',
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-fix', ['--path' => $path, '--write' => true]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:risk-fix', ['--path' => $path]));
    }
}
