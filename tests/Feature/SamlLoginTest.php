<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SamlService;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class SamlLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('sso.enabled', true);
        config()->set('sso.saml', [
            'enabled' => true,
            'label' => 'Work login',
            'idp_entity_id' => 'https://idp.example.com',
            'idp_sso_url' => 'https://idp.example.com/sso',
            'idp_certificate' => 'test-certificate',
            'sp_entity_id' => 'https://panel.example.com/sp',
            'acs_url' => 'http://localhost/auth/saml/acs',
            'email_attribute' => '',
            'name_attribute' => '',
            'want_assertions_signed' => true,
            'want_messages_signed' => false,
        ]);
    }

    public function test_login_page_shows_the_saml_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Work login')
            ->assertSee(route('saml.login'));
    }

    public function test_login_page_hides_the_saml_button_when_sso_is_off(): void
    {
        config()->set('sso.enabled', false);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Work login');
    }

    public function test_login_redirects_to_the_identity_provider(): void
    {
        $this->mock(SamlService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('loginUrl')->once()->andReturn('https://idp.example.com/sso?SAMLRequest=abc');
        });

        $this->get(route('saml.login'))
            ->assertRedirect('https://idp.example.com/sso?SAMLRequest=abc');
    }

    public function test_failed_login_start_returns_to_the_login_page(): void
    {
        $this->mock(SamlService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('loginUrl')->once()->andThrow(new RuntimeException('bad settings'));
        });

        $this->get(route('saml.login'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_response_signs_in_the_user(): void
    {
        $user = User::factory()->create();

        $this->mock(SamlService::class, function (MockInterface $mock) use ($user): void {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('handleResponse')->once()->andReturn($user);
        });

        $this->post(route('saml.acs'), ['SAMLResponse' => 'response'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'login']);
    }

    public function test_invalid_response_does_not_sign_in(): void
    {
        $this->mock(SamlService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('handleResponse')->once()->andThrow(new RuntimeException('invalid response'));
        });

        $this->post(route('saml.acs'), ['SAMLResponse' => 'bad'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_disabled_saml_routes_are_not_found(): void
    {
        config()->set('sso.saml.enabled', false);

        $this->get(route('saml.login'))->assertNotFound();
        $this->post(route('saml.acs'), ['SAMLResponse' => 'x'])->assertNotFound();
    }
}
