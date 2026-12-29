<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSealCommandTest extends TestCase
{
    public function test_writes_sidecar_when_configured(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');
        putenv('SPIKSTER_STORE_SECRET_KEY='.$secretKey);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, 'catalog data');

        $out = $path.'.seal.json';

        $this->assertSame(0, Artisan::call('module:seal', ['--path' => $path, '--out' => $out]));
        $this->assertFileExists($out);

        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertSame('test-key', $data['key_id']);
        $this->assertArrayHasKey('sha256', $data);
        $this->assertArrayHasKey('signature', $data);
    }

    public function test_fails_without_secret_key(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');
        putenv('SPIKSTER_STORE_SECRET_KEY=');

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, 'catalog data');

        $this->assertSame(1, Artisan::call('module:seal', ['--path' => $path]));
    }

    public function test_fails_when_catalog_missing(): void
    {
        putenv('SPIKSTER_STORE_PUBLIC_KEY='.base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())));
        putenv('SPIKSTER_STORE_KEY_ID=test-key');
        putenv('SPIKSTER_STORE_SECRET_KEY='.base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));

        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:seal', ['--path' => $path]));
    }
}
