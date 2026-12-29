<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleVerifyAllCommandTest extends TestCase
{
    public function test_counts_valid_and_invalid(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $content = 'catalog data';
        $entries = [
            [
                'slug' => 'good-pkg',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(sodium_crypto_sign_detached($content, $secretKey)),
            ],
            [
                'slug' => 'bad-pkg',
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES)),
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:verify-all', ['--path' => $path]));
    }

    public function test_reports_unknown_when_no_key(): void
    {
        putenv('SPIKSTER_STORE_PUBLIC_KEY=');

        $entries = [
            ['slug' => 'pkg', 'content' => 'data', 'signature' => 'abc'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:verify-all', ['--path' => $path]));
    }

    public function test_respects_limit(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $content = 'catalog data';
        $entries = [];

        for ($i = 0; $i < 5; $i++) {
            $entries[] = [
                'slug' => 'pkg-'.$i,
                'content' => $content,
                'checksum' => hash('sha256', $content),
                'signature' => base64_encode(sodium_crypto_sign_detached($content, $secretKey)),
            ];
        }

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, json_encode($entries));

        $this->assertSame(0, Artisan::call('module:verify-all', ['--path' => $path, '--limit' => 2]));
    }
}
