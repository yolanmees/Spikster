<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\RequestTimeoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RequestTimeoutServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_accepts_seconds_and_empty_values(): void
    {
        $this->assertSame(120, RequestTimeoutService::normalize(' 120s '));
        $this->assertSame(300, RequestTimeoutService::normalize(300));
        $this->assertSame(0, RequestTimeoutService::normalize(''));
        $this->assertSame(0, RequestTimeoutService::normalize(null));
    }

    public function test_normalize_rejects_unsafe_or_invalid_values(): void
    {
        foreach (['0', '9', '301', '1000', '1.5', '120x', '120; deny all;', '$timeout', '120 s'] as $timeout) {
            try {
                RequestTimeoutService::normalize($timeout);
                $this->fail("Expected {$timeout} to be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Use a whole number of seconds', $e->getMessage());
            }
        }
    }

    public function test_setting_a_timeout_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['request_timeout' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRequestTimeout')
            ->with($site->username, 120)
            ->willReturn(true);

        $service = new RequestTimeoutService($daemon);

        $this->assertTrue($service->set($site, ' 120s '));
        $this->assertSame(120, $site->fresh()->request_timeout);
    }

    public function test_clearing_a_timeout_sends_zero(): void
    {
        $site = Site::factory()->create(['request_timeout' => 300]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRequestTimeout')
            ->with($site->username, 0)
            ->willReturn(true);

        $service = new RequestTimeoutService($daemon);

        $this->assertTrue($service->set($site, ''));
        $this->assertNull($site->fresh()->request_timeout);
    }

    public function test_unchanged_timeout_skips_the_daemon(): void
    {
        $site = Site::factory()->create(['request_timeout' => 60]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRequestTimeout');

        $service = new RequestTimeoutService($daemon);

        $this->assertTrue($service->set($site, '60'));
        $this->assertSame(60, $site->fresh()->request_timeout);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['request_timeout' => 120]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRequestTimeout')->willReturn(false);

        $service = new RequestTimeoutService($daemon);

        $this->assertFalse($service->set($site, 60));
        $this->assertSame(120, $site->fresh()->request_timeout);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['request_timeout' => 120]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRequestTimeout')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new RequestTimeoutService($daemon);

        $this->assertFalse($service->set($site, 60));
        $this->assertSame(120, $site->fresh()->request_timeout);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRequestTimeout');

        $service = new RequestTimeoutService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, 120);
    }
}
