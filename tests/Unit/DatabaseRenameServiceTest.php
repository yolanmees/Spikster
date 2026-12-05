<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseRenameService;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseRenameServiceTest extends TestCase
{
    private function database(string $name = 'site_db'): Database
    {
        $site = Site::factory()->create();
        $user = User::factory()->create();

        return Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => $name,
        ]);
    }

    private function processes(string $tables = "posts\ncomments\n"): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: "information_schema\nsite_db\n"),
            '*SHOW TABLES*' => Process::result(output: $tables),
            '*' => Process::result(output: ''),
        ]);
    }

    public function test_rename_moves_tables_grants_and_drops_the_old_database(): void
    {
        config()->set('database.connections.mysql.password', 'secret-value');
        $this->processes();
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'site_db_new');

        $this->assertTrue($result['success']);
        $this->assertSame('Database renamed into site_db_new.', $result['message']);
        $this->assertSame('site_db_new', $database->fresh()->database_name);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'RENAME TABLE `site_db`.`posts` TO `site_db_new`.`posts`'));
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'RENAME TABLE `site_db`.`comments` TO `site_db_new`.`comments`'));
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'DROP DATABASE IF EXISTS `site_db`'));
        Process::assertRan(fn ($process): bool => is_array($process->command)
            && $process->environment['MYSQL_PWD'] === 'secret-value'
            && ! in_array('secret-value', $process->command, true));
    }

    public function test_rename_rejects_an_unsafe_name(): void
    {
        Process::fake();
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'new; drop database site_db');

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid database name.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_rename_rejects_the_same_name(): void
    {
        Process::fake();
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'site_db');

        $this->assertFalse($result['success']);
        $this->assertSame('Choose a different database name.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_rename_rejects_a_name_that_exists_on_the_server(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: "information_schema\nsite_db_new\n"),
            '*' => Process::result(output: ''),
        ]);
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'site_db_new');

        $this->assertFalse($result['success']);
        $this->assertSame('That database already exists on the server.', $result['message']);
        Process::assertNotRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), 'RENAME TABLE'));
    }

    public function test_rename_reports_a_failed_server_check(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(output: ''),
        ]);
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'site_db_new');

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot read databases from the server.', $result['message']);
        Process::assertNotRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), 'CREATE DATABASE'));
    }

    public function test_rename_reports_a_failed_table_read(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: "information_schema\nsite_db\n"),
            '*SHOW TABLES*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(output: ''),
        ]);
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'site_db_new');

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot read tables from the database.', $result['message']);
        Process::assertNotRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), 'CREATE DATABASE'));
    }

    public function test_failed_table_move_keeps_the_old_database(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: "information_schema\nsite_db\n"),
            '*SHOW TABLES*' => Process::result(output: "posts\ncomments\n"),
            '*RENAME TABLE `site_db`.`posts`*' => Process::result(output: ''),
            '*RENAME TABLE *' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(output: ''),
        ]);
        $database = $this->database();

        $result = (new DatabaseRenameService)->rename($database, 'site_db_new');

        $this->assertFalse($result['success']);
        $this->assertSame('Unable to move table comments. The old database is still there.', $result['message']);
        $this->assertSame('site_db', $database->database_name);
        Process::assertNotRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), 'DROP DATABASE'));
    }
}
