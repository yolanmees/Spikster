<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleUnsealCommandTest extends TestCase
{
    public function test_passes_for_valid_seal(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, $content);

        $seal = [
            'sha256' => hash('sha256', $content),
            'key_id' => 'test-key',
            'signature' => base64_encode(sodium_crypto_sign_detached($content, $secretKey)),
        ];
        $sealPath = $path.'.seal.json';
        File::put($sealPath, json_encode($seal));

        $this->assertSame(0, Artisan::call('module:unseal', ['--path' => $path, '--seal' => $sealPath]));
    }

    public function test_fails_on_sha_mismatch(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, $content);

        $seal = [
            'sha256' => hash('sha256', 'other data'),
            'key_id' => 'test-key',
            'signature' => base64_encode(sodium_crypto_sign_detached($content, $secretKey)),
        ];
        $sealPath = $path.'.seal.json';
        File::put($sealPath, json_encode($seal));

        $this->assertSame(1, Artisan::call('module:unseal', ['--path' => $path, '--seal' => $sealPath]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $sealPath = $path.'.seal.json';

        $this->assertSame(1, Artisan::call('module:unseal', ['--path' => $path, '--seal' => $sealPath]));
    }
}
