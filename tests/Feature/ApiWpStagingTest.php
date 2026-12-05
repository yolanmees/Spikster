<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Site;
use App\Models\User;
use App\Models\Wordpress;
use App\Services\WpStagingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiWpStagingTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    private function wordpress(Site $site, ?Wordpress $source = null, ?string $domain = null): Wordpress
    {
        $database = Database::create([
            'site_id' => $site->site_id,
            'user_id' => User::factory()->create()->getKey(),
            'database_name' => 'wp_'.bin2hex(random_bytes(4)),
        ]);
        $dbUser = tap(new DatabaseUser, function (DatabaseUser $user) use ($site): void {
            $user->site_id = $site->site_id;
            $user->user_id = User::factory()->create()->getKey();
            $user->username = 'wp_user';
            $user->password = 'secret';
            $user->save();
        });

        return Wordpress::create([
            'path' => '/home/'.$site->username.'/wordpress'.($source?->getKey() ?? ''),
            'username' => 'admin',
            'password' => 'secret',
            'site_id' => $site->site_id,
            'database_id' => $database->getKey(),
            'database_user_id' => $dbUser->getKey(),
            'staging_domain' => $domain,
            'staging_of' => $source?->getKey(),
        ]);
    }

    public function test_index_lists_only_the_staging_copies_of_the_source(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $source = $this->wordpress($site);
        $other = $this->wordpress($site);
        $this->wordpress($site, $source, 'staging.example.com');
        $this->wordpress($site, $other, 'other.example.com');

        $this->getJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'staging')
            ->assertJsonPath('staging.0.domain', 'staging.example.com');
    }

    public function test_create_passes_the_domain_to_the_service(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('create')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->getKey()),
                $this->callback(fn ($arg) => $arg->getKey() === $source->getKey()),
                'staging.example.com'
            )
            ->willReturn(['success' => true, 'message' => 'Staging copy created.', 'wordpress' => $staging]);
        $this->app->instance(WpStagingService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", [
            'staging_domain' => 'staging.example.com',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Staging copy created.')
            ->assertJsonPath('wordpress.id', $staging->getKey());
    }

    public function test_push_sends_the_selected_parts(): void
    {
        $site = Site::factory()->create(['domain' => 'old.example.com']);
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('push')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->getKey()),
                $this->callback(fn ($arg) => $arg->getKey() === $staging->getKey()),
                ['plugins', 'themes']
            )
            ->willReturn(['success' => true, 'message' => 'Pushed plugins and themes.', 'output' => 'plugins pushed']);
        $this->app->instance(WpStagingService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$staging->getKey()}/push", [
            'parts' => ['plugins', 'themes'],
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('output', 'plugins pushed');
    }

    public function test_create_requires_authentication(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);

        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", [
            'staging_domain' => 'staging.example.com',
        ])->assertUnauthorized();
    }

    public function test_create_and_push_reject_bad_input(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('create');
        $service->expects($this->never())->method('push');
        $this->app->instance(WpStagingService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", [], $this->headers)
            ->assertUnprocessable();
        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$staging->getKey()}/push", [
            'parts' => ['plugins', 'mu-plugins'],
        ], $this->headers)->assertUnprocessable();
    }

    public function test_push_rejects_a_staging_copy_of_another_install(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $foreign = $this->wordpress($site, $this->wordpress($site), 'other.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('push');
        $this->app->instance(WpStagingService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$foreign->getKey()}/push", [
            'parts' => ['uploads'],
        ], $this->headers)->assertNotFound();
    }

    public function test_create_reports_a_failed_service_result(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);

        $service = $this->createMock(WpStagingService::class);
        $service->method('create')->willReturn(['success' => false, 'message' => 'Use a plain domain.']);
        $this->app->instance(WpStagingService::class, $service);

        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", [
            'staging_domain' => 'not a domain',
        ], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Use a plain domain.');
    }

    public function test_staging_actions_are_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');

        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('create');
        $service->expects($this->never())->method('push');
        $this->app->instance(WpStagingService::class, $service);

        $this->getJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", $headers)->assertForbidden();
        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging", [
            'staging_domain' => 'staging.example.com',
        ], $headers)->assertForbidden();
        $this->postJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$staging->getKey()}/push", [
            'parts' => ['uploads'],
        ], $headers)->assertForbidden();
    }

    public function test_delete_calls_the_service_and_returns_the_result(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->once())->method('delete')
            ->with(
                $this->callback(fn ($arg) => $arg->getKey() === $site->getKey()),
                $this->callback(fn ($arg) => $arg->getKey() === $staging->getKey())
            )
            ->willReturn(['success' => true, 'message' => 'Staging copy deleted.', 'output' => 'staging files removed']);
        $this->app->instance(WpStagingService::class, $service);

        $this->deleteJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$staging->getKey()}", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Staging copy deleted.')
            ->assertJsonPath('output', 'staging files removed');
    }

    public function test_delete_rejects_a_copy_of_another_install(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $foreign = $this->wordpress($site, $this->wordpress($site), 'other.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('delete');
        $this->app->instance(WpStagingService::class, $service);
        $this->deleteJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$foreign->getKey()}", [], $this->headers)
            ->assertNotFound();
    }

    public function test_delete_reports_a_failed_service_result(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');

        $service = $this->createMock(WpStagingService::class);
        $service->method('delete')->willReturn(['success' => false, 'message' => 'Could not delete the staging copy.']);
        $this->app->instance(WpStagingService::class, $service);
        $this->deleteJson("/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$staging->getKey()}", [], $this->headers)
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Could not delete the staging copy.');
    }

    public function test_delete_requires_authentication_and_permission(): void
    {
        $site = Site::factory()->create();
        $source = $this->wordpress($site);
        $staging = $this->wordpress($site, $source, 'staging.example.com');
        $url = "/api/sites/{$site->site_id}/wordpress/{$source->getKey()}/staging/{$staging->getKey()}";

        $service = $this->createMock(WpStagingService::class);
        $service->expects($this->never())->method('delete');
        $this->app->instance(WpStagingService::class, $service);
        $this->deleteJson($url)->assertUnauthorized();

        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
        $this->deleteJson($url, [], $headers)->assertForbidden();
    }
}
