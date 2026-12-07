<?php

namespace App\Services;

use App\Models\Database;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Reads table health and slow query data for site databases.
 *
 * Names are checked before they are used. Maintenance statements use an
 * allowlist and the password is passed to mysql in the environment.
 */
class DatabaseMaintenanceService
{
    private const TABLE_PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/';

    /** @var array<string, string> */
    private const OPERATIONS = [
        'check' => 'CHECK TABLE',
        'optimize' => 'OPTIMIZE TABLE',
        'repair' => 'REPAIR TABLE',
    ];

    public static function isValidTableName(string $name): bool
    {
        return (bool) preg_match(self::TABLE_PATTERN, $name);
    }

    /**
     * @return list<string>
     */
    public function tables(string $databaseName): array
    {
        if (! DatabaseImportService::isValidName($databaseName)) {
            return [];
        }

        try {
            $rows = DB::select(
                'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',
                [$databaseName]
            );
        } catch (\Throwable) {
            return [];
        }

        $tables = [];

        foreach ($rows as $row) {
            $name = (string) ($row->TABLE_NAME ?? '');

            if (self::isValidTableName($name)) {
                $tables[] = $name;
            }
        }

        return $tables;
    }

    /**
     * @return array{available: bool, queries: list<array{query: string, calls: int, total_ms: float}>}
     */
    public function slowQueries(string $databaseName, int $limit = 5): array
    {
        if (! DatabaseImportService::isValidName($databaseName)) {
            return ['available' => false, 'queries' => []];
        }

        try {
            $rows = DB::select(
                'SELECT LEFT(DIGEST_TEXT, 300) AS query_text,
                        COUNT_STAR AS calls,
                        ROUND(SUM_TIMER_WAIT / 1000000000000, 1) AS total_ms
                 FROM performance_schema.events_statements_summary_by_digest
                 WHERE SCHEMA_NAME = ? AND DIGEST_TEXT IS NOT NULL
                 ORDER BY SUM_TIMER_WAIT DESC
                 LIMIT ?',
                [$databaseName, max(1, min(10, $limit))]
            );
        } catch (\Throwable) {
            return ['available' => false, 'queries' => []];
        }

        $queries = [];

        foreach ($rows as $row) {
            $queries[] = [
                'query' => (string) ($row->query_text ?? ''),
                'calls' => (int) ($row->calls ?? 0),
                'total_ms' => (float) ($row->total_ms ?? 0),
            ];
        }

        return ['available' => true, 'queries' => $queries];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function run(Database $database, string $table, string $operation): array
    {
        $name = (string) $database->database_name;

        if (! DatabaseImportService::isValidName($name)) {
            return $this->error('Invalid database name.');
        }

        if (! self::isValidTableName($table)) {
            return $this->error('Invalid table name.');
        }

        if (! isset(self::OPERATIONS[$operation])) {
            return $this->error('Invalid maintenance action.');
        }

        $command = [
            'mysql',
            '--host='.(string) config('database.connections.mysql.host', '127.0.0.1'),
            '--port='.(string) config('database.connections.mysql.port', '3306'),
            '--user='.(string) config('database.connections.mysql.username', 'root'),
            '--execute='.self::OPERATIONS[$operation].' `'.$table.'`',
            $name,
        ];

        $result = Process::env(['MYSQL_PWD' => (string) config('database.connections.mysql.password', '')])
            ->timeout(120)
            ->run($command);

        if (! $result->successful()) {
            return $this->error(ucfirst($operation).' failed for '.$table.'.');
        }

        AuditService::log('update', $database, ucfirst($operation).' table '.$table.' in '.$name);

        return [
            'success' => true,
            'message' => ucfirst($operation).' finished for '.$table.'.',
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
