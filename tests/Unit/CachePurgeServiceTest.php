<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CachePurgeService;
use App\Services\CloudflareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CachePurgeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_purge_is_audited(): void
    {
        $site = Site::factory()->create();
        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $cloudflare->expects($this->once())
            ->method('purgeDomainCache')
            ->with($site->domain)
            ->willReturn(true);

        $this->assertTrue((new CachePurgeService($cloudflare))->purge($site));

        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'cache_purge',
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Cloudflare cache purged for '.$site->domain,
        ]);
    }

    public function test_unconfigured_cloudflare_does_not_call_api(): void
    {
        $site = Site::factory()->create();
        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(false);
        $cloudflare->expects($this->never())->method('purgeDomainCache');

        $this->assertFalse((new CachePurgeService($cloudflare))->purge($site));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_failed_purge_keeps_state_and_writes_no_audit(): void
    {
        $site = Site::factory()->create();
        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $cloudflare->method('purgeDomainCache')->willReturn(false);

        $this->assertFalse((new CachePurgeService($cloudflare))->purge($site));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_api_exception_returns_false(): void
    {
        $site = Site::factory()->create();
        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $cloudflare->method('purgeDomainCache')
            ->willThrowException(new \RuntimeException('Cloudflare down'));

        $this->assertFalse((new CachePurgeService($cloudflare))->purge($site));
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
