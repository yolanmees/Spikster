<?php

namespace Tests\Feature\Livewire;

use App\Livewire\WordPress\WpDomainReplace;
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

class WpDomainReplaceTest extends TestCase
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

    public function test_preview_shows_the_dry_run_output(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->anything(),
                'site.wp-domain-replace',
                $this->callback(fn ($params) => $params['from'] === 'old.example.com'
                    && $params['to'] === 'new.example.com'
                    && $params['apply'] === '0')
            )
            ->willReturn(['success' => true, 'output' => '2 replacements']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(WpDomainReplace::class, ['site' => $site, 'wordpress' => $wordpress])
            ->set('to', 'new.example.com')
            ->call('preview')
            ->assertSet('message', '')
            ->assertSet('applied', false)
            ->assertSee('2 replacements');
    }

    public function test_apply_shows_the_backup_path(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->anything(),
                'site.wp-domain-replace',
                $this->callback(fn ($params) => $params['apply'] === '1')
            )
            ->willReturn(['success' => true, 'output' => '2 replacements', 'backup' => '/home/user/backups/wp.sql']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        Livewire::test(WpDomainReplace::class, ['site' => $site, 'wordpress' => $wordpress])
            ->set('to', 'new.example.com')
            ->call('apply')
            ->assertSet('applied', true)
            ->assertSee('/home/user/backups/wp.sql');
    }

    public function test_actions_are_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);
        $this->actingAs(User::factory()->create());

        Livewire::test(WpDomainReplace::class, ['site' => $site, 'wordpress' => $wordpress])
            ->call('preview')
            ->assertForbidden();
    }
}
