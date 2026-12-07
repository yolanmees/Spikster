<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use OneLogin\Saml2\Auth;
use OneLogin\Saml2\Constants;
use RuntimeException;

class SamlService
{
    /** @var list<string> */
    private const EMAIL_ATTRIBUTES = [
        'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
        'urn:oid:0.9.2342.19200300.100.1.3',
        'mail',
        'email',
        'emailAddress',
    ];

    /** @var list<string> */
    private const NAME_ATTRIBUTES = [
        'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name',
        'urn:oid:2.5.4.3',
        'displayName',
        'cn',
        'name',
    ];

    public function __construct(private readonly SsoService $sso) {}

    public function isEnabled(): bool
    {
        return (bool) config('sso.enabled', false)
            && (bool) config('sso.saml.enabled', false)
            && $this->getSetting('idp_entity_id') !== ''
            && $this->getSetting('idp_sso_url') !== ''
            && $this->getSetting('idp_certificate') !== ''
            && $this->getSetting('acs_url') !== ''
            && $this->getSetting('sp_entity_id') !== '';
    }

    /**
     * Start the login at the identity provider and keep the request id for
     * the response check. The toolkit returns the URL instead of redirecting.
     */
    public function loginUrl(): string
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('SAML single sign on is not configured');
        }

        $auth = new Auth($this->settings());
        $url = (string) $auth->login(route('saml.acs'), [], false, false, true);
        $requestId = (string) $auth->getLastRequestID();

        if ($url === '') {
            throw new RuntimeException('SAML login URL is missing');
        }

        if ($requestId !== '') {
            session()->put('saml.request_id', $requestId);
        }

        return $url;
    }

    /**
     * Check the signed response and sign in the user named in it.
     */
    public function handleResponse(Request $request): User
    {
        $response = $request->input('SAMLResponse');

        if (! is_string($response) || $response === '') {
            throw new RuntimeException('SAML response is missing');
        }

        $requestId = session()->pull('saml.request_id');
        $_POST['SAMLResponse'] = $response;

        try {
            $auth = new Auth($this->settings());
            $auth->processResponse(is_string($requestId) && $requestId !== '' ? $requestId : null);

            if (! $auth->isAuthenticated() || $auth->getErrors() !== []) {
                throw new RuntimeException('SAML response was rejected: '.($auth->getLastErrorReason() ?? 'unknown'));
            }

            $attributes = $auth->getAttributes();
            $email = $this->findAttribute($attributes, $this->getSetting('email_attribute'), self::EMAIL_ATTRIBUTES);

            if ($email === null) {
                $nameId = (string) $auth->getNameId();
                $email = $nameId !== '' ? $nameId : null;
            }

            if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('SAML response has no valid email address');
            }

            $name = $this->findAttribute($attributes, $this->getSetting('name_attribute'), self::NAME_ATTRIBUTES);

            return $this->sso->provisionUser($email, $name);
        } finally {
            unset($_POST['SAMLResponse']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $certificate = str_replace('\\n', "\n", $this->getSetting('idp_certificate'));

        return [
            'strict' => true,
            'debug' => false,
            'sp' => [
                'entityId' => $this->getSetting('sp_entity_id'),
                'assertionConsumerService' => [
                    'url' => $this->getSetting('acs_url'),
                    'binding' => Constants::BINDING_HTTP_POST,
                ],
                'NameIDFormat' => Constants::NAMEID_UNSPECIFIED,
            ],
            'idp' => [
                'entityId' => $this->getSetting('idp_entity_id'),
                'singleSignOnService' => [
                    'url' => $this->getSetting('idp_sso_url'),
                    'binding' => Constants::BINDING_HTTP_REDIRECT,
                ],
                'x509cert' => $certificate,
            ],
            'security' => [
                'wantAssertionsSigned' => (bool) config('sso.saml.want_assertions_signed', true),
                'wantMessagesSigned' => (bool) config('sso.saml.want_messages_signed', false),
                'wantNameId' => true,
            ],
        ];
    }

    private function getSetting(string $key): string
    {
        $value = config('sso.saml.'.$key);

        return is_string($value) ? $value : '';
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $fallbacks
     */
    private function findAttribute(array $attributes, string $preferred, array $fallbacks): ?string
    {
        $names = $preferred !== '' ? array_merge([$preferred], $fallbacks) : $fallbacks;

        foreach ($names as $name) {
            $value = $attributes[$name] ?? null;

            if (is_array($value)) {
                $value = reset($value);
            }

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
