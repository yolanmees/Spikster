<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\PageCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageCacheServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_page_cache_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 0]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPageCache')
            ->with($site->username, 300)
            ->willReturn(true);

        $service = new PageCacheService($daemon);

        $this->assertTrue($service->set($site, 300));
        $this->assertSame(300, $site->fresh()->page_cache_ttl);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site page cache set to 300 seconds',
        ]);
    }

    public function test_turning_page_cache_off_saves_state(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 3600]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setPageCache')
            ->with($site->username, 0)
            ->willReturn(true);

        $service = new PageCacheService($daemon);

        $this->assertTrue($service->set($site, 0));
        $this->assertSame(0, $site->fresh()->page_cache_ttl);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 60]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setPageCache')->willReturn(false);

        $service = new PageCacheService($daemon);

        $this->assertFalse($service->set($site, 300));
        $this->assertSame(60, $site->fresh()->page_cache_ttl);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['page_cache_ttl' => 60]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setPageCache')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new PageCacheService($daemon);

        $this->assertFalse($service->set($site, 300));
        $this->assertSame(60, $site->fresh()->page_cache_ttl);
    }

    public function test_invalid_ttl_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setPageCache');

        $service = new PageCacheService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->set($site, 12345);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setPageCache');

        $service = new PageCacheService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, 300);
    }
}
