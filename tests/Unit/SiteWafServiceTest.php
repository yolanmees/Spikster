<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SiteWafService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteWafServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_validates_and_deduplicates(): void
    {
        $this->assertSame(
            ['203.0.113.7', '10.0.0.0/8', '2001:db8::1'],
            SiteWafService::normalize([' 203.0.113.7 ', '203.0.113.7', '10.0.0.9/8', '', '2001:db8::1'])
        );
    }

    public function test_normalize_rejects_unsafe_entries(): void
    {
        foreach (['203.0.113.7; deny all;', '999.0.0.1', '10.0.0.0/33', 'example.com'] as $entry) {
            try {
                SiteWafService::normalize([$entry]);
                $this->fail('Expected InvalidArgumentException for '.$entry);
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_normalize_rejects_long_list(): void
    {
        $entries = array_fill(0, SiteWafService::MAX_ENTRIES + 1, '203.0.113.7');

        $this->expectException(\InvalidArgumentException::class);
        SiteWafService::normalize($entries);
    }

    public function test_set_calls_daemon_and_saves_clean_list(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, ['203.0.113.7', '10.0.0.0/8'])
            ->willReturn(true);

        $service = new SiteWafService($daemon);

        $this->assertTrue($service->set($site, ['203.0.113.7', '10.0.0.9/8']));
        $this->assertSame(['203.0.113.7', '10.0.0.0/8'], $site->fresh()->waf_blocked_ips);
    }

    public function test_clear_sends_empty_list(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['203.0.113.7']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setSiteWafFilter')
            ->with($site->username, [])
            ->willReturn(true);

        $service = new SiteWafService($daemon);

        $this->assertTrue($service->set($site, []));
        $this->assertSame([], $site->fresh()->waf_blocked_ips);
    }

    public function test_daemon_failure_keeps_old_list(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['198.51.100.2']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSiteWafFilter')->willReturn(false);

        $service = new SiteWafService($daemon);

        $this->assertFalse($service->set($site, ['203.0.113.7']));
        $this->assertSame(['198.51.100.2'], $site->fresh()->waf_blocked_ips);
    }

    public function test_daemon_exception_keeps_old_list(): void
    {
        $site = Site::factory()->create(['waf_blocked_ips' => ['198.51.100.2']]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setSiteWafFilter')->willThrowException(new \RuntimeException('daemon down'));

        $service = new SiteWafService($daemon);

        $this->assertFalse($service->set($site, ['203.0.113.7']));
        $this->assertSame(['198.51.100.2'], $site->fresh()->waf_blocked_ips);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setSiteWafFilter');

        $service = new SiteWafService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, ['203.0.113.7']);
    }
}
