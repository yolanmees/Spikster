<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\MailQueueManager;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MailQueueManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_search_shows_matching_messages(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $queue = [['id' => 'ABCDEF1234', 'sender' => 'sender@example.test', 'recipient' => 'user@other.test']];
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.queue-list', ['domain' => 'example.test', 'filter' => 'other'])
            ->willReturn(['success' => true, 'output' => json_encode($queue)]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailQueueManager::class, ['site' => $site])
            ->set('filter', 'other')
            ->call('search')
            ->assertSet('message', '')
            ->assertSee('ABCDEF1234')
            ->assertSee('user@other.test');
    }

    public function test_search_hides_daemon_errors(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailQueueManager::class, ['site' => $site])
            ->call('search')
            ->assertSet('message', 'Could not load the mail queue.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_hold_and_release_call_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $actions = [];
        $daemon->method('send')->willReturnCallback(function ($server, string $action, array $params) use (&$actions) {
            $actions[] = $action;

            return ['success' => true, 'output' => $action === 'email.queue-list' ? '[{"id":"ABCDEF1234"}]' : 'ok'];
        });
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(MailQueueManager::class, ['site' => $site])
            ->call('hold', 'ABCDEF1234')
            ->assertSet('message', '')
            ->call('release', 'ABCDEF1234')
            ->assertSet('message', '');

        $this->assertSame(['email.queue-hold', 'email.queue-list', 'email.queue-release', 'email.queue-list'], $actions);
    }

    public function test_hold_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(MailQueueManager::class, ['site' => $site])
            ->call('hold', 'ABCDEF1234')
            ->assertForbidden();
    }
}
