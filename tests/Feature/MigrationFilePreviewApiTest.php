<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MigrationFilePreviewApiTest extends TestCase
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

        return ['Authorization' => 'Bearer '.$user->createToken('migration-file-preview')->plainTextToken];
    }

    /**
     * @return array<string, mixed>
     */
    private function exportData(): array
    {
        return [
            'sites' => [
                ['domain' => 'uploaded.example.com', 'username' => 'uploaded'],
            ],
            'databases' => [
                ['name' => 'uploaded_db', 'site_domain' => 'uploaded.example.com'],
            ],
            'dns' => [
                ['domain' => 'uploaded.example.com', 'type' => 'A', 'zone' => 'uploaded.example.com', 'value' => '192.0.2.11'],
            ],
            'mailboxes' => [
                ['email' => 'admin@uploaded.example.com', 'domain' => 'uploaded.example.com'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportFile(array $data): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('export.json', json_encode($data));
    }

    public function test_preview_file_reports_counts_without_writing(): void
    {
        $response = $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/preview-file', [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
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
        $this->assertDatabaseMissing('sites', ['domain' => 'uploaded.example.com']);
        $this->assertDatabaseMissing('email_accounts', ['email' => 'admin@uploaded.example.com']);
    }

    public function test_preview_file_accepts_cpanel_and_directadmin_sources(): void
    {
        foreach (['cpanel', 'directadmin'] as $source) {
            $this->withHeaders($this->tokenHeaders())
                ->post('/api/migrations/preview-file', [
                    'source' => $source,
                    'file' => $this->exportFile($this->exportData()),
                ])
                ->assertOk()
                ->assertJsonPath('source', $source);
        }

        $this->assertDatabaseMissing('sites', ['domain' => 'uploaded.example.com']);
    }

    public function test_preview_file_reports_domain_conflicts(): void
    {
        Site::factory()->create(['domain' => 'uploaded.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/preview-file', [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
            ])
            ->assertOk()
            ->assertJsonPath('domain_conflicts.0', 'uploaded.example.com');
    }

    public function test_preview_file_rejects_invalid_json(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/preview-file', [
                'source' => 'plesk',
                'file' => UploadedFile::fake()->createWithContent('broken.json', '{not json'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseMissing('sites', ['domain' => 'uploaded.example.com']);
    }

    public function test_preview_file_rejects_export_without_a_domain(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/preview-file', [
                'source' => 'plesk',
                'file' => $this->exportFile(['sites' => [['username' => 'no-domain']]]),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('data.sites.0.domain');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_preview_file_rejects_large_and_unknown_uploads(): void
    {
        $headers = $this->tokenHeaders();

        $this->withHeaders($headers)
            ->post('/api/migrations/preview-file', [
                'source' => 'plesk',
                'file' => UploadedFile::fake()->create('large.json', 3000, 'application/json'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->withHeaders($headers)
            ->post('/api/migrations/preview-file', [
                'source' => 'unknown',
                'file' => $this->exportFile($this->exportData()),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('source');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_user_without_site_create_permission_is_refused(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role')->plainTextToken])
            ->post('/api/migrations/preview-file', [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
            ])
            ->assertStatus(403);

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_guest_is_refused(): void
    {
        $this->post('/api/migrations/preview-file', [
            'source' => 'plesk',
            'file' => $this->exportFile($this->exportData()),
        ])->assertStatus(401);

        $this->assertDatabaseCount('sites', 0);
    }
}
