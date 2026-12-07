<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\SamlService;
use App\Services\SsoService;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\Support\SamlResponseFactory;
use Tests\TestCase;

class SamlServiceTest extends TestCase
{
    /** @var array{certificate: string, key: string} */
    private array $idp;

    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = $_SERVER;
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['SERVER_PORT'] = '80';
        $_SERVER['REQUEST_URI'] = '/auth/saml/acs';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        unset($_SERVER['HTTPS'], $_SERVER['QUERY_STRING']);

        $this->idp = SamlResponseFactory::identityProvider();

        config()->set('sso.enabled', true);
        config()->set('sso.default_role', 'Customer');
        config()->set('sso.saml', [
            'enabled' => true,
            'label' => 'Work login',
            'idp_entity_id' => 'https://idp.example.com',
            'idp_sso_url' => 'https://idp.example.com/sso',
            'idp_certificate' => $this->idp['certificate'],
            'sp_entity_id' => 'https://panel.example.com/sp',
            'acs_url' => 'http://localhost/auth/saml/acs',
            'email_attribute' => '',
            'name_attribute' => '',
            'want_assertions_signed' => true,
            'want_messages_signed' => false,
        ]);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        unset($_POST['SAMLResponse']);

        parent::tearDown();
    }

    public function test_complete_settings_enable_saml(): void
    {
        $this->assertTrue($this->service()->isEnabled());
    }

    public function test_missing_certificate_hides_saml(): void
    {
        config()->set('sso.saml.idp_certificate', '');

        $this->assertFalse($this->service()->isEnabled());
    }

    public function test_disabled_flag_hides_saml(): void
    {
        config()->set('sso.saml.enabled', false);

        $this->assertFalse($this->service()->isEnabled());
    }

    public function test_login_url_starts_the_flow_and_remembers_the_request_id(): void
    {
        $url = $this->service()->loginUrl();

        $this->assertStringStartsWith('https://idp.example.com/sso?', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertArrayHasKey('SAMLRequest', $query);
        $this->assertNotEmpty(base64_decode((string) $query['SAMLRequest']));
        $this->assertNotEmpty(session('saml.request_id'));
    }

    public function test_valid_response_signs_in_a_new_user(): void
    {
        $user = $this->service()->handleResponse($this->request('request-123'));

        $this->assertSame('saml.user@example.com', $user->email);
        $this->assertSame('SAML User', $user->name);
        $this->assertDatabaseHas('users', ['email' => 'saml.user@example.com']);
    }

    public function test_valid_response_reuses_an_existing_user(): void
    {
        $existing = User::factory()->create(['email' => 'saml.user@example.com']);

        $user = $this->service()->handleResponse($this->request('request-123'));

        $this->assertSame($existing->id, $user->id);
        $this->assertSame(1, User::where('email', 'saml.user@example.com')->count());
    }

    public function test_email_can_come_from_the_name_id(): void
    {
        $response = SamlResponseFactory::response(
            $this->idp,
            'request-123',
            'http://localhost/auth/saml/acs',
            'https://idp.example.com',
            'https://panel.example.com/sp',
            '',
            'NameID User',
            true,
            'nameid.user@example.com'
        );

        $user = $this->service()->handleResponse(Request::create('/auth/saml/acs', 'POST', ['SAMLResponse' => $response]));

        $this->assertSame('nameid.user@example.com', $user->email);
    }

    public function test_unsigned_response_is_rejected(): void
    {
        $response = SamlResponseFactory::response(
            $this->idp,
            'request-123',
            'http://localhost/auth/saml/acs',
            'https://idp.example.com',
            'https://panel.example.com/sp',
            'saml.user@example.com',
            'SAML User',
            false
        );

        $this->expectException(RuntimeException::class);

        $this->service()->handleResponse(Request::create('/auth/saml/acs', 'POST', ['SAMLResponse' => $response]));
    }

    public function test_response_for_another_request_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->service()->handleResponse($this->request('other-request'));
    }

    public function test_missing_response_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->service()->handleResponse(Request::create('/auth/saml/acs', 'POST'));
    }

    private function request(string $requestId): Request
    {
        session()->put('saml.request_id', $requestId);

        $response = SamlResponseFactory::response(
            $this->idp,
            'request-123',
            'http://localhost/auth/saml/acs',
            'https://idp.example.com',
            'https://panel.example.com/sp',
            'saml.user@example.com',
            'SAML User'
        );

        return Request::create('/auth/saml/acs', 'POST', ['SAMLResponse' => $response]);
    }

    private function service(): SamlService
    {
        return new SamlService(app(SsoService::class));
    }
}
