<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleRiskVerifyCommandTest extends TestCase
{
    public function test_counts_clean_and_risky(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'good',
                'category' => 'cms',
                'key_id' => 'test-key',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(sodium_crypto_sign_detached($content, $secretKey)),
            ],
            [
                'slug' => 'bad',
                'category' => 'cms',
                'key_id' => 'test-key',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES)),
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-verify', ['--path' => $path, '--group' => 'category']));
    }

    public function test_reports_unknown_when_no_key(): void
    {
        putenv('SPIKSTER_STORE_PUBLIC_KEY=');

        $entries = [
            ['slug' => 'pkg', 'category' => 'cms', 'content' => 'data'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:risk-verify', ['--path' => $path, '--group' => 'category']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:risk-verify', ['--path' => $path]));
    }
}
