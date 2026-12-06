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

class MigrationBackupPanelTest extends TestCase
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

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function backupFile(): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-migration-panel-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/export/migration.json', json_encode([
            'sites' => [['domain' => 'panel-backup.example.com', 'username' => 'panelbackup']],
            'databases' => [['name' => 'panel_backup_db', 'site_domain' => 'panel-backup.example.com']],
        ]));
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        return new UploadedFile($archive, 'panel-backup.tar.gz', 'application/gzip', null, true);
    }

    public function test_upload_page_accepts_a_backup_archive(): void
    {
        $this->actingAs($this->admin())
            ->get(route('migration.import.show'))
            ->assertOk()
            ->assertSee('JSON export or backup archive')
            ->assertSee('Backup archives up to 20 MB');
    }

    public function test_backup_dry_run_and_confirm_work_in_the_panel(): void
    {
        $user = $this->admin();
        $preview = $this->actingAs($user)
            ->post(route('migration.import.preview'), [
                'source' => 'plesk',
                'file' => $this->backupFile(),
            ]);

        $preview->assertOk()
            ->assertSee('panel-backup.tar.gz')
            ->assertSee('Export in backup:')
            ->assertSee('migration.json')
            ->assertSee('Estimated items to import:')
            ->assertSee('No conflicts found');
        $this->assertDatabaseMissing('sites', ['domain' => 'panel-backup.example.com']);

        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);

        $this->actingAs($user)
            ->post(route('migration.import.store'), ['token' => $matches[1]])
            ->assertRedirect(route('migration.import.show'));

        $this->assertDatabaseHas('sites', ['domain' => 'panel-backup.example.com']);
        $this->assertDatabaseHas('databases', ['database_name' => 'panel_backup_db']);
    }

    public function test_backup_upload_is_blocked_by_domain_conflicts(): void
    {
        Site::factory()->create(['domain' => 'panel-backup.example.com']);

        $this->actingAs($this->admin())
            ->post(route('migration.import.preview'), [
                'source' => 'plesk',
                'file' => $this->backupFile(),
            ])
            ->assertOk()
            ->assertSee('Conflicts found. The import is blocked.')
            ->assertDontSee('Run import');
    }
}
