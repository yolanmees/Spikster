<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleResealCommandTest extends TestCase
{
    public function test_reports_missing_seal_without_write(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, 'catalog data');

        $sealPath = $path.'.seal.json';

        $this->assertSame(0, Artisan::call('module:reseal', ['--path' => $path, '--seal' => $sealPath]));
    }

    public function test_writes_fresh_seal_with_write(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');
        putenv('SPIKSTER_STORE_SECRET_KEY='.$secretKey);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        File::put($path, 'catalog data');

        $sealPath = $path.'.seal.json';

        $this->assertSame(0, Artisan::call('module:reseal', ['--path' => $path, '--seal' => $sealPath, '--write' => true]));
        $this->assertFileExists($sealPath);
    }

    public function test_fails_when_catalog_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:reseal', ['--path' => $path]));
    }
}
