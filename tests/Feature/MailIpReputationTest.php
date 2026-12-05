<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailIpReputationTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('ip-reputation-test')->plainTextToken];
    }

    public function test_index_returns_the_blocklist_report_for_the_server_ip(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.45']);
        $site = Site::factory()->create(['server_id' => $server->id, 'domain' => 'example.test']);
        $report = [
            'ip' => '192.0.2.45',
            'listed' => true,
            'results' => [
                ['zone' => 'zen.spamhaus.org', 'listed' => true],
                ['zone' => 'bl.spamcop.net', 'listed' => false],
            ],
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

        $this->getJson("/api/sites/{$site->site_id}/email/ip-reputation", $this->headers)
            ->assertOk()
            ->assertJsonPath('site_id', $site->site_id)
            ->assertJsonPath('ip', '192.0.2.45')
            ->assertJsonPath('listed', true)
            ->assertJsonPath('results.0.zone', 'zen.spamhaus.org')
            ->assertJsonPath('results.0.listed', true);
    }

    public function test_index_reports_a_clean_ip(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.45']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->willReturn(['success' => true, 'output' => json_encode(['listed' => false, 'results' => []])]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/ip-reputation", $this->headers)
            ->assertOk()
            ->assertJsonPath('listed', false)
            ->assertJsonCount(0, 'results');
    }

    public function test_index_needs_an_ipv4_server_address(): void
    {
        $server = Server::factory()->create(['ip' => 'not-an-ip']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/ip-reputation", $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'No IPv4 address is set for this server.');
    }

    public function test_index_hides_daemon_failures(): void
    {
        $server = Server::factory()->create(['ip' => '192.0.2.45']);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'secret daemon detail']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/ip-reputation", $this->headers)
            ->assertStatus(502)
            ->assertJsonPath('message', 'Could not check this mail IP.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_index_requires_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/ip-reputation")->assertUnauthorized();
    }
}
