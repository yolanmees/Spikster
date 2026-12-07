<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\MailIpReputation;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MailIpReputationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_check_shows_the_blocklist_results(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.45']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $report = [
            'listed' => true,
            'results' => [['zone' => 'zen.spamhaus.org', 'listed' => true, 'error' => '']],
        ];
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $server->getKey()),
                'email.ip-reputation',
                ['ip' => '192.0.2.45']
            )
            ->willReturn(['success' => true, 'output' => json_encode($report)]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailIpReputation::class, ['site' => $site])
            ->call('check')
            ->assertSet('listed', true)
            ->assertSet('message', 'This IP is listed on a blocklist.')
            ->assertSee('zen.spamhaus.org')
            ->assertSee('Listed');
    }

    public function test_check_needs_an_ipv4_server_address(): void
    {
        $server = Server::factory()->create(['ip' => 'not-an-ip']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailIpReputation::class, ['site' => $site])
            ->call('check')
            ->assertSet('message', 'No IPv4 address is set for this server.')
            ->assertSet('results', []);
    }

    public function test_check_hides_daemon_failures(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.45']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailIpReputation::class, ['site' => $site])
            ->call('check')
            ->assertSet('message', 'Could not check this mail IP.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_check_is_denied_without_permission(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.45']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(MailIpReputation::class, ['site' => $site])
            ->call('check')
            ->assertForbidden();
    }
}
