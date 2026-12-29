<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleKeyAgeCommandTest extends TestCase
{
    public function test_shows_age_when_date_present(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $sigJson = json_encode([
            'key_id' => 'test-key',
            'signed_at' => '2026-01-01T00:00:00+00:00',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, 'catalog data');
        File::put($sigPath, $sigJson);

        $this->assertSame(0, Artisan::call('module:key-age', ['--path' => $path, '--sig' => $sigPath]));
    }

    public function test_reports_unknown_when_no_date(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $sigJson = json_encode(['key_id' => 'test-key']);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, 'catalog data');
        File::put($sigPath, $sigJson);

        $this->assertSame(0, Artisan::call('module:key-age', ['--path' => $path, '--sig' => $sigPath]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $path = '/tmp/does-not-exist-'.uniqid();
        $sigPath = $path.'.sig';

        $this->assertSame(1, Artisan::call('module:key-age', ['--path' => $path, '--sig' => $sigPath]));
    }
}
