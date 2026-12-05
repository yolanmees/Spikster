<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use App\Services\RemoteDaemonService;
use App\Services\WpDomainReplaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WpDomainReplaceServiceTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_preview_sends_a_dry_run_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'site.wp-domain-replace',
                [
                    'username' => $site->username,
                    'path' => '/home/'.$site->username.'/wordpress',
                    'from' => 'old.example.com',
                    'to' => 'new.example.com',
                    'apply' => '0',
                ]
            )
            ->willReturn(['success' => true, 'output' => '1 replacement']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpDomainReplaceService::class)->run($site, $wordpress, 'Old.Example.com', 'new.example.com');

        $this->assertTrue($result['success']);
        $this->assertSame('1 replacement', $result['output']);
    }

    public function test_apply_sends_the_write_flag_and_returns_the_backup(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->anything(),
                'site.wp-domain-replace',
                $this->callback(fn ($params) => $params['apply'] === '1')
            )
            ->willReturn(['success' => true, 'output' => '3 replacements', 'backup' => '/home/user/backups/wp.sql']);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpDomainReplaceService::class)->run($site, $wordpress, 'old.example.com', 'new.example.com', true);

        $this->assertTrue($result['success']);
        $this->assertSame('/home/user/backups/wp.sql', $result['backup']);
    }

    public function test_rejects_unsafe_domain_input_without_calling_the_daemon(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $service = app(WpDomainReplaceService::class);

        $this->assertSame(
            'Use plain domain names such as example.com.',
            $service->run($site, $wordpress, 'https://old.example.com/path', 'new.example.com')['message']
        );
        $this->assertSame(
            'The old and new domain must be different.',
            $service->run($site, $wordpress, 'old.example.com', 'OLD.EXAMPLE.COM')['message']
        );
    }

    public function test_rejects_an_install_from_another_site(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $wordpress = $this->wordpress($other);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpDomainReplaceService::class)->run($site, $wordpress, 'old.example.com', 'new.example.com');

        $this->assertFalse($result['success']);
        $this->assertSame('This WordPress install does not belong to the site.', $result['message']);
    }

    public function test_hides_daemon_error_details(): void
    {
        $site = Site::factory()->create();
        $wordpress = $this->wordpress($site);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpDomainReplaceService::class)->run($site, $wordpress, 'old.example.com', 'new.example.com');

        $this->assertFalse($result['success']);
        $this->assertSame('Could not replace this domain.', $result['message']);
        $this->assertStringNotContainsString('secret daemon detail', json_encode($result) ?: '');
    }
}
