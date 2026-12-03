<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\NginxUploadLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NginxUploadLimitServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_accepts_sizes_and_empty_values(): void
    {
        $this->assertSame('64M', NginxUploadLimitService::normalize(' 64M '));
        $this->assertSame('1G', NginxUploadLimitService::normalize('1G'));
        $this->assertNull(NginxUploadLimitService::normalize(''));
        $this->assertNull(NginxUploadLimitService::normalize(null));
    }

    public function test_normalize_rejects_unsafe_or_invalid_values(): void
    {
        foreach (['0M', '10000M', '64m', '64MB', '1.5G', '64M; deny all;', '$limit', '64 M'] as $limit) {
            try {
                NginxUploadLimitService::normalize($limit);
                $this->fail("Expected {$limit} to be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Use a size', $e->getMessage());
            }
        }
    }

    public function test_setting_a_limit_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxUploadLimit')
            ->with($site->username, '64M')
            ->willReturn(true);

        $service = new NginxUploadLimitService($daemon);

        $this->assertTrue($service->set($site, ' 64M '));
        $this->assertSame('64M', $site->fresh()->nginx_upload_limit);
    }

    public function test_clearing_a_limit_sends_an_empty_value(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => '1G']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxUploadLimit')
            ->with($site->username, '')
            ->willReturn(true);

        $service = new NginxUploadLimitService($daemon);

        $this->assertTrue($service->set($site, ''));
        $this->assertNull($site->fresh()->nginx_upload_limit);
    }

    public function test_unchanged_limit_skips_the_daemon(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setNginxUploadLimit');

        $service = new NginxUploadLimitService($daemon);

        $this->assertTrue($service->set($site, '256M'));
        $this->assertSame('256M', $site->fresh()->nginx_upload_limit);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => '1G']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setNginxUploadLimit')->willReturn(false);

        $service = new NginxUploadLimitService($daemon);

        $this->assertFalse($service->set($site, '64M'));
        $this->assertSame('1G', $site->fresh()->nginx_upload_limit);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['nginx_upload_limit' => '64M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setNginxUploadLimit')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new NginxUploadLimitService($daemon);

        $this->assertFalse($service->set($site, '1G'));
        $this->assertSame('64M', $site->fresh()->nginx_upload_limit);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setNginxUploadLimit');

        $service = new NginxUploadLimitService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, '64M');
    }
}
