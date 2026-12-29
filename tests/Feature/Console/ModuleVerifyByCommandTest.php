<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleVerifyByCommandTest extends TestCase
{
    public function test_groups_by_category(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'pkg-a',
                'category' => 'cms',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(sodium_crypto_sign_detached($content, $secretKey)),
            ],
            [
                'slug' => 'pkg-b',
                'category' => 'cms',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES)),
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:verify-by', ['--path' => $path, '--group' => 'category']));
    }

    public function test_groups_by_publisher(): void
    {
        putenv('SPIKSTER_STORE_PUBLIC_KEY=');

        $entries = [
            ['slug' => 'pkg-a', 'publisher' => 'acme', 'content' => 'data'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:verify-by', ['--path' => $path, '--group' => 'publisher']));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:verify-by', ['--path' => $path]));
    }
}
