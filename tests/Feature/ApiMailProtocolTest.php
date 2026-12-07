<?php

namespace Tests\Feature;

use App\Jobs\Email\ApplyMailProtocolsSSH;
use App\Models\MailProtocol;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiMailProtocolTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('mail-protocol-test')->plainTextToken];
    }

    public function test_show_returns_defaults_for_a_server_without_saved_protocols(): void
    {
        $server = Server::factory()->create();

        $this->getJson("/api/servers/{$server->server_id}/mail-protocols", $this->headers)
            ->assertOk()
            ->assertJsonPath('server_id', $server->server_id)
            ->assertJsonPath('imap', true)
            ->assertJsonPath('pop3', true)
            ->assertJsonPath('smtp', true);
    }

    public function test_update_saves_and_queues_the_protocol_change(): void
    {
        $server = Server::factory()->create();

        $this->putJson("/api/servers/{$server->server_id}/mail-protocols", [
            'imap' => true,
            'pop3' => false,
            'smtp' => false,
        ], $this->headers)
            ->assertStatus(202)
            ->assertJsonPath('message', 'Mail protocol change queued')
            ->assertJsonPath('protocols.pop3', false)
            ->assertJsonPath('protocols.smtp', false);

        $this->assertSame(1, MailProtocol::where('server_id', $server->id)->count());
        Queue::assertPushed(ApplyMailProtocolsSSH::class, function (ApplyMailProtocolsSSH $job) use ($server) {
            return $job->server->is($server) && $job->imap && ! $job->pop3 && ! $job->smtp;
        });
    }

    public function test_update_reads_saved_protocols_back(): void
    {
        $server = Server::factory()->create();

        $this->putJson("/api/servers/{$server->server_id}/mail-protocols", [
            'imap' => false,
            'pop3' => true,
            'smtp' => true,
        ], $this->headers)->assertStatus(202);

        $this->getJson("/api/servers/{$server->server_id}/mail-protocols", $this->headers)
            ->assertOk()
            ->assertJsonPath('imap', false)
            ->assertJsonPath('pop3', true)
            ->assertJsonPath('smtp', true);
    }

    public function test_update_refuses_to_switch_everything_off(): void
    {
        $server = Server::factory()->create();

        $this->putJson("/api/servers/{$server->server_id}/mail-protocols", [
            'imap' => false,
            'pop3' => false,
            'smtp' => false,
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'At least one mail protocol must stay enabled.');

        $this->assertSame(0, MailProtocol::count());
        Queue::assertNothingPushed();
    }

    public function test_update_requires_all_three_switches(): void
    {
        $server = Server::factory()->create();

        $this->putJson("/api/servers/{$server->server_id}/mail-protocols", [
            'imap' => true,
        ], $this->headers)->assertStatus(422);
    }

    public function test_mail_protocol_routes_require_authentication(): void
    {
        $server = Server::factory()->create();

        $this->getJson("/api/servers/{$server->server_id}/mail-protocols")->assertUnauthorized();
        $this->putJson("/api/servers/{$server->server_id}/mail-protocols", [
            'imap' => true, 'pop3' => true, 'smtp' => true,
        ])->assertUnauthorized();
    }

    public function test_mail_protocol_routes_require_server_update_permission(): void
    {
        $server = Server::factory()->create();
        $user = User::factory()->create()->assignRole('Customer');
        $headers = ['Authorization' => 'Bearer '.$user->createToken('mail-protocol-customer')->plainTextToken];

        $this->getJson("/api/servers/{$server->server_id}/mail-protocols", $headers)->assertForbidden();
        $this->putJson("/api/servers/{$server->server_id}/mail-protocols", [
            'imap' => true, 'pop3' => true, 'smtp' => true,
        ], $headers)->assertForbidden();
    }
}
