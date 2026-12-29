<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleVerifyFileCommandTest extends TestCase
{
    public function test_verifies_valid_signature(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $path = storage_path('app/test-verify-file.json');
        $sigPath = storage_path('app/test-verify-file.json.sig');

        File::put($path, '{"demo":true}');
        File::put($sigPath, base64_encode(sodium_crypto_sign_detached(File::get($path), $secretKey)));

        $this->assertSame(0, Artisan::call('module:verify-file', ['--path' => $path]));

        @unlink($path);
        @unlink($sigPath);
    }

    public function test_reports_invalid_signature(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);

        $path = storage_path('app/test-verify-file-2.json');
        $sigPath = storage_path('app/test-verify-file-2.json.sig');

        File::put($path, '{"demo":true}');
        File::put($sigPath, base64_encode(str_repeat("\0", SODIUM_CRYPTO_SIGN_BYTES)));

        $this->assertSame(0, Artisan::call('module:verify-file', ['--path' => $path]));

        @unlink($path);
        @unlink($sigPath);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:verify-file', ['--path' => storage_path('app/missing.json')]));
    }

    public function test_fails_without_public_key(): void
    {
        putenv('SPIKSTER_STORE_PUBLIC_KEY=');

        $path = storage_path('app/test-verify-file-3.json');

        File::put($path, '{"demo":true}');

        $this->assertSame(1, Artisan::call('module:verify-file', ['--path' => $path]));

        @unlink($path);
    }
}
