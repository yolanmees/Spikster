<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\WebmailManager;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class WebmailManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_install_queues_roundcube_install(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = $this->createMock(EmailService::class);
        $service->expects($this->once())->method('installRoundcube')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()));
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(WebmailManager::class, ['site' => $site])
            ->call('installWebmail')
            ->assertSet('message', 'Webmail install has been queued.')
            ->assertSet('error', false)
            ->assertSee('Webmail install has been queued.')
            ->assertSee('https://example.test/webmail');
    }

    public function test_install_hides_service_errors(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(EmailService::class);
        $service->method('installRoundcube')->willThrowException(new RuntimeException('secret daemon detail'));
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(WebmailManager::class, ['site' => $site])
            ->call('installWebmail')
            ->assertSet('error', true)
            ->assertSee('Could not queue the webmail install.')
            ->assertDontSee('secret daemon detail')
            ->assertSet('isInstalling', false);
    }

    public function test_install_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(EmailService::class);
        $service->expects($this->never())->method('installRoundcube');
        $this->app->instance(EmailService::class, $service);

        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(WebmailManager::class, ['site' => $site])
            ->call('installWebmail')
            ->assertForbidden();
    }
}
