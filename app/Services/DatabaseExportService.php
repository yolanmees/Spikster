<?php

namespace App\Services;

use App\Models\Database;
use Illuminate\Support\Facades\Process;

/**
 * Creates a SQL dump for one site database.
 *
 * The database name is checked before it reaches mysqldump and credentials
 * are passed through the environment, never through the command line.
 */
class DatabaseExportService
{
    /** @return array<string, mixed> */
    public function dump(Database $database): array
    {
        $name = (string) $database->database_name;

        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/', $name)) {
            return ['success' => false, 'message' => 'Invalid database name.'];
        }

        $host = (string) config('database.connections.mysql.host', '127.0.0.1');
        $port = (string) config('database.connections.mysql.port', '3306');
        $user = (string) config('database.connections.mysql.username', 'root');
        $password = (string) config('database.connections.mysql.password', '');

        $command = [
            'mysqldump',
            '--host='.$host,
            '--port='.$port,
            '--user='.$user,
            '--no-tablespaces',
            '--single-transaction',
            $name,
        ];

        $result = Process::env(['MYSQL_PWD' => $password])
            ->timeout(120)
            ->run($command);

        if (! $result->successful()) {
            return ['success' => false, 'message' => 'Database export failed.'];
        }

        return [
            'success' => true,
            'sql' => $result->output(),
            'filename' => $name.'.sql',
        ];
    }
}
