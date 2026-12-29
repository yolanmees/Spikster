<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleResealAllCommandTest extends TestCase
{
    public function test_reports_without_write(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a.catalog', 'catalog data');
        File::put($dir.'/a.seal.json', json_encode(['sha256' => 'wrong', 'key_id' => 'test-key']));

        $this->assertSame(0, Artisan::call('module:reseal-all', ['--path' => $dir]));
    }

    public function test_writes_with_write_flag(): void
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
        File::put($dir.'/a.seal.json', json_encode(['sha256' => 'wrong', 'key_id' => 'test-key']));

        $this->assertSame(0, Artisan::call('module:reseal-all', ['--path' => $dir, '--write' => true]));

        $seal = json_decode(File::get($dir.'/a.seal.json'), true);
        $this->assertSame(hash('sha256', 'catalog data'), $seal['sha256']);
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:reseal-all', ['--path' => $dir]));
    }
}
