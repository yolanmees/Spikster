<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\DirectoryListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectoryListingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_directory_listing_calls_daemon_and_saves_state(): void
    {
        $site = Site::factory()->create(['directory_listing' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDirectoryListing')
            ->with($site->username, true)
            ->willReturn(true);

        $service = new DirectoryListingService($daemon);

        $this->assertTrue($service->set($site, true));
        $this->assertTrue($site->fresh()->directory_listing);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $site = Site::factory()->create(['directory_listing' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setDirectoryListing')->willReturn(false);

        $service = new DirectoryListingService($daemon);

        $this->assertFalse($service->set($site, true));
        $this->assertFalse($site->fresh()->directory_listing);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $site = Site::factory()->create(['directory_listing' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setDirectoryListing')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new DirectoryListingService($daemon);

        $this->assertFalse($service->set($site, false));
        $this->assertTrue($site->fresh()->directory_listing);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setDirectoryListing');

        $service = new DirectoryListingService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->set($site, true);
    }
}
