<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Services\DatabaseImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseImportServiceTest extends TestCase
{
    private function upload(string $sql): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('dump.sql', $sql);
    }

    private function database(string $name = 'site_db'): Database
    {
        return new Database([
            'id' => 7,
            'site_id' => 'site-abc',
            'database_name' => $name,
        ]);
    }

    public function test_preview_returns_a_token_and_tables_without_conflicts(): void
    {
        Process::fake(['*SHOW TABLES*' => Process::result(output: "old_table\n")]);

        $result = (new DatabaseImportService)->preview(
            $this->database(),
            $this->upload("CREATE TABLE `posts` (id int);\nINSERT INTO `posts` VALUES (1);")
        );

        $this->assertTrue($result['success']);
        $this->assertSame(['posts'], $result['tables']);
        $this->assertSame([], $result['conflicts']);
        $this->assertSame(2, $result['statement_count']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $result['token']);
    }

    public function test_preview_reports_existing_tables(): void
    {
        Process::fake(['*SHOW TABLES*' => Process::result(output: "users\n")]);

        $result = (new DatabaseImportService)->preview(
            $this->database(),
            $this->upload('CREATE TABLE IF NOT EXISTS `users` (id int);')
        );

        $this->assertTrue($result['success']);
        $this->assertSame(['users'], $result['conflicts']);
    }

    public function test_preview_blocks_dangerous_statements(): void
    {
        Process::fake();

        $result = (new DatabaseImportService)->preview(
            $this->database(),
            $this->upload('DROP DATABASE other_db;')
        );

        $this->assertFalse($result['success']);
        $this->assertSame('This SQL file contains a blocked statement.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_preview_rejects_an_unsafe_database_name(): void
    {
        Process::fake();

        $result = (new DatabaseImportService)->preview(
            $this->database('site_db; drop database panel'),
            $this->upload('CREATE TABLE posts (id int);')
        );

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid database name.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_import_feeds_the_sql_to_mysql_with_the_password_outside_the_command(): void
    {
        config()->set('database.connections.mysql.password', 'secret-value');
        $sql = 'CREATE TABLE `posts` (id int);';
        Process::fake([
            '*SHOW TABLES*' => Process::result(output: ''),
            '*' => Process::result(output: ''),
        ]);
        $service = new DatabaseImportService;
        $preview = $service->preview($this->database(), $this->upload($sql));

        $result = $service->import($this->database(), $preview['token']);

        $this->assertTrue($result['success']);
        Process::assertRan(function ($process) use ($sql): bool {
            return is_array($process->command)
                && in_array('mysql', $process->command, true)
                && in_array('site_db', $process->command, true)
                && $process->input === $sql
                && $process->environment['MYSQL_PWD'] === 'secret-value'
                && ! in_array('secret-value', $process->command, true);
        });
    }

    public function test_import_rejects_a_token_for_another_database(): void
    {
        Process::fake(['*SHOW TABLES*' => Process::result(output: '')]);
        $service = new DatabaseImportService;
        $preview = $service->preview($this->database('site_db'), $this->upload('CREATE TABLE posts (id int);'));

        $result = $service->import($this->database('other_db'), $preview['token']);

        $this->assertFalse($result['success']);
        $this->assertSame('Import preview expired. Start again.', $result['message']);
        Process::assertNotRan(fn ($process): bool => ! str_contains(implode(' ', (array) $process->command), 'SHOW TABLES'));
    }

    public function test_import_rechecks_conflicts_before_running_mysql(): void
    {
        $showCalls = 0;
        Process::fake([
            '*SHOW TABLES*' => function () use (&$showCalls) {
                $showCalls++;

                return Process::result(output: $showCalls > 1 ? "posts\n" : '');
            },
            '*' => Process::result(),
        ]);
        $service = new DatabaseImportService;
        $preview = $service->preview($this->database(), $this->upload('CREATE TABLE posts (id int);'));

        $result = $service->import($this->database(), $preview['token']);

        $this->assertFalse($result['success']);
        $this->assertSame('These tables already exist: posts', $result['message']);
        $this->assertSame(2, $showCalls);
        Process::assertNotRan(fn ($process): bool => $process->input !== null);
    }
}
