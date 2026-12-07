<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Services\DatabaseCloneService;
use App\Services\DatabaseExportService;
use App\Services\DatabaseImportService;
use App\Services\DatabaseService;
use Illuminate\Support\Facades\Process;
use Mockery;
use Tests\TestCase;

class DatabaseCloneServiceTest extends TestCase
{
    private const SQL = 'CREATE TABLE `posts` (id int);';

    private function source(string $name = 'site_db'): Database
    {
        return new Database(['id' => 1, 'site_id' => 'site-abc', 'database_name' => $name]);
    }

    private function target(string $name = 'site_db_copy'): Database
    {
        return new Database(['id' => 9, 'site_id' => 'site-abc', 'database_name' => $name]);
    }

    private function fakeProcesses(string $dump = self::SQL, string $tables = '', string $databases = "information_schema\nsite_db\n"): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: $databases),
            '*mysqldump*' => Process::result(output: $dump),
            '*SHOW TABLES*' => Process::result(output: $tables),
            '*' => Process::result(output: ''),
        ]);
    }

    private function service(DatabaseService $databases): DatabaseCloneService
    {
        return new DatabaseCloneService(new DatabaseExportService, $databases, new DatabaseImportService);
    }

    private function createOk(DatabaseService $databases, string $name = 'site_db_copy'): void
    {
        $databases->shouldReceive('createDatabase')->once()->with($name, 'site-abc')
            ->andReturn(['success' => true, 'message' => 'Database created.', 'database' => $this->target($name)]);
    }

    public function test_clone_dumps_the_source_and_imports_into_the_new_database(): void
    {
        config()->set('database.connections.mysql.password', 'secret-value');
        $this->fakeProcesses();
        $databases = Mockery::mock(DatabaseService::class);
        $this->createOk($databases);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertTrue($result['success']);
        $this->assertSame('Database cloned into site_db_copy.', $result['message']);
        Process::assertRan(fn ($process): bool => is_array($process->command)
            && in_array('mysqldump', $process->command, true)
            && in_array('site_db', $process->command, true));
        Process::assertRan(fn ($process): bool => is_array($process->command)
            && in_array('mysql', $process->command, true)
            && in_array('site_db_copy', $process->command, true)
            && trim((string) $process->input) === self::SQL
            && $process->environment['MYSQL_PWD'] === 'secret-value'
            && ! in_array('secret-value', $process->command, true));
    }

    public function test_clone_rejects_an_unsafe_target_name(): void
    {
        Process::fake();
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'copy; drop database site_db');

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid database name.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_clone_rejects_the_source_name(): void
    {
        Process::fake();
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db');

        $this->assertFalse($result['success']);
        $this->assertSame('Choose a different database name.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_clone_rejects_a_name_that_exists_on_the_server(): void
    {
        $this->fakeProcesses(databases: "information_schema\nsite_db_copy\n");
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('That database already exists on the server.', $result['message']);
        Process::assertNotRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), 'mysqldump'));
    }

    public function test_clone_reports_a_failed_server_check(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(),
        ]);
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('Cannot read databases from the server.', $result['message']);
        Process::assertNotRan(fn ($process): bool => str_contains(implode(' ', (array) $process->command), 'mysqldump'));
    }

    public function test_clone_reports_a_failed_dump(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: ''),
            '*' => Process::result(errorOutput: 'access denied', exitCode: 1),
        ]);
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('Database export failed.', $result['message']);
    }

    public function test_clone_blocks_a_dump_with_unsafe_sql(): void
    {
        $this->fakeProcesses(dump: 'DROP DATABASE other_db;');
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('This SQL dump contains a blocked statement.', $result['message']);
        Process::assertNotRan(fn ($process): bool => $process->input !== null);
    }

    public function test_clone_blocks_an_empty_dump(): void
    {
        $this->fakeProcesses(dump: '  ');
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('The dump is empty.', $result['message']);
    }

    public function test_clone_blocks_a_dump_over_two_megabytes(): void
    {
        $this->fakeProcesses(dump: str_repeat('a', DatabaseImportService::MAX_FILE_BYTES + 1));
        $databases = Mockery::mock(DatabaseService::class);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('SQL dump is too large. The limit is 2 MB.', $result['message']);
    }

    public function test_clone_reports_a_failed_target_creation(): void
    {
        $this->fakeProcesses();
        $databases = Mockery::mock(DatabaseService::class);
        $databases->shouldReceive('createDatabase')->once()->with('site_db_copy', 'site-abc')
            ->andReturn(['success' => false, 'message' => 'Unable to create database.']);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('Unable to create the target database.', $result['message']);
        Process::assertNotRan(fn ($process): bool => $process->input !== null);
    }

    public function test_clone_does_not_import_into_a_target_with_existing_tables(): void
    {
        $this->fakeProcesses(tables: "posts\n");
        $databases = Mockery::mock(DatabaseService::class);
        $this->createOk($databases);

        $result = $this->service($databases)->clone($this->source(), 'site_db_copy');

        $this->assertFalse($result['success']);
        $this->assertSame('Database import failed. The empty target database is still there.', $result['message']);
        Process::assertNotRan(fn ($process): bool => $process->input !== null);
    }
}
