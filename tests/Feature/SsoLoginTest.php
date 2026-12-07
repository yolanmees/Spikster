<?php

namespace Tests\Feature;

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SsoLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('sso.enabled', true);
        config()->set('sso.default_role', 'Customer');
        config()->set('sso.providers', [
            'oidc' => [
                'label' => 'Company login',
                'authorize_url' => 'https://id.example.com/authorize',
                'token_url' => 'https://id.example.com/token',
                'jwks_url' => 'https://id.example.com/jwks',
                'id_token_alg' => 'HS256',
                'kid' => null,
                'issuer' => 'https://id.example.com',
                'client_id' => 'panel',
                'client_secret' => 'a-very-long-test-client-secret-for-hs256-tokens',
                'redirect_uri' => 'https://panel.example.com/auth/sso/oidc/callback',
            ],
        ]);
    }

    public function test_login_page_shows_the_provider_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Company login')
            ->assertSee(route('sso.redirect', 'oidc'));
    }

    public function test_login_page_hides_the_button_when_sso_is_off(): void
    {
        config()->set('sso.enabled', false);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Company login');
    }

    public function test_redirect_starts_the_flow_with_state_and_pkce(): void
    {
        $response = $this->get(route('sso.redirect', 'oidc'));

        $response->assertRedirect();
        $url = (string) $response->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('code', $query['response_type']);
        $this->assertNotEmpty($query['state']);
        $this->assertNotEmpty($query['nonce']);
        $this->assertNotEmpty($query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame($query['state'], session('sso.state'));
        $this->assertSame('oidc', session('sso.provider'));
    }

    public function test_unconfigured_provider_returns_not_found(): void
    {
        $this->get(route('sso.redirect', 'missing'))->assertNotFound();
    }

    public function test_callback_creates_the_user_and_signs_in(): void
    {
        $token = $this->identityToken();
        $this->fakeProvider($token);
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=test-state')
            ->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'new.user@example.com']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'login']);
        Http::assertSentCount(1);
    }

    public function test_callback_reuses_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'new.user@example.com']);
        $this->fakeProvider($this->identityToken());
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=test-state')
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::where('email', 'new.user@example.com')->count());
    }

    public function test_callback_rejects_a_wrong_state(): void
    {
        $this->fakeProvider($this->identityToken());
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=other-state')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_callback_rejects_a_wrong_nonce(): void
    {
        $this->fakeProvider($this->identityToken(['nonce' => 'other-nonce']));
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=test-state')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'new.user@example.com']);
    }

    public function test_callback_rejects_an_unverified_email(): void
    {
        $this->fakeProvider($this->identityToken(['email_verified' => false]));
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=test-state')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'new.user@example.com']);
    }

    public function test_callback_rejects_a_token_for_another_client(): void
    {
        $this->fakeProvider($this->identityToken(['aud' => 'other-app']));
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=test-state')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_callback_rejects_a_token_from_another_issuer(): void
    {
        $this->fakeProvider($this->identityToken(['iss' => 'https://other.example.com']));
        $this->startFlow();

        $this->get(route('sso.callback', 'oidc').'?code=good-code&state=test-state')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    private function startFlow(): void
    {
        session()->put('sso.state', 'test-state');
        session()->put('sso.nonce', 'test-nonce');
        session()->put('sso.verifier', 'test-verifier');
        session()->put('sso.provider', 'oidc');
    }

    private function fakeProvider(string $token): void
    {
        Http::fake([
            'https://id.example.com/token' => Http::response([
                'access_token' => 'access-token',
                'id_token' => $token,
            ]),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function identityToken(array $overrides = []): string
    {
        $claims = array_merge([
            'iss' => 'https://id.example.com',
            'aud' => 'panel',
            'sub' => 'user-42',
            'nonce' => 'test-nonce',
            'email' => 'new.user@example.com',
            'email_verified' => true,
            'name' => 'New User',
            'iat' => time(),
            'exp' => time() + 600,
        ], $overrides);

        return JWT::encode($claims, 'a-very-long-test-client-secret-for-hs256-tokens', 'HS256');
    }
}
