<?php

namespace Tests\Unit;

use App\Services\DomainAvailabilityService;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class DomainAvailabilityServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_missing_rdap_record_reports_a_free_name(): void
    {
        Http::fake([
            'https://rdap.org/domain/free-name.example' => Http::response('{}', 404),
        ]);

        $result = (new DomainAvailabilityService)->check(' Free-Name.Example. ');

        $this->assertSame('free-name.example', $result['domain']);
        $this->assertSame(DomainAvailabilityService::AVAILABLE, $result['status']);
        Http::assertSent(fn ($request) => $request->url() === 'https://rdap.org/domain/free-name.example');
    }

    public function test_rdap_record_reports_a_registered_name(): void
    {
        Http::fake([
            'https://rdap.org/domain/taken.example' => Http::response('{}', 200),
        ]);

        $result = (new DomainAvailabilityService)->check('taken.example');

        $this->assertSame(DomainAvailabilityService::REGISTERED, $result['status']);
        $this->assertSame('This name is registered.', $result['message']);
    }

    public function test_other_rdap_answers_report_unknown(): void
    {
        Http::fake([
            'https://rdap.org/domain/unclear.example' => Http::response('{}', 500),
        ]);

        $result = (new DomainAvailabilityService)->check('unclear.example');

        $this->assertSame(DomainAvailabilityService::UNKNOWN, $result['status']);
    }

    public function test_rdap_that_drops_the_connection_after_a_404_still_reports_free(): void
    {
        Http::fake(fn () => throw new RequestException(new Response(new PsrResponse(404))));

        $result = (new DomainAvailabilityService)->check('dropped.example');

        $this->assertSame(DomainAvailabilityService::AVAILABLE, $result['status']);
    }

    public function test_lookup_failure_reports_unknown(): void
    {
        Http::fake(fn () => throw new ConnectionException('offline'));

        $result = (new DomainAvailabilityService)->check('offline.example');

        $this->assertSame(DomainAvailabilityService::UNKNOWN, $result['status']);
        $this->assertSame('The lookup service did not answer. Try again later.', $result['message']);
    }

    public function test_local_and_invalid_names_are_rejected(): void
    {
        $service = new DomainAvailabilityService;

        foreach (['localhost', '127.0.0.1', 'example.com/path', 'bad name.com', '-bad.example', 'example.c'] as $name) {
            try {
                $service->normalize($name);
                $this->fail('Expected an invalid domain error for '.$name);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Enter a domain name like example.com.', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_unicode_name_is_looked_up_as_punycode(): void
    {
        Http::fake([
            'https://rdap.org/domain/xn--mnchen-3ya.de' => Http::response('{}', 404),
        ]);

        $result = (new DomainAvailabilityService)->check('münchen.de');

        $this->assertSame('xn--mnchen-3ya.de', $result['domain']);
        $this->assertSame(DomainAvailabilityService::AVAILABLE, $result['status']);
        Http::assertSent(fn ($request) => $request->url() === 'https://rdap.org/domain/xn--mnchen-3ya.de');
    }
}
