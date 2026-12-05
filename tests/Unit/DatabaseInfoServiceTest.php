<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Services\DatabaseInfoService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseInfoServiceTest extends TestCase
{
    public function test_details_for_returns_charset_and_size_from_information_schema(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with(
                \Mockery::on(fn ($sql) => str_contains($sql, 'DEFAULT_CHARACTER_SET_NAME')
                    && str_contains($sql, 'SUM(DATA_LENGTH + INDEX_LENGTH)')),
                ['site_db']
            )
            ->andReturn([(object) [
                'db_name' => 'site_db',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'size_bytes' => 2097152,
                'table_count' => 4,
            ]]);

        $result = (new DatabaseInfoService)->detailsFor([new Database(['database_name' => 'site_db'])]);

        $this->assertSame([
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'size_bytes' => 2097152,
            'table_count' => 4,
        ], $result['site_db']);
    }

    public function test_details_for_skips_unsafe_names_and_binds_each_name(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with(\Mockery::any(), ['site_db'])
            ->andReturn([]);

        $result = (new DatabaseInfoService)->detailsFor([
            new Database(['database_name' => 'site_db']),
            new Database(['database_name' => 'db; DROP DATABASE mysql']),
        ]);

        $this->assertSame([], $result);
    }

    public function test_details_for_returns_empty_on_query_failure(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new \RuntimeException('no access'));

        $this->assertSame([], (new DatabaseInfoService)->detailsFor([new Database(['database_name' => 'site_db'])]));
    }

    public function test_format_size(): void
    {
        $service = new DatabaseInfoService;

        $this->assertSame('512 B', $service::formatSize(512));
        $this->assertSame('2.0 KB', $service::formatSize(2048));
        $this->assertSame('2.0 MB', $service::formatSize(2097152));
    }
}
