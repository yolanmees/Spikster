<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\PhpFpmReloadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhpFpmReloadServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reload_calls_daemon_and_writes_audit_line(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('reloadSitePHP')
            ->with($site->username, $site->php)
            ->willReturn(true);

        $service = new PhpFpmReloadService($daemon);

        $this->assertTrue($service->reload($site));
        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'update',
            'auditable_id' => $site->getKey(),
            'description' => 'PHP FPM reloaded for '.$site->domain.' on PHP '.$site->php,
        ]);
    }

    public function test_reload_returns_false_when_daemon_rejects(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('reloadSitePHP')->willReturn(false);

        $service = new PhpFpmReloadService($daemon);

        $this->assertFalse($service->reload($site));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reload_returns_false_when_daemon_throws(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('reloadSitePHP')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new PhpFpmReloadService($daemon);

        $this->assertFalse($service->reload($site));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_panel_site_cannot_be_reloaded(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('reloadSitePHP');

        $service = new PhpFpmReloadService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->reload($site);
    }
}
