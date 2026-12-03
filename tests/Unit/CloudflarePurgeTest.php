<?php

namespace Tests\Unit;

use App\Services\CloudflareService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudflarePurgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('services.cloudflare.api_token', 'test-token');
        config()->set('services.cloudflare.account_id', 'test-account');
    }

    public function test_purges_cache_for_zone_found_by_domain(): void
    {
        $zoneId = str_repeat('a', 32);

        Http::fake([
            'https://api.cloudflare.com/client/v4/zones' => Http::response([
                'success' => true,
                'result' => [['id' => $zoneId, 'name' => 'example.test']],
            ]),
            "https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache" => Http::response([
                'success' => true,
                'result' => [],
            ]),
        ]);

        $this->assertTrue((new CloudflareService)->purgeDomainCache('example.test'));

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), "/zones/{$zoneId}/purge_cache")
            && $request['purge_everything'] === true);
    }

    public function test_failed_api_response_returns_false(): void
    {
        $zoneId = str_repeat('b', 32);

        Http::fake([
            'https://api.cloudflare.com/client/v4/zones' => Http::response([
                'success' => true,
                'result' => [['id' => $zoneId, 'name' => 'example.test']],
            ]),
            "https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache" => Http::response([
                'success' => false,
            ], 400),
        ]);

        $this->assertFalse((new CloudflareService)->purgeDomainCache('example.test'));
    }

    public function test_invalid_domain_is_rejected_without_api_call(): void
    {
        Http::fake();

        $this->assertFalse((new CloudflareService)->purgeDomainCache('not a domain'));

        Http::assertNothingSent();
    }

    public function test_invalid_zone_id_is_rejected_without_api_call(): void
    {
        Http::fake();

        $this->assertFalse((new CloudflareService)->purgeCache('../other-zone'));

        Http::assertNothingSent();
    }

    public function test_missing_zone_returns_false(): void
    {
        Http::fake([
            'https://api.cloudflare.com/client/v4/zones' => Http::response([
                'success' => true,
                'result' => [],
            ]),
        ]);

        $this->assertFalse((new CloudflareService)->purgeDomainCache('example.test'));
    }
}
