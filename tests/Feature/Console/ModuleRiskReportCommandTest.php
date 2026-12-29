<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleRiskReportCommandTest extends TestCase
{
    public function test_reports_risks_per_group(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'pkg-a',
                'category' => 'cms',
                'key_id' => 'test-key',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => '',
                'signed_at' => '2020-01-01T00:00:00+00:00',
            ],
            [
                'slug' => 'pkg-b',
                'category' => 'cms',
                'key_id' => 'other-key',
                'content' => $content,
                'checksum' => '',
                'signature' => 'abc',
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-report', ['--path' => $path, '--group' => 'category']));
    }

    public function test_groups_by_publisher(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $entries = [
            ['slug' => 'pkg', 'publisher' => 'acme', 'content' => 'data'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-report', ['--path' => $path, '--group' => 'publisher']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:risk-report', ['--path' => $path]));
    }
}
