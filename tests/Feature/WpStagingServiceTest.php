<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use App\Services\DatabaseCloneService;
use App\Services\DatabaseService;
use App\Services\RemoteDaemonService;
use App\Services\WpStagingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WpStagingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function database(Site $site, string $name): Database
    {
        return Database::create([
            'site_id' => $site->site_id,
            'user_id' => User::factory()->create()->getKey(),
            'database_name' => $name,
        ]);
    }

    private function databaseUser(Site $site): DatabaseUser
    {
        return tap(new DatabaseUser, function (DatabaseUser $user) use ($site): void {
            $user->site_id = $site->site_id;
            $user->user_id = User::factory()->create()->getKey();
            $user->username = 'wp_user';
            $user->password = 'secret';
            $user->save();
        });
    }

    private function wordpress(Site $site, DatabaseUser $dbUser, ?Wordpress $source = null): Wordpress
    {
        return Wordpress::create([
            'path' => '/home/'.$site->username.'/wordpress',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $this->database($site, 'wp_'.substr(bin2hex(random_bytes(4)), 0, 6))->getKey(),
            'database_user_id' => $dbUser->getKey(),
            'staging_of' => $source?->getKey(),
        ]);
    }

    public function test_create_clones_the_database_and_sends_a_checked_daemon_action(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $targetDatabase = $this->database($site, 'wp_stg_ab12cd34');

        $clone = $this->createMock(DatabaseCloneService::class);
        $clone->expects($this->once())->method('clone')
            ->with(
                $this->callback(fn (Database $arg) => $arg->getKey() === $source->database_id),
                $this->callback(fn (string $name) => str_starts_with($name, 'wp_stg_'))
            )
            ->willReturn(['success' => true, 'database' => $targetDatabase]);

        $databases = $this->createMock(DatabaseService::class);
        $databases->expects($this->once())->method('linkDatabaseUser')
            ->with($dbUser->getKey(), $targetDatabase->getKey(), $site->site_id)
            ->willReturn(['success' => true]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'site.wp-staging-create',
                $this->callback(fn ($params) => $params['username'] === 'siteuser'
                    && $params['source_path'] === '/home/siteuser/wordpress'
                    && $params['path'] === '/home/siteuser/staging-staging-new-example-com'
                    && $params['database'] === 'wp_stg_ab12cd34'
                    && $params['from'] === 'old.example.com'
                    && $params['to'] === 'staging.new.example.com')
            )
            ->willReturn(['success' => true]);

        $result = (new WpStagingService($daemon, $clone, $databases))->create($site, $source, ' Staging.New.Example.Com ');

        $this->assertTrue($result['success']);
        $this->assertInstanceOf(Wordpress::class, $result['wordpress']);
        $this->assertSame($source->getKey(), $result['wordpress']->staging_of);
        $this->assertSame('staging.new.example.com', $result['wordpress']->staging_domain);
        $this->assertDatabaseHas('wordpresses', ['id' => $result['wordpress']->getKey(), 'staging_of' => $source->getKey()]);
    }

    public function test_create_rejects_unsafe_input_without_daemon_or_database_work(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $other = $this->wordpress($site, $dbUser, $source);

        $clone = $this->createMock(DatabaseCloneService::class);
        $clone->expects($this->never())->method('clone');
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DatabaseCloneService::class, $clone);
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $service = app(WpStagingService::class);

        $this->assertSame(
            'Use a plain domain such as staging.example.com.',
            $service->create($site, $source, 'https://staging.example.com/path')['message']
        );
        $this->assertSame(
            'The staging domain must differ from the site domain.',
            $service->create($site, $source, 'OLD.EXAMPLE.COM')['message']
        );
        $this->assertSame(
            'A staging install cannot be used as a source.',
            $service->create($site, $other, 'staging.example.com')['message']
        );

        $foreignSite = Site::factory()->create();
        $foreign = $this->wordpress($foreignSite, $this->databaseUser($foreignSite));
        $this->assertSame(
            'This WordPress install does not belong to the site.',
            $service->create($site, $foreign, 'staging.example.com')['message']
        );
    }

    public function test_create_stops_when_the_database_clone_fails(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);

        $clone = $this->createMock(DatabaseCloneService::class);
        $clone->method('clone')->willReturn(['success' => false, 'message' => 'failed']);
        $this->app->instance(DatabaseCloneService::class, $clone);
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpStagingService::class)->create($site, $source, 'staging.example.com');

        $this->assertFalse($result['success']);
        $this->assertSame('Could not clone the source database.', $result['message']);
    }

    public function test_push_sends_only_the_selected_parts_with_the_safe_domains(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->anything(),
                'site.wp-staging-push',
                $this->callback(fn ($params) => $params['username'] === 'siteuser'
                    && $params['path'] === '/home/siteuser/wordpress'
                    && $params['staging_path'] === '/home/siteuser/staging-example'
                    && $params['parts'] === 'database,plugins,themes,uploads'
                    && $params['from'] === 'staging.example.com'
                    && $params['to'] === 'old.example.com')
            )
            ->willReturn(['success' => true, 'output' => "uploads pushed\nplugins pushed\nthemes pushed"]);

        $result = (new WpStagingService($daemon, $this->createMock(DatabaseCloneService::class), $this->createMock(DatabaseService::class)))->push($site, $staging, ['uploads', 'plugins', 'themes', 'database', 'database']);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('plugins pushed', $result['output']);
        $this->assertStringContainsString('themes pushed', $result['output']);
        $this->assertStringContainsString('database and plugins and themes and uploads', $result['message']);
    }

    public function test_push_rejects_unknown_parts_and_non_staging_installs(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $service = app(WpStagingService::class);

        $this->assertSame(
            'This install is not a staging copy.',
            $service->push($site, $source, ['database'])['message']
        );
        $this->assertSame('This install is not a staging copy.', $service->push($site, $source, [])['message']);

        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);
        $this->assertSame(
            'Choose one or more of database, uploads, plugins and themes.',
            $service->push($site, $staging, ['mu-plugins'])['message']
        );
        $this->assertSame('Choose one or more of database, uploads, plugins and themes.', $service->push($site, $staging, [])['message']);
    }

    public function test_push_hides_daemon_error_details(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));
        $this->app->instance(RemoteDaemonService::class, $daemon);

        $result = app(WpStagingService::class)->push($site, $staging, ['uploads']);

        $this->assertFalse($result['success']);
        $this->assertSame('Could not push the staging copy.', $result['message']);
        $this->assertStringNotContainsString('secret daemon detail', json_encode($result) ?: '');
    }

    public function test_delete_removes_files_database_and_the_staging_record(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com', 'username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $stagingDatabase = $this->database($site, 'wp_stg_ab12cd34');
        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $stagingDatabase->getKey(),
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->server->getKey()),
                'site.wp-staging-delete',
                $this->callback(fn ($params) => $params['username'] === 'siteuser'
                    && $params['path'] === '/home/siteuser/staging-example'
                    && count($params) === 2)
            )
            ->willReturn(['success' => true, 'output' => 'staging files removed']);

        $databases = $this->createMock(DatabaseService::class);
        $databases->expects($this->once())->method('deleteDatabase')
            ->with($stagingDatabase->getKey(), $site->site_id)
            ->willReturn(['success' => true, 'message' => 'Database deleted.']);

        $result = (new WpStagingService($daemon, $this->createMock(DatabaseCloneService::class), $databases))
            ->delete($site, $staging);

        $this->assertTrue($result['success']);
        $this->assertSame('Staging copy deleted.', $result['message']);
        $this->assertStringContainsString('staging files removed', $result['output']);
        $this->assertDatabaseMissing('wordpresses', ['id' => $staging->getKey()]);
    }

    public function test_delete_rejects_non_staging_and_foreign_installs_without_daemon_work(): void
    {
        $site = Site::factory()->create(['username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $foreignSite = Site::factory()->create();
        $foreign = $this->wordpress($foreignSite, $this->databaseUser($foreignSite), $source);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');
        $databases = $this->createMock(DatabaseService::class);
        $databases->expects($this->never())->method('deleteDatabase');
        $service = new WpStagingService($daemon, $this->createMock(DatabaseCloneService::class), $databases);

        $this->assertSame('This install is not a staging copy.', $service->delete($site, $source)['message']);
        $this->assertSame('This staging copy does not belong to the site.', $service->delete($site, $foreign)['message']);
    }

    public function test_delete_keeps_the_record_when_the_database_delete_fails(): void
    {
        $site = Site::factory()->create(['username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $stagingDatabase = $this->database($site, 'wp_stg_ab12cd34');
        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $stagingDatabase->getKey(),
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => true]);
        $databases = $this->createMock(DatabaseService::class);
        $databases->method('deleteDatabase')->willReturn(['success' => false, 'message' => 'failed']);

        $result = (new WpStagingService($daemon, $this->createMock(DatabaseCloneService::class), $databases))
            ->delete($site, $staging);

        $this->assertFalse($result['success']);
        $this->assertSame('Staging files were removed, but the database was not deleted.', $result['message']);
        $this->assertDatabaseHas('wordpresses', ['id' => $staging->getKey()]);
    }

    public function test_delete_keeps_the_record_when_the_daemon_fails(): void
    {
        $site = Site::factory()->create(['username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willReturn(['success' => false]);
        $databases = $this->createMock(DatabaseService::class);
        $databases->expects($this->never())->method('deleteDatabase');

        $result = (new WpStagingService($daemon, $this->createMock(DatabaseCloneService::class), $databases))
            ->delete($site, $staging);

        $this->assertFalse($result['success']);
        $this->assertSame('Could not delete the staging copy.', $result['message']);
        $this->assertDatabaseHas('wordpresses', ['id' => $staging->getKey()]);
    }

    public function test_delete_hides_daemon_error_details(): void
    {
        $site = Site::factory()->create(['username' => 'siteuser']);
        $dbUser = $this->databaseUser($site);
        $source = $this->wordpress($site, $dbUser);
        $staging = Wordpress::create([
            'path' => '/home/siteuser/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->method('send')->willThrowException(new \RuntimeException('secret daemon detail'));

        $result = (new WpStagingService($daemon, $this->createMock(DatabaseCloneService::class), $this->createMock(DatabaseService::class)))
            ->delete($site, $staging);

        $this->assertSame('Could not delete the staging copy.', $result['message']);
        $this->assertStringNotContainsString('secret daemon detail', json_encode($result) ?: '');
    }
}
