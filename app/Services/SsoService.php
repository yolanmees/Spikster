<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

class SsoService
{
    /** @var list<string> */
    private const REQUIRED = [
        'authorize_url',
        'token_url',
        'jwks_url',
        'client_id',
        'client_secret',
        'redirect_uri',
    ];

    /**
     * Get a provider only when its settings are complete.
     *
     * @return array<string, mixed>|null
     */
    public function getProvider(string $name): ?array
    {
        $provider = config('sso.providers.'.$name);

        if (! is_array($provider)) {
            return null;
        }

        foreach (self::REQUIRED as $key) {
            if (empty($provider[$key])) {
                return null;
            }
        }

        return $provider;
    }

    /**
     * Names of providers that are ready to use.
     *
     * @return list<string>
     */
    public function getRegisteredProviders(): array
    {
        $providers = config('sso.providers', []);

        if (! is_array($providers)) {
            return [];
        }

        $names = [];

        foreach (array_keys($providers) as $name) {
            if (is_string($name) && $this->getProvider($name) !== null) {
                $names[] = $name;
            }
        }

        return $names;
    }

    public function isEnabled(): bool
    {
        return (bool) config('sso.enabled', false) && $this->getRegisteredProviders() !== [];
    }

    /**
     * Build the provider login URL with state, nonce and PKCE challenge.
     */
    public function getAuthorizationUrl(string $provider, string $state, string $nonce, string $codeChallenge): string
    {
        $config = $this->getProvider($provider);

        if ($config === null) {
            throw new RuntimeException("SSO provider '{$provider}' is not configured");
        }

        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);

        $separator = str_contains((string) $config['authorize_url'], '?') ? '&' : '?';

        return $config['authorize_url'].$separator.$query;
    }

    /**
     * Exchange the code, check the identity token and sign in the user.
     */
    public function handleCallback(string $provider, string $code, string $nonce, string $codeVerifier): User
    {
        $config = $this->getProvider($provider);

        if ($config === null) {
            throw new RuntimeException("SSO provider '{$provider}' is not configured");
        }

        if ($code === '') {
            throw new RuntimeException('SSO callback missing code');
        }

        $response = Http::asForm()->timeout(15)->post((string) $config['token_url'], [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $config['redirect_uri'],
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'code_verifier' => $codeVerifier,
        ])->throw();

        $token = $response->json('id_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('SSO token response missing id_token');
        }

        $algorithm = is_string($config['id_token_alg'] ?? null) ? $config['id_token_alg'] : 'RS256';

        if ($algorithm === 'HS256') {
            $key = new Key((string) $config['client_secret'], 'HS256');
        } else {
            $keys = Http::timeout(15)->get((string) $config['jwks_url'])->throw()->json('keys');

            if (! is_array($keys)) {
                throw new RuntimeException('SSO provider returned no signing keys');
            }

            $keySet = JWK::parseKeySet(['keys' => $keys], 'RS256');
            $key = $keySet[$config['kid'] ?? ''] ?? reset($keySet);
            if ($key === false) {
                throw new RuntimeException('SSO signing key not found');
            }
        }

        try {
            $claims = (array) JWT::decode($token, $key);
        } catch (Throwable $e) {
            throw new RuntimeException('SSO identity token is not valid', 0, $e);
        }

        if (! empty($config['issuer']) && ($claims['iss'] ?? null) !== $config['issuer']) {
            throw new RuntimeException('SSO identity token has the wrong issuer');
        }

        $audience = $claims['aud'] ?? null;
        $matchesAudience = is_array($audience)
            ? in_array($config['client_id'], $audience, true)
            : $audience === $config['client_id'];

        if (! $matchesAudience) {
            throw new RuntimeException('SSO identity token has the wrong audience');
        }

        if (! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('SSO identity token has the wrong nonce');
        }

        if (($claims['email_verified'] ?? true) === false) {
            throw new RuntimeException('SSO provider did not verify the email address');
        }

        $email = $claims['email'] ?? null;

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('SSO identity token has no valid email address');
        }

        return $this->provisionUser($email, is_string($claims['name'] ?? null) ? $claims['name'] : null);
    }

    /**
     * Reuse an account by email or create one for a federated login.
     */
    public function provisionUser(string $email, ?string $name = null): User
    {
        $user = User::where('email', $email)->first();

        if ($user !== null) {
            return $user;
        }

        $user = User::create([
            'name' => $name !== null && $name !== '' ? $name : Str::before($email, '@'),
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
            'email_verified_at' => now(),
        ]);

        $roleName = config('sso.default_role', 'Customer');
        $role = is_string($roleName) ? Role::where('name', $roleName)->first() : null;

        if ($role !== null) {
            $user->assignRole($role);
        }

        return $user;
    }
}
