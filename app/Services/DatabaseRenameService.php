<?php

namespace App\Services;

use App\Models\Database;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * Renames a site database by moving its tables to a new empty database.
 *
 * MySQL has no RENAME DATABASE. Tables are moved with RENAME TABLE, the
 * grants are moved to the new name and the old database is dropped last.
 * The password is passed to mysql through the environment, never in the
 * command line. Views and stored routines are not moved.
 */
class DatabaseRenameService
{
    /** @return array{success: bool, message: string} */
    public function rename(Database $database, string $newName): array
    {
        $oldName = (string) $database->database_name;
        $siteId = (string) $database->site_id;

        if (! DatabaseImportService::isValidName($newName)) {
            return $this->error('Invalid database name.');
        }

        if ($newName === $oldName) {
            return $this->error('Choose a different database name.');
        }

        if (Database::where('site_id', $siteId)->where('database_name', $newName)->exists()) {
            return $this->error('That database already exists.');
        }

        $exists = $this->serverHasDatabase($newName);
        if ($exists === null) {
            return $this->error('Cannot read databases from the server.');
        }

        if ($exists) {
            return $this->error('That database already exists on the server.');
        }

        $tables = $this->tables($oldName);
        if ($tables === null) {
            return $this->error('Cannot read tables from the database.');
        }

        if (! $this->run(array_merge($this->mysqlCommand(), [
            '--execute=CREATE DATABASE IF NOT EXISTS `'.$newName.'`',
        ]))) {
            return $this->error('Unable to create the new database.');
        }

        foreach ($tables as $table) {
            $sql = 'RENAME TABLE `'.$oldName.'`.`'.$table.'` TO `'.$newName.'`.`'.$table.'`';

            if (! $this->run(array_merge($this->mysqlCommand(), ['--execute='.$sql]))) {
                return $this->error('Unable to move table '.$table.'. The old database is still there.');
            }
        }

        foreach ($database->users as $user) {
            $username = (string) $user->username;
            if (! DatabaseImportService::isValidName($username)) {
                return $this->error('Unable to move grants. The old database is still there.');
            }

            $grant = 'GRANT ALL PRIVILEGES ON `'.$newName.'`.* TO \''.$username.'\'@\'localhost\'';
            $revoke = 'REVOKE ALL PRIVILEGES ON `'.$oldName.'`.* FROM \''.$username.'\'@\'localhost\'';

            if (! $this->run(array_merge($this->mysqlCommand(), ['--execute='.$grant]))
                || ! $this->run(array_merge($this->mysqlCommand(), ['--execute='.$revoke]))) {
                return $this->error('Unable to move grants. The old database is still there.');
            }
        }

        if (! $this->run(array_merge($this->mysqlCommand(), ['--execute=FLUSH PRIVILEGES']))) {
            return $this->error('Unable to refresh grants. The old database is still there.');
        }

        if (! $this->run(array_merge($this->mysqlCommand(), [
            '--execute=DROP DATABASE IF EXISTS `'.$oldName.'`',
        ]))) {
            return $this->error('Unable to drop the old database. The tables are already in '.$newName.'.');
        }

        $database->database_name = $newName;
        $database->save();

        AuditService::log('update', $database, 'Renamed '.$oldName.' into '.$newName);

        return [
            'success' => true,
            'message' => 'Database renamed into '.$newName.'.',
        ];
    }

    private function serverHasDatabase(string $name): ?bool
    {
        $command = array_merge($this->mysqlCommand(), [
            '--batch',
            '--skip-column-names',
            '--execute=SHOW DATABASES',
        ]);

        $result = $this->process()->run($command);

        if (! $result->successful()) {
            return null;
        }

        $databases = array_map('trim', explode("\n", $result->output()));

        return in_array($name, $databases, true);
    }

    /** @return list<string>|null */
    private function tables(string $name): ?array
    {
        $command = array_merge($this->mysqlCommand(), [
            '--batch',
            '--skip-column-names',
            '--execute=SHOW TABLES',
            $name,
        ]);

        $result = $this->process()->run($command);

        if (! $result->successful()) {
            return null;
        }

        $tables = [];

        foreach (explode("\n", trim($result->output())) as $line) {
            $table = trim($line);
            if ($table !== '' && DatabaseMaintenanceService::isValidTableName($table)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /** @param list<string> $command */
    private function run(array $command): bool
    {
        return $this->process()->run($command)->successful();
    }

    private function process(): PendingProcess
    {
        return Process::env(['MYSQL_PWD' => (string) config('database.connections.mysql.password', '')])
            ->timeout(120);
    }

    /** @return list<string> */
    private function mysqlCommand(): array
    {
        return [
            'mysql',
            '--host='.(string) config('database.connections.mysql.host', '127.0.0.1'),
            '--port='.(string) config('database.connections.mysql.port', '3306'),
            '--user='.(string) config('database.connections.mysql.username', 'root'),
        ];
    }

    /** @return array{success: bool, message: string} */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
