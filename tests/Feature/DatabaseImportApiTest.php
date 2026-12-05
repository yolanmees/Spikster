<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseImportApiTest extends TestCase
{
    private function tokenHeaders(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return ['Authorization' => 'Bearer '.$user->createToken('sql-import-api')->plainTextToken];
    }

    private function database(Site $site, string $name = 'site_db'): Database
    {
        return Database::create([
            'site_id' => $site->site_id,
            'user_id' => User::factory()->create()->id,
            'database_name' => $name,
        ]);
    }

    private function sql(): string
    {
        return "CREATE TABLE `posts` (id int);\nINSERT INTO `posts` VALUES (1);";
    }

    public function test_preview_returns_tables_and_a_token_without_importing(): void
    {
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake(['*SHOW TABLES*' => Process::result(output: "old_table\n")]);

        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
                'sql_text' => $this->sql(),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('database', 'site_db')
            ->assertJsonPath('filename', 'import.sql')
            ->assertJsonPath('statement_count', 2)
            ->assertJsonCount(1, 'tables')
            ->assertJsonCount(0, 'conflicts');
        $this->assertSame('posts', $response->json('tables.0'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $response->json('token'));
        Process::assertNotRan(fn ($process): bool => $process->input !== null);
    }

    public function test_preview_reports_existing_tables(): void
    {
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake(['*SHOW TABLES*' => Process::result(output: "posts\n")]);

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
                'sql_text' => $this->sql(),
            ])
            ->assertOk()
            ->assertJsonPath('conflicts.0', 'posts');
    }

    public function test_preview_blocks_a_dangerous_statement(): void
    {
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake();

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
                'sql_text' => 'DROP DATABASE other_db;',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'This SQL file contains a blocked statement.');

        Process::assertNothingRan();
    }

    public function test_import_uses_the_preview_token_once(): void
    {
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake([
            '*SHOW TABLES*' => Process::result(output: ''),
            '*' => Process::result(output: ''),
        ]);
        $headers = $this->tokenHeaders();
        $sql = $this->sql();

        $preview = $this->withHeaders($headers)
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
                'sql_text' => $sql,
            ]);
        $token = (string) $preview->json('token');

        $this->withHeaders($headers)
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import", [
                'token' => $token,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'SQL imported.');

        Process::assertRan(fn ($process): bool => $process->input === $sql);

        $this->withHeaders($headers)
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import", [
                'token' => $token,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Import preview expired. Start again.');
    }

    public function test_import_rechecks_tables_before_running_mysql(): void
    {
        $site = Site::factory()->create();
        $database = $this->database($site);
        $showCalls = 0;
        Process::fake([
            '*SHOW TABLES*' => function () use (&$showCalls) {
                $showCalls++;

                return Process::result(output: $showCalls > 1 ? "posts\n" : '');
            },
            '*' => Process::result(output: ''),
        ]);
        $headers = $this->tokenHeaders();

        $preview = $this->withHeaders($headers)
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
                'sql_text' => $this->sql(),
            ]);

        $this->withHeaders($headers)
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import", [
                'token' => (string) $preview->json('token'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'These tables already exist: posts');

        Process::assertNotRan(fn ($process): bool => $process->input !== null);
    }

    public function test_preview_requires_authentication(): void
    {
        $site = Site::factory()->create();
        $database = $this->database($site);

        $this->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
            'sql_text' => $this->sql(),
        ])->assertUnauthorized();
    }

    public function test_preview_refuses_a_database_from_another_site(): void
    {
        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        $database = $this->database($otherSite, 'other_db');
        Process::fake();

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import/preview", [
                'sql_text' => $this->sql(),
            ])
            ->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_import_requires_database_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake();

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-permission')->plainTextToken])
            ->postJson("/api/sites/{$site->site_id}/databases/{$database->id}/sql/import", [
                'token' => str_repeat('a', 32),
            ])
            ->assertForbidden();

        Process::assertNothingRan();
    }
}
