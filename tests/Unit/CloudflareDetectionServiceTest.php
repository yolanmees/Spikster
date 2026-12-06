<?php

namespace Tests\Unit;

use App\Services\CloudflareDetectionService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudflareDetectionServiceTest extends TestCase
{
    public function test_detects_cloudflare_nameservers(): void
    {
        Http::fake(fn (Request $request) => Http::response([
            'Answer' => [
                ['data' => 'aria.ns.cloudflare.com.'],
                ['data' => 'tom.ns.cloudflare.com.'],
            ],
        ]));

        $result = app(CloudflareDetectionService::class)->detect('example.test');

        $this->assertTrue($result['usesCloudflare']);
        $this->assertSame(['aria.ns.cloudflare.com', 'tom.ns.cloudflare.com'], $result['nameservers']);
    }

    public function test_does_not_detect_other_nameservers(): void
    {
        Http::fake(fn (Request $request) => Http::response([
            'Answer' => [['data' => 'ns1.example.net.']],
        ]));

        $result = app(CloudflareDetectionService::class)->detect('example.test');

        $this->assertFalse($result['usesCloudflare']);
        $this->assertSame(['ns1.example.net'], $result['nameservers']);
    }

    public function test_lookup_failure_is_treated_as_not_detected(): void
    {
        Http::fake(fn (Request $request) => Http::response([], 500));

        $result = app(CloudflareDetectionService::class)->detect('example.test');

        $this->assertFalse($result['usesCloudflare']);
        $this->assertSame([], $result['nameservers']);
    }

    public function test_invalid_domain_is_not_detected(): void
    {
        Http::fake();

        $result = app(CloudflareDetectionService::class)->detect('not a domain');

        $this->assertFalse($result['usesCloudflare']);
        Http::assertNothingSent();
    }
}
