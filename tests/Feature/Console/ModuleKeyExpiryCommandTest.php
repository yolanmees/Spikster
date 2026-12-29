<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleKeyExpiryCommandTest extends TestCase
{
    public function test_reports_expired_signature(): void
    {
        $sigJson = json_encode([
            'key_id' => 'old-key',
            'signed_at' => '2020-01-01T00:00:00+00:00',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, 'catalog data');
        File::put($sigPath, $sigJson);

        $this->assertSame(0, Artisan::call('module:key-expiry', ['--days' => 90, '--sig' => $sigPath]));
    }

    public function test_reports_unknown_age_when_no_date(): void
    {
        $sigJson = json_encode(['key_id' => 'test-key']);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, 'catalog data');
        File::put($sigPath, $sigJson);

        $this->assertSame(0, Artisan::call('module:key-expiry', ['--days' => 90, '--sig' => $sigPath]));
    }

    public function test_fails_when_sig_missing(): void
    {
        $sigPath = '/tmp/does-not-exist-'.uniqid().'.sig';

        $this->assertSame(1, Artisan::call('module:key-expiry', ['--days' => 90, '--sig' => $sigPath]));
    }
}
