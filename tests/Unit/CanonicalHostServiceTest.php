<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CanonicalHostService;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanonicalHostServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_for_modes(): void
    {
        $site = Site::factory()->make(['domain' => 'www.Example.com']);

        $this->assertNull(CanonicalHostService::hostFor($site, null));
        $this->assertSame('example.com', CanonicalHostService::hostFor($site, 'bare'));
        $this->assertSame('www.example.com', CanonicalHostService::hostFor($site, 'www'));
    }

    public function test_host_for_rejects_unknown_mode(): void
    {
        $site = Site::factory()->make(['domain' => 'example.com']);

        $this->expectException(\InvalidArgumentException::class);
        CanonicalHostService::hostFor($site, 'other');
    }

    public function test_host_for_rejects_invalid_domain(): void
    {
        $site = Site::factory()->make(['domain' => 'not a domain']);

        $this->expectException(\InvalidArgumentException::class);
        CanonicalHostService::hostFor($site, 'bare');
    }

    public function test_set_calls_daemon_and_saves_mode(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCanonicalHost')
            ->with($site->username, 'www.example.com')
            ->willReturn(true);

        $service = new CanonicalHostService($daemon);

        $this->assertTrue($service->set($site, 'www'));
        $this->assertSame('www', $site->fresh()->canonical_mode);
    }

    public function test_reset_sends_empty_host(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => 'www']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCanonicalHost')
            ->with($site->username, '')
            ->willReturn(true);

        $service = new CanonicalHostService($daemon);

        $this->assertTrue($service->set($site, null));
        $this->assertNull($site->fresh()->canonical_mode);
    }

    public function test_daemon_failure_keeps_old_mode(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => 'bare']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCanonicalHost')->willReturn(false);

        $service = new CanonicalHostService($daemon);

        $this->assertFalse($service->set($site, 'www'));
        $this->assertSame('bare', $site->fresh()->canonical_mode);
    }

    public function test_daemon_exception_keeps_old_mode(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'canonical_mode' => 'bare']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCanonicalHost')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new CanonicalHostService($daemon);

        $this->assertFalse($service->set($site, 'www'));
        $this->assertSame('bare', $site->fresh()->canonical_mode);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create(['domain' => 'example.com']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setCanonicalHost');

        $service = new CanonicalHostService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, 'www');
    }
}
