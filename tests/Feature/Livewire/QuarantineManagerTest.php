<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\QuarantineManager;
use App\Models\Site;
use App\Models\User;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuarantineManagerTest extends TestCase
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
        $messages = [['id' => 'SPAM001.eml', 'sender' => 'spam@spam.test', 'subject' => 'Special offer']];
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with($site->server, 'email.quarantine-list', ['domain' => 'example.test', 'filter' => 'offer'])
            ->willReturn(['success' => true, 'output' => json_encode($messages)]);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(QuarantineManager::class, ['site' => $site])
            ->set('filter', 'offer')
            ->call('search')
            ->assertSet('message', '')
            ->assertSee('spam@spam.test')
            ->assertSee('Special offer');
    }

    public function test_search_hides_daemon_errors(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(QuarantineManager::class, ['site' => $site])
            ->call('search')
            ->assertSet('message', 'Could not load quarantined messages.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_view_release_and_delete_call_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $actions = [];
        $daemon->method('send')->willReturnCallback(function ($server, string $action, array $params) use (&$actions) {
            $actions[] = $action;

            return ['success' => true, 'output' => $action === 'email.quarantine-list' ? '[{"id":"SPAM001.eml"}]' : 'ok'];
        });
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(QuarantineManager::class, ['site' => $site])
            ->call('view', 'SPAM001.eml')
            ->assertSet('detail', 'ok')
            ->call('release', 'SPAM001.eml')
            ->assertSet('message', '')
            ->call('remove', 'SPAM001.eml')
            ->assertSet('message', '');

        $this->assertSame([
            'email.quarantine-view',
            'email.quarantine-release',
            'email.quarantine-list',
            'email.quarantine-delete',
            'email.quarantine-list',
        ], $actions);
    }

    public function test_unsafe_id_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(QuarantineManager::class, ['site' => $site])
            ->call('release', '../SPAM001.eml')
            ->assertSet('message', 'Invalid quarantine ID format.');
    }

    public function test_release_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(QuarantineManager::class, ['site' => $site])
            ->call('release', 'SPAM001.eml')
            ->assertForbidden();
    }
}
