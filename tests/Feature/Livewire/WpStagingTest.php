<?php

namespace Tests\Feature\Livewire;

use App\Livewire\WordPress\WpStaging;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use App\Services\WpStagingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WpStagingTest extends TestCase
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
        $database = Database::create([
            'site_id' => $site->site_id,
            'user_id' => User::factory()->create()->getKey(),
            'database_name' => 'wp_prod',
        ]);
        $dbUser = tap(new DatabaseUser, function (DatabaseUser $user) use ($site): void {
            $user->site_id = $site->site_id;
            $user->user_id = User::factory()->create()->getKey();
            $user->username = 'wp_user';
            $user->password = 'secret';
            $user->save();
        });

        return Wordpress::create([
            'path' => '/home/'.$site->username.'/wordpress',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $database->getKey(),
            'database_user_id' => $dbUser->getKey(),
        ]);
    }

    public function test_create_shows_the_new_staging_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $source = $this->wordpress($site);
        $staging = Wordpress::create([
            'path' => '/home/'.$site->username.'/staging-staging-example-com',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $source->database_user_id,
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('create')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->getKey()),
                $this->callback(fn ($arg) => $arg->getKey() === $source->getKey()),
                'staging.example.com'
            )
            ->willReturn(['success' => true, 'message' => 'Staging copy created.', 'wordpress' => $staging]);
        $this->app->instance(WpStagingService::class, $service);

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->set('stagingDomain', 'staging.example.com')
            ->call('create')
            ->assertSet('message', 'Staging copy created.')
            ->assertSee('staging.example.com');
    }

    public function test_push_sends_the_selected_parts_and_shows_the_output(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $source = $this->wordpress($site);
        $staging = Wordpress::create([
            'path' => '/home/'.$site->username.'/staging-staging-example-com',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $source->database_user_id,
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('push')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->getKey()),
                $this->callback(fn ($arg) => $arg->getKey() === $staging->getKey()),
                ['database']
            )
            ->willReturn(['success' => true, 'message' => 'Pushed database.', 'output' => 'database pushed']);
        $this->app->instance(WpStagingService::class, $service);

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->set('stagingId', $staging->getKey())
            ->set('parts', ['database'])
            ->call('push')
            ->assertSet('message', 'Pushed database.')
            ->assertSee('database pushed');
    }

    public function test_push_accepts_plugins_and_themes(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $source = $this->wordpress($site);
        $staging = Wordpress::create([
            'path' => '/home/'.$site->username.'/staging-staging-example-com',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $source->database_user_id,
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('push')
            ->with(
                $this->anything(),
                $this->callback(fn ($arg) => $arg->getKey() === $staging->getKey()),
                ['plugins', 'themes']
            )
            ->willReturn(['success' => true, 'message' => 'Pushed plugins and themes.', 'output' => 'plugins pushed']);
        $this->app->instance(WpStagingService::class, $service);

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->set('stagingId', $staging->getKey())
            ->set('parts', ['plugins', 'themes'])
            ->call('push')
            ->assertSet('message', 'Pushed plugins and themes.')
            ->assertSee('plugins pushed');
    }

    public function test_actions_are_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('create');
        $service->expects($this->never())->method('push');
        $this->app->instance(WpStagingService::class, $service);
        $this->actingAs(User::factory()->create());

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->call('create')
            ->assertForbidden();
    }

    public function test_delete_removes_the_selected_copy_and_clears_the_selection(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $staging = Wordpress::create([
            'path' => '/home/'.$site->username.'/staging-staging-example-com',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $source->database_user_id,
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('delete')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->getKey()),
                $this->callback(fn ($arg) => $arg->getKey() === $staging->getKey())
            )
            ->willReturn(['success' => true, 'message' => 'Staging copy deleted.', 'output' => 'staging files removed']);
        $this->app->instance(WpStagingService::class, $service);

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->set('stagingId', $staging->getKey())
            ->set('parts', ['database'])
            ->call('delete')
            ->assertSet('message', 'Staging copy deleted.')
            ->assertSet('stagingId', null)
            ->assertSet('parts', [])
            ->assertSee('staging files removed');
    }

    public function test_delete_needs_a_selected_copy_and_permission(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('delete');
        $this->app->instance(WpStagingService::class, $service);

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->call('delete')
            ->assertSet('message', 'Choose a staging copy first.');

        $this->actingAs(User::factory()->create());
        $staging = Wordpress::create([
            'path' => '/home/'.$site->username.'/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $source->database_user_id,
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);
        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->set('stagingId', $staging->getKey())
            ->call('delete')
            ->assertForbidden();
    }

    public function test_delete_button_is_shown_for_a_staging_copy(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        Wordpress::create([
            'path' => '/home/'.$site->username.'/staging-example',
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $source->database_id,
            'database_user_id' => $source->database_user_id,
            'staging_domain' => 'staging.example.com',
            'staging_of' => $source->getKey(),
        ]);

        Livewire::test(WpStaging::class, ['site' => $site, 'wordpress' => $source])
            ->assertSee('Delete staging copy');
    }
}
