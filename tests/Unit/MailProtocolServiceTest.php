<?php

namespace Tests\Unit;

use App\Jobs\Email\ApplyMailProtocolsSSH;
use App\Models\MailProtocol;
use App\Models\Server;
use App\Services\MailProtocolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MailProtocolServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_defaults_to_every_protocol_on(): void
    {
        $server = Server::factory()->create();

        $status = app(MailProtocolService::class)->status($server);

        $this->assertSame([
            'server_id' => $server->server_id,
            'imap' => true,
            'pop3' => true,
            'smtp' => true,
        ], $status);
    }

    public function test_update_saves_flags_and_queues_the_daemon_change(): void
    {
        Queue::fake();
        $server = Server::factory()->create();

        $status = app(MailProtocolService::class)->update($server, true, false, false);

        $this->assertSame(['imap' => true, 'pop3' => false, 'smtp' => false], [
            'imap' => $status['imap'],
            'pop3' => $status['pop3'],
            'smtp' => $status['smtp'],
        ]);
        $this->assertSame(1, MailProtocol::where('server_id', $server->id)->count());
        Queue::assertPushed(ApplyMailProtocolsSSH::class, function (ApplyMailProtocolsSSH $job) use ($server) {
            return $job->server->is($server) && $job->imap && ! $job->pop3 && ! $job->smtp;
        });
    }

    public function test_update_reuses_one_row_per_server(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $service = app(MailProtocolService::class);

        $service->update($server, true, true, false);
        $service->update($server, false, true, true);

        $this->assertSame(1, MailProtocol::where('server_id', $server->id)->count());
        $this->assertFalse($service->status($server)['imap']);
        $this->assertTrue($service->status($server)['smtp']);
    }

    public function test_update_refuses_to_switch_everything_off(): void
    {
        Queue::fake();
        $server = Server::factory()->create();

        $status = app(MailProtocolService::class)->update($server, false, false, false);

        $this->assertNull($status);
        $this->assertSame(0, MailProtocol::count());
        Queue::assertNothingPushed();
    }
}
