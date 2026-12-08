<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\PasskeyService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

class PasskeyServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $rpId = 'panel.example.com';

    private string $origin = 'https://panel.example.com';

    private PasskeyService $service;

    /**
     * Fixed test keys. They are public test data, never used by a real credential.
     */
    private const KEY_A = "-----BEGIN EC PRIVATE KEY-----\nMHcCAQEEIFrEK0OaAdOG+CYG8SybXG7T/MotsD8r9cAMJkup3hIdoAoGCCqGSM49\nAwEHoUQDQgAEGM35TFkoo/11MX6d/oF4NTdBaWU0qtIxGX05CaT20vZKXmGWK/8V\nBs/eE8RmFf9tVzTNYxHGJ30o1mv60QTZtA==\n-----END EC PRIVATE KEY-----\n";

    private const KEY_B = "-----BEGIN EC PRIVATE KEY-----\nMHcCAQEEIATFWydklqcJe6WQI7DgiGgFNpkJJAStetunWhaueTAvoAoGCCqGSM49\nAwEHoUQDQgAE/L7hcF68p3toyuWisXhv2dLXE1dphECL/biQWWpR3/fi0mqCD+hP\nc2k70jwyiG4EuSGEh+eiWo6CTYnoWudHQg==\n-----END EC PRIVATE KEY-----\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.url', 'https://panel.example.com');
        $this->service = new PasskeyService;
    }

    public function test_registers_an_es256_credential_and_stores_the_public_key(): void
    {
        $user = User::factory()->create();
        $session = Mockery::mock(Session::class);
        $session->shouldReceive('put')->once();
        $options = $this->service->registrationOptions($user, $session);
        $challenge = $options['publicKey']['challenge'];

        [$privateKey, $details] = $this->newKeyPair();
        $credentialId = random_bytes(32);
        $cose = coseKey($details['ec']['x'], $details['ec']['y']);

        $clientData = $this->clientData('webauthn.create', $challenge);
        $authData = hash('sha256', $this->rpId, true)."\x41".pack('N', 0)
            .str_repeat("\x00", 16).pack('n', strlen($credentialId)).$credentialId.$cose;

        $session->shouldReceive('pull')->once()->with('passkey.register.challenge', '')->andReturn($challenge);

        $passkey = $this->service->register([
            'clientDataJSON' => $this->encode($clientData),
            'authenticatorData' => $this->encode($authData),
        ], $user, $session, 'My key');

        $this->assertSame('My key', $passkey->name);
        $this->assertSame($this->encode($credentialId), $passkey->credential_id);
        $this->assertStringContainsString('BEGIN PUBLIC KEY', $passkey->public_key);
        $this->assertSame(1, $user->passkeys()->count());
    }

    public function test_logs_in_with_a_signed_assertion_and_updates_the_sign_count(): void
    {
        $user = User::factory()->create();
        [$credentialId, $key] = $this->newCredential($user);

        $session = Mockery::mock(Session::class);
        $challenge = $this->encode(random_bytes(32));
        $session->shouldReceive('pull')->once()->with('passkey.login.challenge', '')->andReturn($challenge);

        $found = $this->service->login(
            $this->assertion($credentialId, $key, $challenge, 5),
            $session
        );

        $this->assertSame($user->id, $found->id);
        $this->assertSame(5, $user->passkeys()->first()->fresh()->sign_count);
        $this->assertNotNull($user->passkeys()->first()->fresh()->last_used_at);
    }

    public function test_rejects_an_assertion_with_a_wrong_challenge(): void
    {
        $user = User::factory()->create();
        [$credentialId, $key] = $this->newCredential($user);

        $session = Mockery::mock(Session::class);
        $session->shouldReceive('pull')->once()->andReturn($this->encode('the-right-challenge'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The challenge does not match.');

        $this->service->login($this->assertion($credentialId, $key, $this->encode('a-different-challenge')), $session);
    }

    public function test_rejects_an_assertion_signed_by_a_different_key(): void
    {
        $user = User::factory()->create();
        [$credentialId] = $this->newCredential($user);
        [$otherPrivateKey] = $this->newKeyPair(true);
        $otherKey = openssl_pkey_get_private($otherPrivateKey);

        $session = Mockery::mock(Session::class);
        $session->shouldReceive('pull')->once()->andReturn($this->encode('challenge'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The passkey signature is not valid.');

        $this->service->login($this->assertion($credentialId, $otherKey, $this->encode('challenge')), $session);
    }

    public function test_rejects_a_replayed_sign_count(): void
    {
        $user = User::factory()->create();
        [$credentialId, $key] = $this->newCredential($user);
        $user->passkeys()->first()->update(['sign_count' => 7]);

        $session = Mockery::mock(Session::class);
        $session->shouldReceive('pull')->once()->andReturn($this->encode('challenge'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The passkey was already used on another device.');

        $this->service->login($this->assertion($credentialId, $key, $this->encode('challenge'), 7), $session);
    }

    /**
     * @return array{string, \OpenSSLAsymmetricKey}
     */
    private function newCredential(User $user): array
    {
        [$privateKey, $details] = $this->newKeyPair();
        $key = openssl_pkey_get_private($privateKey);
        $credentialId = 'credential-'.random_int(1, 1000000);
        $user->passkeys()->create([
            'credential_id' => $credentialId,
            'public_key' => pemFromCose($details['ec']['x'], $details['ec']['y']),
            'name' => 'Key',
        ]);

        return [$credentialId, $key];
    }

    /**
     * Use a fixed ES256 key pair. No CLI call and no random key material.
     *
     * @return array{string, array<string, mixed>}
     */
    private function newKeyPair(bool $other = false): array
    {
        $privateKey = $other ? self::KEY_B : self::KEY_A;
        $details = openssl_pkey_get_details(openssl_pkey_get_private($privateKey));

        return [$privateKey, $details];
    }

    /**
     * @return array<string, string>
     */
    private function assertion(string $credentialId, $key, string $challenge, int $count = 1): array
    {
        $clientData = $this->clientData('webauthn.get', $challenge);
        $authData = hash('sha256', $this->rpId, true)."\x01".pack('N', $count);
        $signature = '';
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $key, OPENSSL_ALGO_SHA256);

        return [
            'id' => $credentialId,
            'clientDataJSON' => $this->encode($clientData),
            'authenticatorData' => $this->encode($authData),
            'signature' => $this->encode($signature),
        ];
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode([
            'type' => $type,
            'challenge' => $challenge,
            'origin' => $this->origin,
        ], JSON_THROW_ON_ERROR);
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

/**
 * Build a CBOR encoded ES256 COSE key.
 */
function coseKey(string $x, string $y): string
{
    return "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20".$x."\x22\x58\x20".$y;
}

/**
 * Build a PEM public key from COSE coordinates.
 */
function pemFromCose(string $x, string $y): string
{
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200')."\x04".$x.$y;

    return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
}
