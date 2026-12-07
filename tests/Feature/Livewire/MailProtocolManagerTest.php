<?php

namespace Tests\Feature\Livewire;

use App\Jobs\Email\ApplyMailProtocolsSSH;
use App\Livewire\Server\MailProtocolManager;
use App\Models\MailProtocol;
use App\Models\Server;
use App\Models\User;
use App\Services\MailProtocolService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class MailProtocolManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_card_shows_defaults_for_a_server(): void
    {
        $server = Server::factory()->create();
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(MailProtocolManager::class, ['server_id' => $server->server_id])
            ->assertSet('imap', true)
            ->assertSet('pop3', true)
            ->assertSet('smtp', true)
            ->assertSee('IMAP mailbox access')
            ->assertSee('POP3 mailbox access')
            ->assertSee('SMTP login for mail clients');
    }

    public function test_save_queues_the_chosen_protocols(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(MailProtocolManager::class, ['server_id' => $server->server_id])
            ->set('pop3', false)
            ->set('smtp', false)
            ->call('save')
            ->assertSet('error', false)
            ->assertSet('message', 'Mail protocol changes have been queued.');

        $this->assertSame(1, MailProtocol::where('server_id', $server->id)->count());
        Queue::assertPushed(ApplyMailProtocolsSSH::class, function (ApplyMailProtocolsSSH $job) use ($server) {
            return $job->server->is($server) && $job->imap && ! $job->pop3 && ! $job->smtp;
        });
    }

    public function test_save_shows_saved_state_after_reload(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        app(MailProtocolService::class)->update($server, false, true, true);

        Livewire::test(MailProtocolManager::class, ['server_id' => $server->server_id])
            ->assertSet('imap', false)
            ->assertSet('pop3', true)
            ->assertSet('smtp', true);
    }

    public function test_save_refuses_to_switch_everything_off(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(MailProtocolManager::class, ['server_id' => $server->server_id])
            ->set('imap', false)
            ->set('pop3', false)
            ->set('smtp', false)
            ->call('save')
            ->assertSet('error', true)
            ->assertSet('message', 'At least one mail protocol must stay enabled.');

        $this->assertSame(0, MailProtocol::count());
        Queue::assertNothingPushed();
    }

    public function test_save_hides_daemon_errors(): void
    {
        $server = Server::factory()->create();
        $service = $this->createMock(MailProtocolService::class);
        $service->method('status')->willReturn([
            'server_id' => $server->server_id, 'imap' => true, 'pop3' => true, 'smtp' => true,
        ]);
        $service->method('update')->willThrowException(new RuntimeException('secret daemon detail'));
        $this->app->instance(MailProtocolService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(MailProtocolManager::class, ['server_id' => $server->server_id])
            ->call('save')
            ->assertSet('error', true)
            ->assertSet('message', 'Could not queue the mail protocol changes.')
            ->assertDontSeeHtml('secret daemon detail');
    }

    public function test_save_is_denied_without_permission(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $service = $this->createMock(MailProtocolService::class);
        $service->method('status')->willReturn([
            'server_id' => $server->server_id, 'imap' => true, 'pop3' => true, 'smtp' => true,
        ]);
        $service->expects($this->never())->method('update');
        $this->app->instance(MailProtocolService::class, $service);

        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(MailProtocolManager::class, ['server_id' => $server->server_id])
            ->call('save')
            ->assertForbidden();
    }
}
