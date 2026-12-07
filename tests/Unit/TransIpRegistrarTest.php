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

    public function test_nameservers_are_replaced_with_a_put_request(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains/example.nl/nameservers' => Http::response('', 200),
        ]);

        $result = $this->registrar()->setNameservers('example.nl', ['ns1.example.com', 'ns2.example.com']);

        self::assertSame('nameservers', $result['action']);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === self::BASE.'/domains/example.nl/nameservers'
            && $request['nameservers'][1]['hostname'] === 'ns2.example.com');
    }

    public function test_glue_records_are_replaced_with_a_put_request(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains/example.nl/glue-records' => Http::response('', 200),
        ]);

        $result = $this->registrar()->setGlueRecords('example.nl', [
            'ns1.example.nl' => '192.0.2.10',
            'ns2.example.nl' => '2001:db8::10',
        ]);

        self::assertSame('glue_records', $result['action']);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === self::BASE.'/domains/example.nl/glue-records'
            && $request['glueRecords'][0]['ipv4'] === '192.0.2.10'
            && $request['glueRecords'][1]['ipv6'] === '2001:db8::10');
    }

    public function test_an_empty_glue_set_is_cleared_with_a_delete_request(): void
    {
        Http::fake([
            self::BASE.'/auth' => Http::response(['token' => 'signed-token'], 200),
            self::BASE.'/domains/example.nl/glue-records' => Http::response('', 200),
        ]);

        $result = $this->registrar()->setGlueRecords('example.nl', []);

        self::assertSame('glue_records', $result['action']);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->url() === self::BASE.'/domains/example.nl/glue-records');
    }

    public function test_a_glue_host_outside_the_domain_is_rejected_before_a_request(): void
    {
        Http::fake();

        try {
            $this->registrar()->setGlueRecords('example.nl', ['ns1.other.com' => '192.0.2.10']);
            self::fail('A glue host outside the domain should be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('inside your domain', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_a_bad_glue_address_is_rejected_before_a_request(): void
    {
        Http::fake();

        try {
            $this->registrar()->setGlueRecords('example.nl', ['ns1.example.nl' => 'not-an-ip']);
            self::fail('A bad glue address should be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('valid IPv4 or IPv6', $e->getMessage());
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
