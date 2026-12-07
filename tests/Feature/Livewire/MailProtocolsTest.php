<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\MailProtocols;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class MailProtocolsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_saves_the_chosen_protocols_through_the_daemon(): void
    {
        $server = Server::factory()->create(['user_id' => auth()->id()]);
        $site = Site::factory()->create(['server_id' => $server->id]);

        $daemon = Mockery::mock(RemoteDaemonService::class);
        $daemon->shouldReceive('setMailProtocols')->once()
            ->with(
                Mockery::on(fn ($arg) => $arg instanceof Server && $arg->id === $server->id),
                true,
                true,
                false
            )
            ->andReturnTrue();
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailProtocols::class, ['site' => $site])
            ->set('pop3', true)
            ->set('smtps', false)
            ->call('save')
            ->assertSet('ok', true)
            ->assertSee('Mail protocols updated');
    }

    public function test_shows_an_error_when_the_daemon_fails(): void
    {
        $site = Site::factory()->create();

        $daemon = Mockery::mock(RemoteDaemonService::class);
        $daemon->shouldReceive('setMailProtocols')->once()->andReturnFalse();
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailProtocols::class, ['site' => $site])
            ->call('save')
            ->assertSet('ok', false)
            ->assertSee('could not update');
    }

    public function test_requires_the_email_configure_right(): void
    {
        $site = Site::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(MailProtocols::class, ['site' => $site])
            ->assertForbidden();
    }
}
