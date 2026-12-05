<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailQueueHoldSearchTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('queue-test')->plainTextToken];
    }

    public function test_index_sends_the_filter_to_the_daemon(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $queue = [['id' => 'ABCDEF1234', 'sender' => 'sender@example.test', 'recipient' => 'user@other.test']];
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.queue-list', ['domain' => 'example.test', 'filter' => 'user@other.test'])
            ->willReturn(['success' => true, 'output' => json_encode($queue)]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/queue?filter=user%40other.test", $this->headers)
            ->assertOk()
            ->assertJsonPath('filter', 'user@other.test')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('queue.0.id', 'ABCDEF1234');
    }

    public function test_index_sanitizes_the_filter(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.queue-list', ['domain' => 'example.test', 'filter' => 'catabcuser'])
            ->willReturn(['success' => true, 'output' => '[]']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/queue?filter=%3Bcat%20abcuser", $this->headers)
            ->assertOk()
            ->assertJsonPath('filter', 'catabcuser')
            ->assertJsonPath('total', 0);
    }

    public function test_hold_sends_the_hold_action(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.queue-hold', ['queue_id' => 'ABCDEF1234'])
            ->willReturn(['success' => true, 'output' => 'queue item held']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/email/queue/ABCDEF1234/hold", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'queue item held');
    }

    public function test_release_sends_the_release_action(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.queue-release', ['queue_id' => 'ABCDEF1234'])
            ->willReturn(['success' => true, 'output' => 'queue item released']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/email/queue/ABCDEF1234/release", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'queue item released');
    }

    public function test_unsafe_queue_id_is_rejected_before_the_daemon_is_called(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/email/queue/ABCDE%3Brm%20-rf/hold", [], $this->headers)
            ->assertStatus(422);
    }

    public function test_release_requires_authentication(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/email/queue/ABCDEF1234/release")
            ->assertUnauthorized();
    }
}
