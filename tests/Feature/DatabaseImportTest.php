<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseImportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function database(Site $site, User $user, string $name = 'site_db'): Database
    {
        return Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => $name,
        ]);
    }

    private function sqlFile(string $sql = 'CREATE TABLE `posts` (id int);'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('dump.sql', $sql);
    }

    public function test_database_page_offers_the_import_button(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $this->database($site, $user);

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee(route('site.database.import.preview', $site->site_id))
            ->assertSee('Import SQL');
    }

    public function test_preview_shows_the_file_and_its_tables(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake(['*SHOW TABLES*' => Process::result(output: '')]);

        $response = $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => $this->sqlFile(),
            ]);

        $response->assertOk()
            ->assertSee('dump.sql')
            ->assertSee('posts')
            ->assertSee('No table conflicts found.')
            ->assertSee('Run import');
    }

    public function test_preview_shows_conflicts_and_blocks_the_import(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake(['*SHOW TABLES*' => Process::result(output: "posts\n")]);

        $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => $this->sqlFile(),
            ])
            ->assertOk()
            ->assertSee('These tables already exist.')
            ->assertDontSee('Run import');
    }

    public function test_confirmed_import_runs_and_redirects_with_success(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake([
            '*SHOW TABLES*' => Process::result(output: ''),
            '*' => Process::result(output: ''),
        ]);

        $preview = $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => $this->sqlFile(),
            ]);

        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);

        $this->actingAs($user)
            ->post(route('site.database.import', $site->site_id), [
                'database_id' => $database->id,
                'token' => $matches[1],
            ])
            ->assertRedirect(route('site.database', $site->site_id))
            ->assertSessionHas('success', 'SQL imported.');

        Process::assertRan(fn ($process): bool => $process->input !== null);
    }

    public function test_import_rejects_a_database_from_another_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        $database = $this->database($otherSite, $user, 'other_db');
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => $this->sqlFile(),
            ])
            ->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_import_requires_database_permission(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => $this->sqlFile(),
            ])
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_preview_rejects_a_file_over_two_megabytes(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => UploadedFile::fake()->create('huge.sql', 2100),
            ])
            ->assertSessionHasErrors('sql_file');

        Process::assertNothingRan();
    }

    public function test_import_cannot_reuse_a_preview_token(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake([
            '*SHOW TABLES*' => Process::result(output: ''),
            '*' => Process::result(),
        ]);

        $preview = $this->actingAs($user)
            ->post(route('site.database.import.preview', $site->site_id), [
                'database_id' => $database->id,
                'sql_file' => $this->sqlFile(),
            ]);
        preg_match('/name="token" value="([a-f0-9]{32})"/', $preview->getContent(), $matches);
        $this->assertNotEmpty($matches[1]);

        $payload = ['database_id' => $database->id, 'token' => $matches[1]];

        $this->actingAs($user)
            ->post(route('site.database.import', $site->site_id), $payload)
            ->assertSessionHas('success', 'SQL imported.');

        $this->actingAs($user)
            ->post(route('site.database.import', $site->site_id), $payload)
            ->assertSessionHas('failed', 'Import preview expired. Start again.');
    }
}
