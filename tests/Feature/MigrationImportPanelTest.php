<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MigrationImportPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Server::factory()->create(['default' => true, 'name' => 'Default Server', 'ip' => '10.0.0.1']);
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
            'sites' => [
                ['domain' => 'panel.example.com', 'username' => 'panel'],
            ],
            'databases' => [
                ['name' => 'panel_db', 'site_domain' => 'panel.example.com'],
            ],
            'dns' => [
                ['domain' => 'panel.example.com', 'type' => 'A', 'zone' => 'panel.example.com', 'value' => '192.0.2.20'],
            ],
            'mailboxes' => [
                ['email' => 'admin@panel.example.com', 'domain' => 'panel.example.com'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportFile(array $data): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('panel-export.json', json_encode($data));
    }

    public function test_sites_page_links_to_the_migration_import_flow(): void
    {
        $this->actingAs($this->admin())
            ->get(route('site.list'))
            ->assertOk()
            ->assertSee(route('migration.import.show'))
            ->assertSee('Import migration');
    }

    public function test_upload_page_is_shown_and_blocked_for_users_without_site_create(): void
    {
        $this->actingAs($this->admin())
            ->get(route('migration.import.show'))
            ->assertOk()
            ->assertSee('Upload and dry run')
            ->assertSee('Run dry run');

        $this->actingAs(User::factory()->create())
            ->get(route('migration.import.show'))
            ->assertForbidden();
    }

    public function test_dry_run_shows_counts_and_does_not_write(): void
    {
        $response = $this->actingAs($this->admin())
            ->post(route('migration.import.preview'), [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
            ]);

        $response->assertOk()
            ->assertSee('panel-export.json')
            ->assertSee('Estimated items to import:')
            ->assertSee('4')
            ->assertSee('No conflicts found')
            ->assertSee('Run import');

        $this->assertDatabaseMissing('sites', ['domain' => 'panel.example.com']);
        $this->assertDatabaseMissing('email_accounts', ['email' => 'admin@panel.example.com']);
    }

    public function test_dry_run_shows_conflicts_and_blocks_the_import(): void
    {
        Site::factory()->create(['domain' => 'panel.example.com']);

        $this->actingAs($this->admin())
            ->post(route('migration.import.preview'), [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
            ])
            ->assertOk()
            ->assertSee('Conflicts found. The import is blocked.')
            ->assertSee('Domain already exists: panel.example.com')
            ->assertDontSee('Run import');
    }

    public function test_invalid_json_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('migration.import.preview'), [
                'source' => 'plesk',
                'file' => UploadedFile::fake()->createWithContent('broken.json', '{not json'),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_confirmed_import_creates_records_and_cannot_be_reused(): void
    {
        $user = $this->admin();
        $preview = $this->actingAs($user)
            ->post(route('migration.import.preview'), [
                'source' => 'plesk',
                'file' => $this->exportFile($this->exportData()),
            ]);

        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);

        $this->actingAs($user)
            ->post(route('migration.import.store'), ['token' => $matches[1]])
            ->assertRedirect(route('migration.import.show'))
            ->assertSessionHas('success', 'Migration done. Imported 4 items from panel-export.json. Failed: 0.');

        $this->assertDatabaseHas('sites', ['domain' => 'panel.example.com']);
        $this->assertDatabaseHas('databases', ['database_name' => 'panel_db']);
        $this->assertDatabaseHas('email_accounts', ['email' => 'admin@panel.example.com']);

        $this->actingAs($user)
            ->post(route('migration.import.store'), ['token' => $matches[1]])
            ->assertRedirect(route('migration.import.show'))
            ->assertSessionHas('error', 'Import preview expired. Start the preview again.');
    }

    public function test_import_checks_permissions_again_and_rejects_a_bad_token(): void
    {
        $user = $this->admin();

        $this->actingAs(User::factory()->create())
            ->post(route('migration.import.store'), ['token' => str_repeat('a', 32)])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('migration.import.store'), ['token' => 'bad'])
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('sites', 0);
    }
}
