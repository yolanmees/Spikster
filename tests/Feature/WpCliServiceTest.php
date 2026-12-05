<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use App\Services\RemoteDaemonService;
use App\Services\WpCliService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WpCliServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_sends_an_allowed_read_command_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $wordpress = Wordpress::create([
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
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'site.wp-cli',
                [
                    'username' => $site->username,
                    'path' => '/home/'.$site->username.'/wordpress',
                    'command' => 'plugin list',
                ]
            )
            ->willReturn(['success' => true, 'output' => 'plugin-one']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpCliService::class)->run($site, $wordpress, 'plugin list');

        $this->assertTrue($result['success']);
        $this->assertSame('plugin-one', $result['output']);
    }

    public function test_run_blocks_write_commands(): void
    {
        $site = Site::factory()->create();
        $wordpress = Wordpress::create([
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
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpCliService::class)->run($site, $wordpress, 'plugin delete akismet');

        $this->assertFalse($result['success']);
        $this->assertSame('Only read commands are allowed here.', $result['message']);
    }

    public function test_run_rejects_shell_characters(): void
    {
        $site = Site::factory()->create();
        $wordpress = Wordpress::create([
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
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpCliService::class)->run($site, $wordpress, 'plugin list && id');

        $this->assertFalse($result['success']);
        $this->assertSame('This WP-CLI command has unsafe characters.', $result['message']);
    }

    public function test_run_rejects_a_wordpress_install_from_another_site(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $wordpress = Wordpress::create([
            'path' => '/home/'.$other->username.'/wordpress',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $other->site_id,
            'database_id' => Database::create([
                'site_id' => $other->site_id,
                'user_id' => User::factory()->create()->getKey(),
                'database_name' => 'wp_other',
            ])->getKey(),
            'database_user_id' => tap(new DatabaseUser, function (DatabaseUser $user) use ($other): void {
                $user->site_id = $other->site_id;
                $user->user_id = User::factory()->create()->getKey();
                $user->username = 'wp_other_user';
                $user->password = 'secret';
                $user->save();
            })->getKey(),
        ]);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpCliService::class)->run($site, $wordpress, 'plugin list');

        $this->assertFalse($result['success']);
        $this->assertSame('This WordPress install does not belong to the site.', $result['message']);
    }
}
