<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\EmailAccount;
use App\Models\EmailForwarder;
use App\Models\Site;
use App\Services\MigrationResyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MigrationResyncServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function exportData(): array
    {
        return [
            'databases' => [
                [
                    'name' => 'existing_db',
                    'site_domain' => 'resync.example.com',
                    'users' => [
                        ['username' => 'existing_user', 'password' => 'new-secret'],
                    ],
                ],
                [
                    'name' => 'new_db',
                    'site_domain' => 'resync.example.com',
                    'users' => [['username' => 'new_user']],
                ],
                ['name' => 'orphan_db', 'site_domain' => 'missing.example.com'],
            ],
            'mailboxes' => [
                [
                    'email' => 'old@resync.example.com',
                    'domain' => 'resync.example.com',
                    'password' => 'mail-secret',
                    'quota_mb' => 2048,
                    'active' => true,
                    'forwarders' => [
                        ['source' => 'old@resync.example.com', 'destination' => 'copy@example.org'],
                    ],
                ],
                ['email' => 'new@resync.example.com', 'domain' => 'resync.example.com'],
                ['email' => 'orphan@missing.example.com', 'domain' => 'missing.example.com'],
            ],
        ];
    }

    public function test_preview_reports_planned_changes_without_writing(): void
    {
        $site = Site::factory()->create(['domain' => 'resync.example.com']);
        Database::create(['database_name' => 'existing_db', 'site_id' => $site->site_id, 'user_id' => 1]);
        EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'old@resync.example.com',
            'password' => 'old-secret',
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $result = (new MigrationResyncService)->preview($this->exportData());

        $this->assertSame(4, $result['estimated_changes']);
        $this->assertSame(1, $result['breakdown']['databases_created']);
        $this->assertSame(1, $result['breakdown']['databases_updated']);
        $this->assertSame(1, $result['breakdown']['mailboxes_created']);
        $this->assertSame(1, $result['breakdown']['mailboxes_updated']);
        $this->assertCount(2, $result['skipped']);
        $this->assertDatabaseCount('databases', 1);
        $this->assertDatabaseCount('email_accounts', 1);
    }

    public function test_resync_updates_existing_records_and_creates_missing_ones(): void
    {
        $site = Site::factory()->create(['domain' => 'resync.example.com']);
        $database = Database::create(['database_name' => 'existing_db', 'site_id' => $site->site_id, 'user_id' => 1]);
        $account = EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'old@resync.example.com',
            'password' => 'old-secret',
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $result = (new MigrationResyncService)->resync($this->exportData());

        $this->assertTrue($result['completed']);
        $this->assertSame(2, $result['created']);
        $this->assertSame(2, $result['updated']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame(0, $result['failed']);
        $this->assertDatabaseCount('databases', 2);
        $this->assertDatabaseCount('email_accounts', 2);
        $this->assertDatabaseHas('databases', ['database_name' => 'new_db', 'site_id' => $site->site_id]);
        $this->assertDatabaseHas('email_accounts', ['email' => 'new@resync.example.com', 'site_id' => $site->id]);

        $this->assertSame('new-secret', $database->users()->first()->password);
        $this->assertSame(2048, $account->fresh()->quota_mb);
        $this->assertDatabaseHas('email_forwarders', [
            'site_id' => $site->id,
            'source' => 'old@resync.example.com',
            'destination' => 'copy@example.org',
        ]);
    }

    public function test_resync_is_idempotent_for_users_and_forwarders(): void
    {
        $site = Site::factory()->create(['domain' => 'resync.example.com']);

        (new MigrationResyncService)->resync($this->exportData());
        (new MigrationResyncService)->resync($this->exportData());

        $this->assertDatabaseCount('database_users', 2);
        $this->assertSame(1, DatabaseUser::where('username', 'existing_user')->count());
        $this->assertSame(1, EmailForwarder::where('destination', 'copy@example.org')->count());
        $this->assertSame(1, Database::where('database_name', 'new_db')->count());
    }
}
