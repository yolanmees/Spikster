<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\DavManager;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DavManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_install_queues_dav_setup(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = $this->createMock(EmailService::class);
        $service->expects($this->once())->method('setupDav')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()));
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(DavManager::class, ['site' => $site])
            ->call('installDav')
            ->assertSet('message', 'Calendar and contacts setup has been queued.')
            ->assertSet('error', false)
            ->assertSee('Calendar and contacts setup has been queued.')
            ->assertSee('CalDAV and CardDAV');
    }

    public function test_install_hides_service_errors(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(EmailService::class);
        $service->method('setupDav')->willThrowException(new RuntimeException('secret daemon detail'));
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(DavManager::class, ['site' => $site])
            ->call('installDav')
            ->assertSet('error', true)
            ->assertSee('Could not queue the calendar and contacts setup.')
            ->assertDontSeeHtml('secret daemon detail')
            ->assertSet('isInstalling', false);
    }

    public function test_install_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(EmailService::class);
        $service->expects($this->never())->method('setupDav');
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(DavManager::class, ['site' => $site])
            ->call('installDav')
            ->assertForbidden();
    }
}
