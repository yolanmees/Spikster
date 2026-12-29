<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleChainCommandTest extends TestCase
{
    public function test_passes_full_chain(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $content = 'catalog data';
        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, $content);
        File::put($path.'.sha256', hash('sha256', $content));

        $signature = sodium_crypto_sign_detached($content, $secretKey);
        File::put($path.'.sig', base64_encode($signature));

        $this->assertSame(0, Artisan::call('module:chain', ['--path' => $path]));
    }

    public function test_fails_on_bad_signature(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $content = 'catalog data';
        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, $content);
        File::put($path.'.sig', base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES)));

        $this->assertSame(1, Artisan::call('module:chain', ['--path' => $path]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:chain', ['--path' => $path]));
    }
}
