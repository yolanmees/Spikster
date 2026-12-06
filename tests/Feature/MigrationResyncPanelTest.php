<?php

namespace Tests\Feature;

use App\Models\EmailAccount;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationResyncPanelTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function exportData(): array
    {
        return [
            'databases' => [
                ['name' => 'panel_resync_db', 'site_domain' => 'panel-resync.example.com'],
            ],
            'mailboxes' => [
                ['email' => 'user@panel-resync.example.com', 'domain' => 'panel-resync.example.com', 'quota_mb' => 4096],
            ],
        ];
    }

    private function exportFile(array $data): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('panel-resync.json', json_encode($data));
    }

    private function backupFile(): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-resync-panel-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/export/migration.json', json_encode($this->exportData()));
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        return new UploadedFile($archive, 'panel-resync.tar.gz', 'application/gzip', null, true);
    }

    private function tokenFromDryRun(User $user, UploadedFile $file): string
    {
        $preview = $this->actingAs($user)
            ->post(route('migration.resync.preview'), ['source' => 'plesk', 'file' => $file]);

        $preview->assertOk();
        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);

        return $matches[1];
    }

    public function test_sites_page_and_import_page_link_to_the_resync_flow(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('site.list'))
            ->assertOk()
            ->assertSee(route('migration.resync.show'))
            ->assertSee('Resync migration data');

        $this->actingAs($admin)
            ->get(route('migration.import.show'))
            ->assertOk()
            ->assertSee(route('migration.resync.show'));
    }

    public function test_upload_page_is_shown_and_blocked_for_users_without_site_create(): void
    {
        $this->actingAs($this->admin())
            ->get(route('migration.resync.show'))
            ->assertOk()
            ->assertSee('Upload and dry run')
            ->assertSee('Run dry run')
            ->assertSee('JSON up to 2 MB. Backup archives up to 20 MB.');

        $this->actingAs(User::factory()->create())
            ->get(route('migration.resync.show'))
            ->assertForbidden();
    }

    public function test_dry_run_shows_counts_and_does_not_write(): void
    {
        Site::factory()->create(['domain' => 'panel-resync.example.com']);

        $this->actingAs($this->admin())
            ->post(route('migration.resync.preview'), [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
            ])
            ->assertOk()
            ->assertSee('panel-resync.json')
            ->assertSee('Databases created')
            ->assertSee('Estimated changes:')
            ->assertSee('Nothing has been changed yet')
            ->assertSee('Run resync');

        $this->assertDatabaseCount('databases', 0);
        $this->assertDatabaseCount('email_accounts', 0);
    }

    public function test_dry_run_reports_updates_and_skips_without_a_site(): void
    {
        $site = Site::factory()->create(['domain' => 'panel-resync.example.com']);
        $account = EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'user@panel-resync.example.com',
            'password' => 'old-secret',
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $data = $this->exportData();
        $data['mailboxes'][0]['domain'] = 'missing.example.com';

        $this->actingAs($this->admin())
            ->post(route('migration.resync.preview'), [
                'source' => 'cpanel',
                'file' => $this->exportFile($data),
            ])
            ->assertOk()
            ->assertSee('Databases created')
            ->assertSee('Some items will be skipped.')
            ->assertSee('No site for mailbox user@panel-resync.example.com');

        $account->refresh();
        $this->assertSame(1024, $account->quota_mb);
        $this->assertDatabaseCount('databases', 0);
    }

    public function test_confirmed_resync_creates_and_updates_records_and_token_is_one_use(): void
    {
        $user = $this->admin();
        Site::factory()->create(['domain' => 'panel-resync.example.com']);

        $token = $this->tokenFromDryRun($user, $this->exportFile($this->exportData()));

        $this->actingAs($user)
            ->post(route('migration.resync.store'), ['token' => $token])
            ->assertRedirect(route('migration.resync.show'))
            ->assertSessionHas('success', 'Resync done. Created 2 and updated 0 records from panel-resync.json. Failed: 0.');

        $this->assertDatabaseHas('databases', ['database_name' => 'panel_resync_db']);
        $this->assertDatabaseHas('email_accounts', [
            'email' => 'user@panel-resync.example.com',
            'quota_mb' => 4096,
        ]);

        $this->actingAs($user)
            ->post(route('migration.resync.store'), ['token' => $token])
            ->assertRedirect(route('migration.resync.show'))
            ->assertSessionHas('error', 'Resync preview expired. Start the preview again.');
    }

    public function test_resync_updates_an_existing_mailbox_and_skips_items_without_a_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create(['domain' => 'panel-resync.example.com']);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'user@panel-resync.example.com',
            'password' => 'old-secret',
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $data = $this->exportData();
        $data['databases'][0]['site_domain'] = 'other.example.com';

        $token = $this->tokenFromDryRun($user, $this->exportFile($data));

        $this->actingAs($user)
            ->post(route('migration.resync.store'), ['token' => $token])
            ->assertRedirect(route('migration.resync.show'));

        $this->assertDatabaseHas('email_accounts', [
            'email' => 'user@panel-resync.example.com',
            'quota_mb' => 4096,
        ]);
        $this->assertDatabaseCount('databases', 0);
    }

    public function test_backup_archive_dry_run_works_in_the_panel(): void
    {
        Site::factory()->create(['domain' => 'panel-resync.example.com']);

        $this->actingAs($this->admin())
            ->post(route('migration.resync.preview'), [
                'source' => 'plesk',
                'file' => $this->backupFile(),
            ])
            ->assertOk()
            ->assertSee('panel-resync.tar.gz')
            ->assertSee('Export in backup:')
            ->assertSee('migration.json')
            ->assertSee('Estimated changes:');

        $this->assertDatabaseCount('databases', 0);
    }

    public function test_resync_checks_permissions_again_and_rejects_a_bad_token(): void
    {
        $admin = $this->admin();

        $this->actingAs(User::factory()->create())
            ->post(route('migration.resync.store'), ['token' => str_repeat('a', 32)])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('migration.resync.store'), ['token' => 'bad'])
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('databases', 0);
    }

    public function test_invalid_json_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('migration.resync.preview'), [
                'source' => 'plesk',
                'file' => UploadedFile::fake()->createWithContent('broken.json', '{not json'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('databases', 0);
    }
}
