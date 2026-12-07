<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CompressionService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompressionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_compression_and_cache_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip', 'browser_cache' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCompression')
            ->with($site->username, 'gzip+brotli', true)
            ->willReturn(true);

        $service = new CompressionService($daemon);

        $this->assertTrue($service->set($site, 'gzip+brotli', true));
        $this->assertSame('gzip+brotli', $site->fresh()->compression_mode);
        $this->assertTrue($site->fresh()->browser_cache);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site compression gzip+brotli browser cache on',
        ]);
    }

    public function test_turning_compression_and_cache_off_saves_state(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip', 'browser_cache' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCompression')
            ->with($site->username, 'off', false)
            ->willReturn(true);

        $service = new CompressionService($daemon);

        $this->assertTrue($service->set($site, 'off', false));
        $this->assertSame('off', $site->fresh()->compression_mode);
        $this->assertFalse($site->fresh()->browser_cache);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip', 'browser_cache' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCompression')->willReturn(false);

        $service = new CompressionService($daemon);

        $this->assertFalse($service->set($site, 'gzip+brotli', true));
        $this->assertSame('gzip', $site->fresh()->compression_mode);
        $this->assertFalse($site->fresh()->browser_cache);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['compression_mode' => 'gzip', 'browser_cache' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCompression')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new CompressionService($daemon);

        $this->assertFalse($service->set($site, 'gzip+brotli', true));
        $this->assertSame('gzip', $site->fresh()->compression_mode);
    }

    public function test_invalid_mode_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setCompression');

        $service = new CompressionService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $service->set($site, 'gzip; rm -rf /', false);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setCompression');

        $service = new CompressionService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, 'gzip', false);
    }
}
