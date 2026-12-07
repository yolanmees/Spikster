<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailQuarantineTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('quarantine-test')->plainTextToken];
    }

    public function test_index_sends_domain_and_filter_to_the_daemon(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $messages = [['id' => 'SPAM001.eml', 'sender' => 'spam@spam.test', 'subject' => 'Offer']];
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.quarantine-list', ['domain' => 'example.test', 'filter' => 'spam@spam.test'])
            ->willReturn(['success' => true, 'output' => json_encode($messages)]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/quarantine?filter=spam%40spam.test", $this->headers)
            ->assertOk()
            ->assertJsonPath('filter', 'spam@spam.test')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('messages.0.id', 'SPAM001.eml');
    }

    public function test_index_sanitizes_the_filter(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.quarantine-list', ['domain' => 'example.test', 'filter' => 'catspam'])
            ->willReturn(['success' => true, 'output' => '[]']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/quarantine?filter=%3Bcat%20spam", $this->headers)
            ->assertOk()
            ->assertJsonPath('filter', 'catspam')
            ->assertJsonPath('total', 0);
    }

    public function test_show_returns_the_raw_message(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.quarantine-view', ['id' => 'SPAM001.eml'])
            ->willReturn(['success' => true, 'output' => "Subject: Offer\n\nBody"]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->getJson("/api/sites/{$site->site_id}/email/quarantine/SPAM001.eml", $this->headers)
            ->assertOk()
            ->assertJsonPath('id', 'SPAM001.eml')
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', "Subject: Offer\n\nBody");
    }

    public function test_release_and_delete_send_the_daemon_actions(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->exactly(2))->method('send')
            ->willReturnCallback(function ($server, string $action, array $params) use ($site) {
                $this->assertSame($site->server_id, $server->id);
                $this->assertSame(['id' => 'SPAM001.eml'], $params);

                return ['success' => true, 'output' => $action.' ok'];
            });
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->postJson("/api/sites/{$site->site_id}/email/quarantine/SPAM001.eml/release", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->deleteJson("/api/sites/{$site->site_id}/email/quarantine/SPAM001.eml", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', 'email.quarantine-delete ok');
    }

    public function test_unsafe_id_is_rejected_before_the_daemon_is_called(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $this->deleteJson("/api/sites/{$site->site_id}/email/quarantine/SPAM%3Brm%20-rf", [], $this->headers)
            ->assertStatus(422);
        $this->getJson("/api/sites/{$site->site_id}/email/quarantine/%2E%2E%2FSPAM001.eml", $this->headers)
            ->assertStatus(404);
    }

    public function test_release_requires_authentication(): void
    {
        $site = Site::factory()->create();

        $this->postJson("/api/sites/{$site->site_id}/email/quarantine/SPAM001.eml/release")
            ->assertUnauthorized();
    }
}
