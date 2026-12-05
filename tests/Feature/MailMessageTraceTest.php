<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailMessageTraceTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('message-trace-test')->plainTextToken];
    }

    public function test_trace_returns_the_mail_log_lines_for_one_message(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $lines = [
            'Dec  5 08:00:00 mail postfix/smtp[1]: ABCDEF1234: sent',
            'Dec  5 08:00:02 mail postfix/cleanup[2]: ABCDEF1234: message-id=<a@b>',
        ];
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.queue-trace', ['queue_id' => 'ABCDEF1234'])
            ->willReturn(['success' => true, 'output' => json_encode($lines)]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/queue/ABCDEF1234/trace", $this->headers)
            ->assertOk()
            ->assertJsonPath('site_id', $site->site_id)
            ->assertJsonPath('queue_id', 'ABCDEF1234')
            ->assertJsonPath('count', 2)
            ->assertJsonPath('lines.0', $lines[0]);
    }

    public function test_trace_rejects_an_unsafe_queue_id_before_the_daemon_is_called(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/queue/ABCDE%3Brm%20-rf/trace", $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Invalid queue ID format.');
    }

    public function test_trace_hides_daemon_failures(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false, 'error' => 'secret daemon detail']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/queue/ABCDEF1234/trace", $this->headers)
            ->assertStatus(502)
            ->assertJsonPath('message', 'Could not load the message trace.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_trace_requires_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/queue/ABCDEF1234/trace")->assertUnauthorized();
    }
}
