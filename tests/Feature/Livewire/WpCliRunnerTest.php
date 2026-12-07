<?php

namespace Tests\Feature\Livewire;

use App\Livewire\WordPress\WpCliRunner;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WpCliRunnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    private function wordpress(Site $site): Wordpress
    {
        return Wordpress::create([
            'path' => '/home/'.$site->username.'/wordpress',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => Database::create([
                'site_id' => $site->site_id,
                'user_id' => User::factory()->create()->getKey(),
                'database_name' => 'wp_test',
            ])->getKey(),
            'database_user_id' => tap(new DatabaseUser, function (DatabaseUser $user) use ($site): void {
                $user->site_id = $site->site_id;
                $user->user_id = User::factory()->create()->getKey();
                $user->username = 'wp_user';
                $user->password = 'secret';
                $user->save();
            })->getKey(),
        ]);
    }

    public function test_run_shows_the_command_output(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'site.wp-cli',
                $this->callback(fn ($params) => $params['command'] === 'plugin list')
            )
            ->willReturn(['success' => true, 'output' => 'akismet active']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(WpCliRunner::class, ['site' => $site, 'wordpress' => $wordpress])
            ->set('command', 'plugin list')
            ->call('run')
            ->assertSet('message', '')
            ->assertSee('akismet active');
    }

    public function test_run_shows_a_safe_error_without_daemon_details(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(WpCliRunner::class, ['site' => $site, 'wordpress' => $wordpress])
            ->set('command', 'theme list')
            ->call('run')
            ->assertSet('message', 'Could not run this command.')
            ->assertDontSee('secret daemon detail');
    }

    public function test_run_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(WpCliRunner::class, ['site' => $site, 'wordpress' => $wordpress])
            ->call('run')
            ->assertForbidden();
    }
}
