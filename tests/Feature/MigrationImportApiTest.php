<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MigrationImportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Server::factory()->create(['default' => true, 'name' => 'Default Server', 'ip' => '10.0.0.1']);
    }

    private function tokenHeaders(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $user->assignRole('Super Admin');

        return ['Authorization' => 'Bearer '.$user->createToken('migration-import-api')->plainTextToken];
    }

    /**
     * @return array<string, mixed>
     */
    private function exportData(): array
    {
        return [
            'sites' => [
                ['domain' => 'imported.example.com', 'username' => 'imported'],
            ],
            'databases' => [
                ['name' => 'imported_db', 'site_domain' => 'imported.example.com'],
            ],
            'dns' => [
                ['domain' => 'imported.example.com', 'type' => 'A', 'zone' => 'imported.example.com', 'value' => '192.0.2.10'],
            ],
            'mailboxes' => [
                ['email' => 'admin@imported.example.com', 'domain' => 'imported.example.com'],
            ],
        ];
    }

    public function test_preview_reports_counts_without_writing(): void
    {
        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/preview', [
                'source' => 'plesk',
                'data' => $this->exportData(),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'plesk')
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('estimated_imports', 4)
            ->assertJsonPath('breakdown.sites', 1)
            ->assertJsonPath('breakdown.databases', 1)
            ->assertJsonPath('breakdown.dns_records', 1)
            ->assertJsonPath('breakdown.mailboxes', 1)
            ->assertJsonPath('preflight.passed', true);
        $this->assertDatabaseMissing('sites', ['domain' => 'imported.example.com']);
        $this->assertDatabaseMissing('email_accounts', ['email' => 'admin@imported.example.com']);
    }

    public function test_preview_accepts_cpanel_and_directadmin_sources(): void
    {
        foreach (['cpanel', 'directadmin'] as $source) {
            $this->withHeaders($this->tokenHeaders())
                ->postJson('/api/migrations/preview', [
                    'source' => $source,
                    'data' => $this->exportData(),
                ])
                ->assertOk()
                ->assertJsonPath('source', $source);
        }

        $this->assertDatabaseMissing('sites', ['domain' => 'imported.example.com']);
    }

    public function test_preview_reports_domain_conflicts(): void
    {
        Site::factory()->create(['domain' => 'imported.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/preview', [
                'source' => 'plesk',
                'data' => $this->exportData(),
            ])
            ->assertOk()
            ->assertJsonPath('domain_conflicts.0', 'imported.example.com');
    }

    public function test_import_creates_records_from_an_export(): void
    {
        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import', [
                'source' => 'plesk',
                'data' => $this->exportData(),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'plesk')
            ->assertJsonPath('completed', true)
            ->assertJsonPath('fail_count', 0);
        $this->assertSame(4, $response->json('success_count'));
        $this->assertDatabaseHas('sites', ['domain' => 'imported.example.com']);
        $this->assertDatabaseHas('databases', ['database_name' => 'imported_db']);
        $this->assertDatabaseHas('email_accounts', ['email' => 'admin@imported.example.com']);
    }

    public function test_import_skips_domains_that_already_exist(): void
    {
        Site::factory()->create(['domain' => 'imported.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import', [
                'source' => 'plesk',
                'data' => $this->exportData(),
            ])
            ->assertOk()
            ->assertJsonPath('completed', true)
            ->assertJsonPath('success_count', 3);
    }

    public function test_import_accepts_cpanel_and_directadmin_sources(): void
    {
        foreach (['cpanel', 'directadmin'] as $source) {
            $domain = $source.'.example.com';

            $this->withHeaders($this->tokenHeaders())
                ->postJson('/api/migrations/import', [
                    'source' => $source,
                    'data' => ['sites' => [['domain' => $domain, 'username' => $source.'_user']]],
                ])
                ->assertOk()
                ->assertJsonPath('source', $source)
                ->assertJsonPath('completed', true);

            $this->assertDatabaseHas('sites', ['domain' => $domain]);
        }
    }

    public function test_unknown_source_is_rejected(): void
    {
        $headers = $this->tokenHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/migrations/preview', [
                'source' => 'unknown',
                'data' => $this->exportData(),
            ])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->postJson('/api/migrations/import', [
                'source' => 'unknown',
                'data' => $this->exportData(),
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('sites', ['domain' => 'imported.example.com']);
    }

    public function test_invalid_export_data_is_rejected(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/migrations/import', [
                'source' => 'plesk',
                'data' => ['sites' => [['username' => 'no-domain']]],
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_user_without_site_create_permission_is_refused(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role')->plainTextToken])
            ->postJson('/api/migrations/preview', [
                'source' => 'plesk',
                'data' => $this->exportData(),
            ])
            ->assertStatus(403);

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role-import')->plainTextToken])
            ->postJson('/api/migrations/import', [
                'source' => 'plesk',
                'data' => $this->exportData(),
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('sites', ['domain' => 'imported.example.com']);
    }

    public function test_guest_is_refused(): void
    {
        $this->postJson('/api/migrations/import', [
            'source' => 'plesk',
            'data' => $this->exportData(),
        ])->assertStatus(401);

        $this->assertDatabaseMissing('sites', ['domain' => 'imported.example.com']);
    }
}
