<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationBackupApiTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Server::factory()->create(['default' => true, 'name' => 'Default Server', 'ip' => '10.0.0.1']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempPaths as $path) {
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                (new Process(['rm', '-rf', $path]))->run();
            }
        }

        parent::tearDown();
    }

    private function tokenHeaders(): array
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return ['Authorization' => 'Bearer '.$user->createToken('migration-backup')->plainTextToken];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function backupFile(array $data, ?string $rawJson = null): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-migration-api-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/export/migration.json', $rawJson ?? json_encode($data));
        file_put_contents($dir.'/database.sql.gz', 'dump');
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        return new UploadedFile($archive, 'site-backup.tar.gz', 'application/gzip', null, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function exportData(): array
    {
        return [
            'sites' => [['domain' => 'backup.example.com', 'username' => 'backup']],
            'databases' => [['name' => 'backup_db', 'site_domain' => 'backup.example.com']],
            'dns' => [['domain' => 'backup.example.com', 'type' => 'A', 'zone' => 'backup.example.com', 'value' => '192.0.2.30']],
            'mailboxes' => [['email' => 'admin@backup.example.com', 'domain' => 'backup.example.com']],
        ];
    }

    public function test_preview_backup_reports_counts_without_writing(): void
    {
        $response = $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/preview-backup', [
                'source' => 'plesk',
                'file' => $this->backupFile($this->exportData()),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'plesk')
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('estimated_imports', 4)
            ->assertJsonPath('breakdown.sites', 1)
            ->assertJsonPath('breakdown.mailboxes', 1)
            ->assertJsonPath('preflight.passed', true)
            ->assertJsonPath('other_files.0', './database.sql.gz');
        $this->assertStringEndsWith('migration.json', $response->json('export_file'));
        $this->assertDatabaseMissing('sites', ['domain' => 'backup.example.com']);
        $this->assertDatabaseMissing('email_accounts', ['email' => 'admin@backup.example.com']);
    }

    public function test_preview_backup_reports_domain_conflicts(): void
    {
        Site::factory()->create(['domain' => 'backup.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/preview-backup', [
                'source' => 'plesk',
                'file' => $this->backupFile($this->exportData()),
            ])
            ->assertOk()
            ->assertJsonPath('domain_conflicts.0', 'backup.example.com');
    }

    public function test_import_backup_creates_records(): void
    {
        $response = $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/import-backup', [
                'source' => 'cpanel',
                'file' => $this->backupFile($this->exportData()),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('source', 'cpanel')
            ->assertJsonPath('completed', true)
            ->assertJsonPath('fail_count', 0);
        $this->assertDatabaseHas('sites', ['domain' => 'backup.example.com']);
        $this->assertDatabaseHas('databases', ['database_name' => 'backup_db']);
        $this->assertDatabaseHas('email_accounts', ['email' => 'admin@backup.example.com']);
    }

    public function test_import_backup_is_blocked_by_conflicts(): void
    {
        Site::factory()->create(['domain' => 'backup.example.com']);

        $this->withHeaders($this->tokenHeaders())
            ->post('/api/migrations/import-backup', [
                'source' => 'plesk',
                'file' => $this->backupFile($this->exportData()),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('sites', 1);
        $this->assertDatabaseCount('databases', 0);
    }

    public function test_backup_routes_reject_bad_input_and_guests(): void
    {
        $headers = $this->tokenHeaders();

        $this->withHeaders($headers)
            ->post('/api/migrations/preview-backup', [
                'source' => 'plesk',
                'file' => $this->backupFile([], '{not json'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->withHeaders($headers)
            ->post('/api/migrations/preview-backup', [
                'source' => 'unknown',
                'file' => $this->backupFile($this->exportData()),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('source');

        $this->withHeaders($headers)
            ->post('/api/migrations/import-backup', [
                'source' => 'plesk',
                'file' => UploadedFile::fake()->createWithContent('bad.tar.gz', 'not a tar'),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_guest_is_refused(): void
    {
        $this->post('/api/migrations/preview-backup', [
            'source' => 'plesk',
            'file' => $this->backupFile($this->exportData()),
        ])->assertStatus(401);

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_user_without_site_create_permission_is_refused(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-role')->plainTextToken])
            ->post('/api/migrations/preview-backup', [
                'source' => 'plesk',
                'file' => $this->backupFile($this->exportData()),
            ])
            ->assertStatus(403);

        $this->assertDatabaseCount('sites', 0);
    }
}
