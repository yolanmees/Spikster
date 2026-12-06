<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MigrationResyncApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Server::factory()->create(['default' => true, 'name' => 'Default Server', 'ip' => '10.0.0.1']);
    }

    private function tokenHeaders(): array
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return ['Authorization' => 'Bearer '.$user->createToken('migration-resync')->plainTextToken];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'source' => 'plesk',
            'data' => [
                'databases' => [
                    ['name' => 'resync_db', 'site_domain' => 'resync.example.com', 'users' => [['username' => 'resync_user']]],
                ],
                'mailboxes' => [
                    ['email' => 'resync@example.com', 'domain' => 'resync.example.com', 'quota_mb' => 4096],
                ],
            ],
        ];
    }

    public function test_resync_preview_does_not_write(): void
    {
        Site::factory()->create(['domain' => 'resync.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/resync-preview', $this->payload())
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('estimated_changes', 2)
            ->assertJsonPath('breakdown.databases_created', 1)
            ->assertJsonPath('breakdown.mailboxes_created', 1);

        $this->assertDatabaseCount('databases', 0);
        $this->assertDatabaseCount('email_accounts', 0);
    }

    public function test_resync_creates_databases_and_mailboxes_for_an_existing_site(): void
    {
        Site::factory()->create(['domain' => 'resync.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/resync', $this->payload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('created', 2)
            ->assertJsonPath('updated', 0)
            ->assertJsonPath('skipped', 0)
            ->assertJsonPath('failed', 0);

        $this->assertDatabaseHas('databases', ['database_name' => 'resync_db']);
        $this->assertDatabaseHas('email_accounts', ['email' => 'resync@example.com', 'quota_mb' => 4096]);
    }

    public function test_resync_skips_items_without_a_site(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/resync', $this->payload())
            ->assertOk()
            ->assertJsonPath('created', 0)
            ->assertJsonPath('skipped', 2)
            ->assertJsonPath('completed', true);

        $this->assertDatabaseCount('databases', 0);
        $this->assertDatabaseCount('email_accounts', 0);
    }

    public function test_resync_rejects_bad_data(): void
    {
        $payload = $this->payload();
        $payload['data']['mailboxes'][0]['email'] = 'not-an-email';

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/resync', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('data.mailboxes.0.email');

        $this->assertDatabaseCount('databases', 0);
    }

    public function test_user_without_site_create_permission_is_refused(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role')->plainTextToken])
            ->postJson('/api/migrations/resync', $this->payload())
            ->assertStatus(403);

        $this->assertDatabaseCount('databases', 0);
    }

    public function test_guest_is_refused(): void
    {
        $this->postJson('/api/migrations/resync', $this->payload())
            ->assertStatus(401);

        $this->assertDatabaseCount('databases', 0);
    }
}
