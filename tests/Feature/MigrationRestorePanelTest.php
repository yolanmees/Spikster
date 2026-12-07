<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\BackupTransferService;
use App\Services\DaemonService;
use App\Services\RemoteDaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationRestorePanelTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, mixed>> */
    private array $restoreParams = [];

    /** @var array<int, array<string, mixed>> */
    private array $remoteParams = [];

    private string $uploadedPath = '';

    /** @var list<string> */
    private array $tempPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Server::factory()->default()->create(['name' => 'Default Server', 'ip' => '10.0.0.1']);
        $this->captureRestoreParams();
        $this->captureRemoteRestore();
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

    private function target(): Site
    {
        $server = Server::where('default', true)->firstOrFail();

        return Site::factory()->forServer($server)->create(['domain' => 'restore-panel.example.com']);
    }

    /**
     * @param  list<string>  $parts
     */
    private function backupFile(array $parts = ['files.tar.gz', 'database.sql.gz']): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-restore-panel-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/export/migration.json', json_encode(['databases' => []]));
        foreach ($parts as $part) {
            file_put_contents($dir.'/'.$part, $part);
        }
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        return new UploadedFile($archive, 'restore-panel.tar.gz', 'application/gzip', null, true);
    }

    private function captureRestoreParams(): void
    {
        $this->restoreParams = [];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(
            function (string $action, array $sent): array {
                if ($action === 'backup.restore') {
                    $this->restoreParams[] = $sent;
                }

                return ['success' => true, 'output' => 'restored'];
            }
        );
        $this->app->instance(DaemonService::class, $daemon);
    }

    private function captureRemoteRestore(): void
    {
        $this->remoteParams = [];
        $this->uploadedPath = '';

        $transfer = $this->createMock(BackupTransferService::class);
        $transfer->method('upload')->willReturnCallback(
            function (Server $server, string $local, string $remote): bool {
                $this->uploadedPath = $local;

                return true;
            }
        );
        $this->app->instance(BackupTransferService::class, $transfer);

        $remote = $this->createMock(RemoteDaemonService::class);
        $remote->method('send')->willReturnCallback(
            function (Server $server, string $action, array $sent = []): array {
                if ($action === 'backup.restore') {
                    $this->remoteParams[] = $sent;
                }

                return [
                    'success' => true,
                    'output' => $action === 'backup.checksum' ? (string) hash_file('sha256', $this->uploadedPath) : '',
                ];
            }
        );
        $this->app->instance(RemoteDaemonService::class, $remote);
    }

    private function tokenFromPreview(User $user): string
    {
        $preview = $this->actingAs($user)
            ->post(route('migration.restore.preview'), ['file' => $this->backupFile()]);

        $preview->assertOk();
        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);

        return $matches[1];
    }

    public function test_sites_and_import_pages_link_to_the_restore_flow(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('site.list'))
            ->assertOk()
            ->assertSee(route('migration.restore.show'))
            ->assertSee('Restore migration backup');

        $this->actingAs($admin)
            ->get(route('migration.import.show'))
            ->assertOk()
            ->assertSee(route('migration.restore.show'));
    }

    public function test_upload_page_is_shown_and_blocked_for_users_without_site_create(): void
    {
        $this->actingAs($this->admin())
            ->get(route('migration.restore.show'))
            ->assertOk()
            ->assertSee('Upload a migration backup')
            ->assertSee('Check backup');

        $this->actingAs(User::factory()->create())
            ->get(route('migration.restore.show'))
            ->assertForbidden();
    }

    public function test_preview_shows_parts_and_targets_without_restoring(): void
    {
        $target = $this->target();

        $this->actingAs($this->admin())
            ->post(route('migration.restore.preview'), ['file' => $this->backupFile()])
            ->assertOk()
            ->assertSee('restore-panel.tar.gz')
            ->assertSee('migration.json')
            ->assertSee('Site files (files.tar.gz)')
            ->assertSee('Database (database.sql.gz)')
            ->assertSee($target->domain)
            ->assertSee('Run restore');

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_preview_marks_missing_parts(): void
    {
        $this->target();

        $this->actingAs($this->admin())
            ->post(route('migration.restore.preview'), ['file' => $this->backupFile(['files.tar.gz'])])
            ->assertOk()
            ->assertSee('Site files (files.tar.gz)')
            ->assertSee('not in this backup');

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_confirm_queues_the_chosen_parts_and_the_token_is_one_use(): void
    {
        $user = $this->admin();
        $target = $this->target();
        $token = $this->tokenFromPreview($user);

        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $token,
                'target_site_id' => $target->site_id,
                'confirm' => 1,
                'restore_files' => 1,
            ])
            ->assertRedirect(route('migration.restore.show'))
            ->assertSessionHas('success', 'Restore queued for restore-panel.example.com from restore-panel.tar.gz (files).');

        $this->assertCount(1, $this->restoreParams);
        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('false', $this->restoreParams[0]['restore_database']);

        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $token,
                'target_site_id' => $target->site_id,
                'confirm' => 1,
                'restore_files' => 1,
            ])
            ->assertRedirect(route('migration.restore.show'))
            ->assertSessionHas('error', 'Restore preview expired. Start the preview again.');

        $this->assertCount(1, $this->restoreParams);
    }

    public function test_confirm_queues_both_parts(): void
    {
        $user = $this->admin();
        $target = $this->target();
        $token = $this->tokenFromPreview($user);

        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $token,
                'target_site_id' => $target->site_id,
                'confirm' => 1,
                'restore_files' => 1,
                'restore_database' => 1,
            ])
            ->assertRedirect(route('migration.restore.show'))
            ->assertSessionHas('success', 'Restore queued for restore-panel.example.com from restore-panel.tar.gz (files, database).');

        $this->assertSame('true', $this->restoreParams[0]['restore_files']);
        $this->assertSame('true', $this->restoreParams[0]['restore_database']);
    }

    public function test_selection_needs_a_part_and_must_exist_in_the_backup(): void
    {
        $user = $this->admin();
        $target = $this->target();

        $token = $this->tokenFromPreview($user);
        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $token,
                'target_site_id' => $target->site_id,
                'confirm' => 1,
            ])
            ->assertSessionHas('error', 'Pick files or the database to restore.');

        $preview = $this->actingAs($user)
            ->post(route('migration.restore.preview'), ['file' => $this->backupFile(['files.tar.gz'])]);
        $preview->assertOk();
        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);

        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $matches[1],
                'target_site_id' => $target->site_id,
                'confirm' => 1,
                'restore_database' => 1,
            ])
            ->assertSessionHas('error', 'The backup does not have that part. Start a new preview.');

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_remote_target_is_listed_and_restore_uses_the_cross_server_service(): void
    {
        $user = $this->admin();
        $this->target();
        $otherServer = Server::factory()->create(['name' => 'Other Server', 'ip' => '10.0.0.2']);
        $remote = Site::factory()->forServer($otherServer)->create(['domain' => 'remote.example.com']);

        $preview = $this->actingAs($user)
            ->post(route('migration.restore.preview'), ['file' => $this->backupFile()]);
        $preview->assertOk()
            ->assertSee('remote.example.com')
            ->assertSee('Other Server');
        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);

        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $matches[1],
                'target_site_id' => $remote->site_id,
                'confirm' => 1,
                'restore_files' => 1,
            ])
            ->assertSessionHas('success', 'Restore queued for remote.example.com from restore-panel.tar.gz (files).');

        $this->assertCount(1, $this->remoteParams);
        $this->assertSame($remote->username, $this->remoteParams[0]['username']);
        $this->assertSame('/home/'.$remote->username.'/web', $this->remoteParams[0]['site_root']);
        $this->assertSame('true', $this->remoteParams[0]['restore_files']);
        $this->assertSame('false', $this->remoteParams[0]['restore_database']);
        $this->assertCount(0, $this->restoreParams);
    }

    public function test_user_without_backup_rights_is_refused(): void
    {
        $limited = User::factory()->create();
        $limited->givePermissionTo('site.create');
        $token = $this->tokenFromPreview($this->admin());

        $this->actingAs($limited)
            ->post(route('migration.restore.store'), [
                'token' => $token,
                'target_site_id' => $this->target()->site_id,
                'confirm' => 1,
                'restore_files' => 1,
            ])
            ->assertForbidden();

        $this->assertCount(0, $this->restoreParams);
    }

    public function test_confirmation_and_valid_backup_are_required(): void
    {
        $user = $this->admin();
        $target = $this->target();
        $token = $this->tokenFromPreview($user);

        $this->actingAs($user)
            ->post(route('migration.restore.store'), [
                'token' => $token,
                'target_site_id' => $target->site_id,
                'restore_files' => 1,
            ])
            ->assertSessionHasErrors('confirm');

        $this->actingAs($user)
            ->post(route('migration.restore.preview'), [
                'file' => UploadedFile::fake()->createWithContent('plain.json', '{}'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($user)
            ->post(route('migration.restore.preview'), [
                'file' => $this->backupFile([]),
            ])
            ->assertSessionHasErrors('file');

        $this->assertCount(0, $this->restoreParams);
    }
}
