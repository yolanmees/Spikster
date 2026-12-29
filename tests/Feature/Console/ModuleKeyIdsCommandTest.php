<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleKeyIdsCommandTest extends TestCase
{
    public function test_shows_key_ids_when_configured(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $this->assertSame(0, Artisan::call('module:key-ids'));
    }

    public function test_fails_without_public_key(): void
    {
        putenv('SPIKSTER_STORE_PUBLIC_KEY=');
        putenv('SPIKSTER_STORE_KEY_ID=test-key');

        $this->assertSame(1, Artisan::call('module:key-ids'));
    }

    public function test_fails_without_key_id(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        putenv('SPIKSTER_STORE_PUBLIC_KEY='.$publicKey);
        putenv('SPIKSTER_STORE_KEY_ID=');

        $this->assertSame(1, Artisan::call('module:key-ids'));
    }
}
