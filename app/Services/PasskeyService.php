<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserPasskey;
use Illuminate\Contracts\Session\Session;
use InvalidArgumentException;

/**
 * WebAuthn passkeys using ES256 credentials and no attestation.
 *
 * The service keeps all WebAuthn rules in one place. Challenges live in the
 * session and are removed when used, so each response can be used only once.
 */
class PasskeyService
{
    private const REGISTER_CHALLENGE = 'passkey.register.challenge';

    private const LOGIN_CHALLENGE = 'passkey.login.challenge';

    private string $rpId;

    private string $origin;

    public function __construct()
    {
        $url = parse_url((string) config('app.url'));
        $this->rpId = (string) ($url['host'] ?? 'localhost');
        $port = isset($url['port']) ? ':'.$url['port'] : '';
        $scheme = ($url['scheme'] ?? 'http').'://';
        $this->origin = $scheme.$this->rpId.$port;
    }

    /**
     * @return array<string, mixed>
     */
    public function registrationOptions(User $user, Session $session): array
    {
        $challenge = $this->encode(random_bytes(32));
        $session->put(self::REGISTER_CHALLENGE, $challenge);

        return [
            'publicKey' => [
                'challenge' => $challenge,
                'rp' => [
                    'name' => (string) config('app.name'),
                    'id' => $this->rpId,
                ],
                'user' => [
                    'id' => $this->encode(random_bytes(32)),
                    'name' => $user->email,
                    'displayName' => $user->name,
                ],
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7],
                ],
                'timeout' => 60000,
                'attestation' => 'none',
                'authenticatorSelection' => [
                    'authenticatorAttachment' => 'platform',
                    'userVerification' => 'preferred',
                    'residentKey' => 'preferred',
                ],
                'excludeCredentials' => $user->passkeys->map(fn (UserPasskey $passkey) => [
                    'type' => 'public-key',
                    'id' => $passkey->credential_id,
                ])->all(),
            ],
        ];
    }

    /**
     * Verify a registration response and store the new credential.
     *
     * @param  array<string, mixed>  $response
     */
    public function register(array $response, User $user, Session $session, string $name = 'Passkey'): UserPasskey
    {
        $challenge = (string) $session->pull(self::REGISTER_CHALLENGE, '');
        if ($challenge === '') {
            throw new InvalidArgumentException('No registration challenge found. Start again.');
        }

        $this->clientData($response, 'webauthn.create', $challenge);
        $authData = $this->decode((string) ($response['authenticatorData'] ?? ''));
        $this->checkRpId($authData);

        if ((ord($authData[32]) & 0x40) === 0) {
            throw new InvalidArgumentException('The authenticator did not include a credential.');
        }

        $offset = 37 + 16;
        $idLength = (unpack('n', substr($authData, $offset, 2)) ?: [1 => 0])[1];
        $offset += 2;
        $credentialId = substr($authData, $offset, $idLength);
        $offset += $idLength;

        if ($credentialId === '' || ! $this->checkFlag($authData, 0x01)) {
            throw new InvalidArgumentException('The authenticator response is incomplete.');
        }

        $cose = $this->decodeCbor(substr($authData, $offset));
        $publicKey = $this->es256PublicKey($cose);

        if (UserPasskey::where('credential_id', $this->encode($credentialId))->exists()) {
            throw new InvalidArgumentException('This passkey is already registered.');
        }

        return $user->passkeys()->create([
            'credential_id' => $this->encode($credentialId),
            'public_key' => $publicKey,
            'name' => $name !== '' ? $name : 'Passkey',
            'sign_count' => $this->signCount($authData),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function loginOptions(Session $session): array
    {
        $challenge = $this->encode(random_bytes(32));
        $session->put(self::LOGIN_CHALLENGE, $challenge);

        return [
            'publicKey' => [
                'challenge' => $challenge,
                'rpId' => $this->rpId,
                'timeout' => 60000,
                'userVerification' => 'preferred',
                'allowCredentials' => [],
            ],
        ];
    }

    /**
     * Verify an assertion and return the matching user.
     *
     * @param  array<string, mixed>  $response
     */
    public function login(array $response, Session $session): User
    {
        $challenge = (string) $session->pull(self::LOGIN_CHALLENGE, '');
        if ($challenge === '') {
            throw new InvalidArgumentException('No login challenge found. Start again.');
        }

        $client = $this->clientData($response, 'webauthn.get', $challenge);
        $authData = $this->decode((string) ($response['authenticatorData'] ?? ''));
        $this->checkRpId($authData);

        if (! $this->checkFlag($authData, 0x01)) {
            throw new InvalidArgumentException('The authenticator did not confirm the user.');
        }

        $credentialId = (string) ($response['id'] ?? '');
        $passkey = UserPasskey::where('credential_id', $credentialId)->first();
        if (! $passkey instanceof UserPasskey) {
            throw new InvalidArgumentException('This passkey is not registered.');
        }

        $signature = $this->decode((string) ($response['signature'] ?? ''));
        $signedData = $authData.hash('sha256', $client, true);
        if (openssl_verify($signedData, $signature, $passkey->public_key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new InvalidArgumentException('The passkey signature is not valid.');
        }

        $count = $this->signCount($authData);
        if (($passkey->sign_count > 0 || $count > 0) && $count <= $passkey->sign_count) {
            throw new InvalidArgumentException('The passkey was already used on another device.');
        }

        $passkey->update(['sign_count' => $count, 'last_used_at' => now()]);

        if (! $passkey->user) {
            throw new \RuntimeException('Passkey has no user.');
        }

        return $passkey->user;
    }

    /** @param array<string, mixed> $response */
    private function clientData(array $response, string $type, string $challenge): string
    {
        $json = $this->decode((string) ($response['clientDataJSON'] ?? ''));
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new InvalidArgumentException('The browser response is not valid.');
        }

        if (($data['type'] ?? null) !== $type) {
            throw new InvalidArgumentException('The browser response has the wrong type.');
        }

        if (! hash_equals($challenge, (string) ($data['challenge'] ?? ''))) {
            throw new InvalidArgumentException('The challenge does not match.');
        }

        if (($data['origin'] ?? null) !== $this->origin) {
            throw new InvalidArgumentException('The request origin is not allowed.');
        }

        return $json;
    }

    private function checkRpId(string $authData): void
    {
        if (strlen($authData) < 37) {
            throw new InvalidArgumentException('The authenticator data is too short.');
        }

        if (! hash_equals(hash('sha256', $this->rpId, true), substr($authData, 0, 32))) {
            throw new InvalidArgumentException('The authenticator data is for another site.');
        }
    }

    private function checkFlag(string $authData, int $flag): bool
    {
        return (ord($authData[32]) & $flag) !== 0;
    }

    private function signCount(string $authData): int
    {
        return (unpack('N', substr($authData, 33, 4)) ?: [1 => 0])[1];
    }

    /**
     * Build a PEM public key from a COSE ES256 key.
     *
     * @param  array<int, mixed>  $cose
     */
    private function es256PublicKey(array $cose): string
    {
        if (($cose[1] ?? null) !== 2 || ($cose[3] ?? null) !== -7 || ($cose[-1] ?? null) !== 1) {
            throw new InvalidArgumentException('Only ES256 passkeys are supported.');
        }

        $x = (string) ($cose[-2] ?? '');
        $y = (string) ($cose[-3] ?? '');
        if (strlen($x) !== 32 || strlen($y) !== 32) {
            throw new InvalidArgumentException('The passkey public key is not valid.');
        }

        $point = "\x04".$x.$y;
        $der = hex2bin(
            '3059301306072a8648ce3d020106082a8648ce3d030107034200'
        ).$point;

        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n");

        return $pem."-----END PUBLIC KEY-----\n";
    }

    /**
     * Minimal CBOR decoder for the COSE key in attested credential data.
     *
     * @return array<int, mixed>
     */
    private function decodeCbor(string $data): array
    {
        $offset = 0;
        $value = $this->cborValue($data, $offset);

        if (! is_array($value)) {
            throw new InvalidArgumentException('The passkey public key is not valid.');
        }

        return $value;
    }

    private function cborValue(string $data, int &$offset): mixed
    {
        if ($offset >= strlen($data)) {
            throw new InvalidArgumentException('The passkey public key is not valid.');
        }

        $byte = ord($data[$offset]);
        $offset++;
        $major = $byte >> 5;
        $extra = $byte & 0x1F;

        if ($extra < 24) {
            $length = $extra;
        } elseif ($extra === 24) {
            $length = ord($data[$offset]);
            $offset++;
        } elseif ($extra === 25) {
            $length = (int) (unpack('n', substr($data, $offset, 2)) ?: [1 => 0])[1];
            $offset += 2;
        } elseif ($extra === 26) {
            $length = (int) (unpack('N', substr($data, $offset, 4)) ?: [1 => 0])[1];
            $offset += 4;
        } else {
            throw new InvalidArgumentException('The passkey public key is not valid.');
        }

        switch ($major) {
            case 0:
                return $length;
            case 1:
                return -1 - $length;
            case 2:
                $bytes = substr($data, $offset, $length);
                $offset += $length;

                return $bytes;
            case 3:
                $text = substr($data, $offset, $length);
                $offset += $length;

                return $text;
            case 4:
                $items = [];
                for ($i = 0; $i < $length; $i++) {
                    $items[] = $this->cborValue($data, $offset);
                }

                return $items;
            case 5:
                $items = [];
                for ($i = 0; $i < $length; $i++) {
                    $key = $this->cborValue($data, $offset);
                    $items[$key] = $this->cborValue($data, $offset);
                }

                return $items;
            default:
                throw new InvalidArgumentException('The passkey public key is not valid.');
        }
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $decoded = base64_decode($value.str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        if ($decoded === false) {
            throw new InvalidArgumentException('The browser response is not valid.');
        }

        return $decoded;
    }
}
