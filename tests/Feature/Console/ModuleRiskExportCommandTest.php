<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleRiskExportCommandTest extends TestCase
{
    public function test_exports_json_to_file(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'pkg-a',
                'category' => 'cms',
                'key_id' => 'other-key',
                'content' => $content,
                'checksum' => '',
                'signature' => '',
            ],
        ];

        $input = tempnam(sys_get_temp_dir(), 'cat');
        File::put($input, json_encode($entries));

        $out = tempnam(sys_get_temp_dir(), 'out');

        $this->assertSame(0, Artisan::call('module:risk-export', [
            '--input' => $input,
            '--path' => $out,
            '--format' => 'json',
        ]));

        $this->assertFileExists($out);
        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertCount(1, $data);
    }

    public function test_exports_csv_to_stdout(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'pkg-a',
                'category' => 'cms',
                'key_id' => 'other-key',
                'content' => $content,
                'checksum' => '',
                'signature' => '',
            ],
        ];

        $input = tempnam(sys_get_temp_dir(), 'cat');
        File::put($input, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-export', [
            '--input' => $input,
            '--format' => 'csv',
        ]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $input = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:risk-export', ['--input' => $input]));
    }
}
