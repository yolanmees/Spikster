<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleRiskListCommandTest extends TestCase
{
    public function test_lists_risky_entries(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'z-pkg',
                'key_id' => 'test-key',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => '',
            ],
            [
                'slug' => 'a-pkg',
                'key_id' => 'other-key',
                'content' => $content,
                'checksum' => '',
                'signature' => 'abc',
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-list', ['--path' => $path]));
    }

    public function test_respects_limit(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $entries = [];

        for ($i = 0; $i < 5; $i++) {
            $entries[] = [
                'slug' => 'pkg-'.$i,
                'key_id' => 'other-key',
                'content' => $content,
                'checksum' => '',
                'signature' => '',
            ];
        }

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-list', ['--path' => $path, '--limit' => 2]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:risk-list', ['--path' => $path]));
    }
}
