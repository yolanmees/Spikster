<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Services\DatabaseExportService;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseExportServiceTest extends TestCase
{
    public function test_dump_runs_mysqldump_with_the_validated_name(): void
    {
        config()->set('database.connections.mysql.password', 'secret-value');
        Process::fake(['*' => Process::result(output: '-- SQL dump')]);

        $result = (new DatabaseExportService)->dump(new Database(['database_name' => 'site_db']));

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('-- SQL dump', $result['sql']);
        $this->assertSame('site_db.sql', $result['filename']);
        Process::assertRan(function ($process, $result): bool {
            return str_contains($result->command(), 'mysqldump')
                && str_contains($result->command(), 'site_db')
                && ! str_contains($result->command(), 'secret-value');
        });
    }

    public function test_dump_rejects_an_unsafe_database_name(): void
    {
        Process::fake();

        $result = (new DatabaseExportService)->dump(new Database(['database_name' => 'site_db; id']));

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid database name.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_dump_reports_a_failed_mysqldump(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'access denied', exitCode: 1)]);

        $result = (new DatabaseExportService)->dump(new Database(['database_name' => 'site_db']));

        $this->assertFalse($result['success']);
        $this->assertSame('Database export failed.', $result['message']);
    }
}
