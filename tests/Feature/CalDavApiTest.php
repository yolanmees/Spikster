<?php

namespace Tests\Feature;

use App\Jobs\Email\ProvisionDavSSH;
use App\Jobs\Email\SetupDavSSH;
use App\Models\EmailAccount;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CalDavApiTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('dav-test')->plainTextToken];
    }

    public function test_discovery_urls_are_returned_for_a_site(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->getJson("/api/sites/{$site->site_id}/email/dav", $this->headers)
            ->assertOk()
            ->assertJsonPath('discovery.caldav_url', 'https://example.test/.well-known/caldav')
            ->assertJsonPath('discovery.carddav_url', 'https://example.test/.well-known/carddav')
            ->assertJsonPath('discovery.caldav_endpoint', 'https://example.test/caldav/')
            ->assertJsonPath('discovery.carddav_endpoint', 'https://example.test/carddav/');
    }

    public function test_setup_queues_discovery_for_the_site_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/dav/setup", [], $this->headers)
            ->assertStatus(202)
            ->assertJsonPath('discovery.caldav_url', 'https://example.test/.well-known/caldav');

        Queue::assertPushed(SetupDavSSH::class, fn (SetupDavSSH $job) => $job->domain === 'example.test');
    }

    public function test_provision_queues_default_folders_for_all_site_mailboxes(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'alice@example.test',
            'password' => 'secret123',
        ]);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'bob@example.test',
            'password' => 'secret123',
        ]);

        $this->postJson("/api/sites/{$site->site_id}/email/dav/provision", [], $this->headers)
            ->assertStatus(202)
            ->assertJsonPath('message', 'Calendar and contacts folders queued');

        Queue::assertPushed(ProvisionDavSSH::class, function (ProvisionDavSSH $job) {
            return $job->domain === 'example.test'
                && $job->usernames === ['alice', 'bob'];
        });
    }

    public function test_dav_routes_require_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/dav")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/email/dav/setup")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/email/dav/provision")->assertUnauthorized();
    }
}
