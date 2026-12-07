<?php

namespace Tests\Unit;

use App\Services\SsoService;
use RuntimeException;
use Tests\TestCase;

class SsoServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('sso.enabled', true);
        config()->set('sso.providers', [
            'oidc' => [
                'label' => 'Company login',
                'authorize_url' => 'https://id.example.com/authorize',
                'token_url' => 'https://id.example.com/token',
                'jwks_url' => 'https://id.example.com/jwks',
                'issuer' => 'https://id.example.com',
                'client_id' => 'panel',
                'client_secret' => 'secret',
                'redirect_uri' => 'https://panel.example.com/auth/sso/oidc/callback',
            ],
        ]);
    }

    public function test_complete_provider_is_registered(): void
    {
        $service = new SsoService;

        $this->assertTrue($service->isEnabled());
        $this->assertSame(['oidc'], $service->getRegisteredProviders());
        $this->assertSame('Company login', $service->getProvider('oidc')['label']);
    }

    public function test_provider_with_missing_settings_is_hidden(): void
    {
        config()->set('sso.providers.oidc.jwks_url', null);

        $service = new SsoService;

        $this->assertNull($service->getProvider('oidc'));
        $this->assertSame([], $service->getRegisteredProviders());
        $this->assertFalse($service->isEnabled());
    }

    public function test_disabled_flag_hides_the_login_button(): void
    {
        config()->set('sso.enabled', false);

        $this->assertFalse((new SsoService)->isEnabled());
    }

    public function test_authorization_url_carries_state_nonce_and_pkce(): void
    {
        $url = (new SsoService)->getAuthorizationUrl('oidc', 'state123', 'nonce123', 'challenge123');

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://id.example.com/authorize?', $url);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('openid email profile', $query['scope']);
        $this->assertSame('panel', $query['client_id']);
        $this->assertSame('state123', $query['state']);
        $this->assertSame('nonce123', $query['nonce']);
        $this->assertSame('challenge123', $query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
    }

    public function test_authorization_url_appends_to_existing_query(): void
    {
        config()->set('sso.providers.oidc.authorize_url', 'https://id.example.com/authorize?tenant=one');

        $url = (new SsoService)->getAuthorizationUrl('oidc', 'state123', 'nonce123', 'challenge123');

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('one', $query['tenant']);
        $this->assertSame('state123', $query['state']);
    }

    public function test_unknown_provider_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        (new SsoService)->getAuthorizationUrl('missing', 'state123', 'nonce123', 'challenge123');
    }
}
