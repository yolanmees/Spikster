<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSignFileCommandTest extends TestCase
{
    public function test_creates_signature_file(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));

        putenv('SPIKSTER_SIGNING_SECRET_KEY='.$secretKey);

        $path = storage_path('app/test-sign-file.json');
        $sigPath = storage_path('app/test-sign-file.json.sig');

        File::put($path, '{"demo":true}');

        $this->assertSame(0, Artisan::call('module:sign-file', ['--path' => $path]));

        $this->assertFileExists($sigPath);

        @unlink($path);
        @unlink($sigPath);
    }

    public function test_supports_custom_output_path(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));

        putenv('SPIKSTER_SIGNING_SECRET_KEY='.$secretKey);

        $path = storage_path('app/test-sign-file-2.json');
        $sigPath = storage_path('app/custom.sig');

        File::put($path, '{"demo":true}');

        $this->assertSame(0, Artisan::call('module:sign-file', ['--path' => $path, '--out' => $sigPath]));

        $this->assertFileExists($sigPath);

        @unlink($path);
        @unlink($sigPath);
    }

    public function test_fails_for_missing_file(): void
    {
        $this->assertSame(1, Artisan::call('module:sign-file', ['--path' => storage_path('app/missing.json')]));
    }

    public function test_fails_without_signing_key(): void
    {
        putenv('SPIKSTER_SIGNING_SECRET_KEY=');

        $path = storage_path('app/test-sign-file-3.json');

        File::put($path, '{"demo":true}');

        $this->assertSame(1, Artisan::call('module:sign-file', ['--path' => $path]));

        @unlink($path);
    }
}
