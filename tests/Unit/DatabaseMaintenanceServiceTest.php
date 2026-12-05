<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Services\DatabaseMaintenanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseMaintenanceServiceTest extends TestCase
{
    private function database(string $name = 'site_db'): Database
    {
        return new Database([
            'id' => 7,
            'site_id' => 'site-abc',
            'database_name' => $name,
        ]);
    }

    public function test_tables_are_read_from_information_schema_and_bad_names_are_skipped(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with(
                \Mockery::on(fn ($sql): bool => str_contains((string) $sql, 'information_schema.TABLES')),
                ['site_db']
            )
            ->andReturn([
                (object) ['TABLE_NAME' => 'posts'],
                (object) ['TABLE_NAME' => 'bad; DROP TABLE users'],
            ]);

        $result = (new DatabaseMaintenanceService)->tables('site_db');

        $this->assertSame(['posts'], $result);
    }

    public function test_tables_skip_an_unsafe_database_name(): void
    {
        DB::shouldReceive('select')->never();

        $this->assertSame([], (new DatabaseMaintenanceService)->tables('site_db; DROP DATABASE panel'));
    }

    public function test_slow_queries_are_read_from_performance_schema(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with(
                \Mockery::on(fn ($sql): bool => str_contains((string) $sql, 'events_statements_summary_by_digest')),
                ['site_db', 5]
            )
            ->andReturn([(object) [
                'query_text' => 'SELECT * FROM posts WHERE id = ?',
                'calls' => 12,
                'total_ms' => 34.5,
            ]]);

        $result = (new DatabaseMaintenanceService)->slowQueries('site_db');

        $this->assertTrue($result['available']);
        $this->assertSame([
            'query' => 'SELECT * FROM posts WHERE id = ?',
            'calls' => 12,
            'total_ms' => 34.5,
        ], $result['queries'][0]);
    }

    public function test_slow_queries_report_when_performance_schema_is_missing(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new \RuntimeException('no access'));

        $result = (new DatabaseMaintenanceService)->slowQueries('site_db');

        $this->assertSame(['available' => false, 'queries' => []], $result);
    }

    public function test_check_table_runs_with_the_password_outside_the_command(): void
    {
        config()->set('database.connections.mysql.password', 'secret-value');
        Process::fake(['*CHECK TABLE*' => Process::result(output: 'ok')]);

        $result = (new DatabaseMaintenanceService)->run($this->database(), 'posts', 'check');

        $this->assertTrue($result['success']);
        $this->assertSame('Check finished for posts.', $result['message']);
        Process::assertRan(function ($process): bool {
            return is_array($process->command)
                && in_array('mysql', $process->command, true)
                && in_array('site_db', $process->command, true)
                && in_array('--execute=CHECK TABLE `posts`', $process->command, true)
                && $process->input === null
                && ($process->environment['MYSQL_PWD'] ?? null) === 'secret-value'
                && ! in_array('secret-value', $process->command, true);
        });
    }

    public function test_run_refuses_a_bad_table_or_operation(): void
    {
        Process::fake();
        $service = new DatabaseMaintenanceService;

        $this->assertFalse($service->run($this->database(), 'posts; DROP TABLE users', 'check')['success']);
        $this->assertFalse($service->run($this->database(), 'posts', 'drop')['success']);

        Process::assertNothingRan();
    }
}
