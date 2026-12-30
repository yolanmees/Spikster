<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSealRestoreCommandTest extends TestCase
{
    public function test_reports_missing_without_write(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a.catalog', 'catalog data');

        $this->assertSame(0, Artisan::call('module:seal-restore', ['--path' => $dir]));
        $this->assertFileDoesNotExist($dir.'/a.catalog.seal.json');
    }

    public function test_creates_seal_with_write(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');
        putenv('SPIKSTER_STORE_SECRET_KEY='.$secretKey);

        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a.catalog', 'catalog data');

        $this->assertSame(0, Artisan::call('module:seal-restore', ['--path' => $dir, '--write' => true]));
        $this->assertFileExists($dir.'/a.catalog.seal.json');
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:seal-restore', ['--path' => $dir]));
    }
}
