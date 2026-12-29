<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSignaturesCheckCommandTest extends TestCase
{
    public function test_counts_valid_and_invalid(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $dir = sys_get_temp_dir().'/sigs-'.uniqid();
        File::makeDirectory($dir);

        $content = 'catalog data';
        File::put($dir.'/a.catalog', $content);
        $sig = base64_encode(sodium_crypto_sign_detached($content, $secretKey));
        File::put($dir.'/a.sig', $sig);

        File::put($dir.'/b.catalog', $content);
        File::put($dir.'/b.sig', base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES)));

        $this->assertSame(0, Artisan::call('module:signatures-check', ['--path' => $dir]));
    }

    public function test_reports_unverifiable_when_no_catalog(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $dir = sys_get_temp_dir().'/sigs-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/orphan.sig', base64_encode(str_repeat("\x01", SODIUM_CRYPTO_SIGN_BYTES)));

        $this->assertSame(0, Artisan::call('module:signatures-check', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:signatures-check', ['--path' => $dir]));
    }
}
