<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\DirectoryListing;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DirectoryListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_enables_directory_listing_for_site(): void
    {
        $site = Site::factory()->create(['directory_listing' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setDirectoryListing')
            ->with($site->username, true)
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DirectoryListing::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.directory_listing', true)
            ->assertSee('Directory listing is on.');
    }

    public function test_toggle_keeps_state_when_daemon_fails(): void
    {
        $site = Site::factory()->create(['directory_listing' => false]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setDirectoryListing')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(DirectoryListing::class, ['site' => $site])
            ->call('toggle')
            ->assertSet('site.directory_listing', false)
            ->assertSee('Could not update directory listing.');
    }
}
