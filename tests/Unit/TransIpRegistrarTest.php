<?php

namespace Tests\Unit;

use App\Services\Registrar\TransIpRegistrar;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class TransIpRegistrarTest extends TestCase
{
    private const BASE = 'https://api.transip.nl/v6';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_register_sends_a_signed_token_and_the_domain_order(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains' => Http::response('', 201),
        ]);

        $registrar = $this->registrar();

        $result = $registrar->register('example.nl', ['nameservers' => ['ns1.example.com', ' ns2.example.com ']]);

        self::assertSame('transip', $result['provider']);
        self::assertSame('example.nl', $result['domain']);
        self::assertSame('register', $result['action']);
        self::assertSame('ordered', $result['status']);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/auth'
            && ! empty($request->header('Signature'))
            && $request['login'] === 'panel-user');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains'
            && ($request->header('Authorization')[0] ?? null) === 'Bearer signed-token'
            && $request['domainName'] === 'example.nl'
            && $request['nameservers'][0]['hostname'] === 'ns1.example.com'
            && $request['nameservers'][1]['hostname'] === 'ns2.example.com');
    }

    public function test_transfer_sends_the_auth_code(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains' => Http::response('', 201),
        ]);

        $registrar = $this->registrar();

        $result = $registrar->transfer('example.nl', 'transfer-code');

        self::assertSame('transfer', $result['action']);

        Http::assertSent(fn (Request $request): bool => $request->url() === self::BASE.'/domains'
            && $request['domainName'] === 'example.nl'
            && $request['authCode'] === 'transfer-code'
            && ! isset($request['nameservers']));
    }

    public function test_a_bad_nameserver_is_rejected_before_a_request(): void
    {
        Http::fake();

        $registrar = $this->registrar();

        try {
            $registrar->register('example.nl', ['nameservers' => ['not a host']]);
            self::fail('A bad nameserver should be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('valid nameserver', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_missing_credentials_block_the_order(): void
    {
        Http::fake();

        $registrar = new TransIpRegistrar('', '');

        self::assertFalse($registrar->isConfigured());

        try {
            $registrar->register('example.nl');
            self::fail('A missing key should block the order.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('no API login', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_an_api_error_is_reported(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains' => Http::response(['error' => 'The domain is not free.'], 409),
        ]);

        $registrar = $this->registrar();

        try {
            $registrar->register('example.nl');
            self::fail('A registrar error should be reported.');
        } catch (RuntimeException $e) {
            self::assertSame('The domain is not free.', $e->getMessage());
        }
    }

    private function registrar(): TransIpRegistrar
    {
        return new class('panel-user', 'test-key', self::BASE) extends TransIpRegistrar
        {
            protected function sign(string $body): string
            {
                return 'test-signature';
            }
        };
    }
}
