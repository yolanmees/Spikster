<?php

namespace Tests\Feature\Livewire;

use App\Jobs\Email\ProvisionDavSSH;
use App\Livewire\Email\DavManager;
use App\Models\EmailAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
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

    public function test_card_shows_client_discovery_urls(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(DavManager::class, ['site' => $site])
            ->assertSee('https://example.test/.well-known/caldav')
            ->assertSee('https://example.test/.well-known/carddav')
            ->assertSee('https://example.test/caldav/')
            ->assertSee('https://example.test/carddav/');
    }

    public function test_provision_queues_default_folders_for_mailboxes(): void
    {
        Queue::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'alice@example.test',
            'password' => 'secret123',
        ]);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(DavManager::class, ['site' => $site])
            ->call('provisionDav')
            ->assertSet('message', 'Calendar and contacts folders have been queued for your mailboxes.')
            ->assertSet('error', false);

        Queue::assertPushed(ProvisionDavSSH::class, function ($job) {
            return $job->domain === 'example.test' && $job->usernames === ['alice'];
        });
    }

    public function test_provision_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(EmailService::class);
        $service->expects($this->never())->method('provisionDav');
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(DavManager::class, ['site' => $site])
            ->call('provisionDav')
            ->assertForbidden();
    }
}
