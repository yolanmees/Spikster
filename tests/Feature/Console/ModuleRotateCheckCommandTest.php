<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleRotateCheckCommandTest extends TestCase
{
    public function test_passes_for_current_key(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $signature = sodium_crypto_sign_detached($content, $secretKey);
        $sigJson = json_encode(['key_id' => 'test-key', 'signature' => base64_encode($signature)]);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, $content);
        File::put($sigPath, $sigJson);

        $this->assertSame(0, Artisan::call('module:rotate-check', ['--path' => $path, '--sig' => $sigPath]));
    }

    public function test_fails_for_unknown_key_id(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = sodium_crypto_sign_secretkey($keyPair);

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $signature = sodium_crypto_sign_detached($content, $secretKey);
        $sigJson = json_encode(['key_id' => 'old-key', 'signature' => base64_encode($signature)]);

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, $content);
        File::put($sigPath, $sigJson);

        $this->assertSame(1, Artisan::call('module:rotate-check', ['--path' => $path, '--sig' => $sigPath]));
    }

    public function test_fails_for_bad_signature(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $content = 'catalog data';
        $badSig = base64_encode(str_repeat("\x00", SODIUM_CRYPTO_SIGN_BYTES));

        $path = tempnam(sys_get_temp_dir(), 'cat');
        $sigPath = $path.'.sig';
        File::put($path, $content);
        File::put($sigPath, json_encode(['key_id' => 'test-key', 'signature' => $badSig]));

        $this->assertSame(1, Artisan::call('module:rotate-check', ['--path' => $path, '--sig' => $sigPath]));
    }
}
