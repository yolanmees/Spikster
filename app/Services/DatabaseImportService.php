<?php

namespace App\Services;

use App\Models\Database;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * Imports a SQL file into one site database.
 *
 * A preview stores the file for a short time and checks for tables that
 * already exist. The import rechecks that preview and runs mysql with the
 * database name as a separate argument and the password in the environment.
 */
class DatabaseImportService
{
    public const MAX_FILE_BYTES = 2097152;

    public const TOKEN_TTL_MINUTES = 15;

    /** @var list<string> */
    private const BLOCKED_SQL = [
        '/\b(?:CREATE|DROP|ALTER|RENAME)\s+DATABASE\b/i',
        '/\b(?:CREATE|DROP|ALTER|RENAME)\s+USER\b/i',
        '/\b(?:GRANT|REVOKE)\b/i',
        '/\bSET\s+GLOBAL\b/i',
        '/\bINTO\s+(?:OUT|DUMP)FILE\b/i',
        '/\bLOAD_FILE\s*\(/i',
        '/\bLOAD\s+DATA\s+LOCAL\b/i',
        '/^\s*USE\s+/im',
    ];

    public static function isValidName(string $name): bool
    {
        return (bool) preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/', $name);
    }

    /** Check SQL before it is sent to mysql, also used when cloning a database. */
    public function isSafeSql(string $sql): bool
    {
        return ! $this->containsBlockedSql($sql);
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(Database $database, ?UploadedFile $file): array
    {
        if (! $file || ! $file->isValid()) {
            return $this->error('Choose a SQL file.');
        }

        if (! in_array(strtolower($file->getClientOriginalExtension()), ['sql', 'txt'], true)) {
            return $this->error('Use a SQL file.');
        }

        $sql = (string) file_get_contents((string) $file->getRealPath());

        return $this->previewSql($database, $sql, $file->getClientOriginalName(), (int) $file->getSize());
    }

    /**
     * Preview SQL text sent through the API.
     *
     * @return array<string, mixed>
     */
    public function previewText(Database $database, string $sql, string $filename = 'import.sql'): array
    {
        return $this->previewSql($database, $sql, $filename, strlen($sql));
    }

    /**
     * @return array<string, mixed>
     */
    private function previewSql(Database $database, string $sql, string $filename, int $size): array
    {
        $name = (string) $database->database_name;
        if (! self::isValidName($name)) {
            return $this->error('Invalid database name.');
        }

        if ($size > self::MAX_FILE_BYTES) {
            return $this->error('SQL file is too large. The limit is 2 MB.');
        }

        if (trim($sql) === '') {
            return $this->error('SQL file is empty.');
        }

        if ($this->containsBlockedSql($sql)) {
            return $this->error('This SQL file contains a blocked statement.');
        }

        $existing = $this->existingTables($name);
        if ($existing === null) {
            return $this->error('Cannot read tables from the database.');
        }

        $tables = $this->tablesInDump($sql);
        $token = bin2hex(random_bytes(16));
        Cache::put($this->cacheKey($token), [
            'database_id' => (int) $database->id,
            'site_id' => (string) $database->site_id,
            'database_name' => $name,
            'sql' => $sql,
        ], now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return [
            'success' => true,
            'token' => $token,
            'filename' => $filename,
            'size' => $size,
            'tables' => $tables,
            'conflicts' => array_values(array_intersect($tables, $existing)),
            'statement_count' => $this->statementCount($sql),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function import(Database $database, string $token): array
    {
        $name = (string) $database->database_name;
        if (! self::isValidName($name)) {
            return $this->error('Invalid database name.');
        }

        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $this->error('Invalid import token.');
        }

        $data = Cache::pull($this->cacheKey($token));
        if (! is_array($data)
            || ($data['database_id'] ?? null) !== (int) $database->id
            || ($data['site_id'] ?? null) !== (string) $database->site_id
            || ($data['database_name'] ?? null) !== $name) {
            return $this->error('Import preview expired. Start again.');
        }

        $sql = (string) ($data['sql'] ?? '');
        if ($this->containsBlockedSql($sql)) {
            return $this->error('This SQL file contains a blocked statement.');
        }

        $existing = $this->existingTables($name);
        if ($existing === null) {
            return $this->error('Cannot read tables from the database.');
        }

        $conflicts = array_values(array_intersect($this->tablesInDump($sql), $existing));
        if ($conflicts !== []) {
            return $this->error('These tables already exist: '.implode(', ', $conflicts));
        }

        $result = Process::env(['MYSQL_PWD' => $this->password()])
            ->timeout(120)
            ->input($sql)
            ->run($this->mysqlCommand($name));

        if (! $result->successful()) {
            return $this->error('Database import failed.');
        }

        AuditService::log('update', $database, 'Imported SQL into '.$name);

        return ['success' => true, 'message' => 'SQL imported.'];
    }

    /**
     * @return list<string>
     */
    private function tablesInDump(string $sql): array
    {
        preg_match_all(
            '/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z][A-Za-z0-9_]*)`?/i',
            $sql,
            $matches
        );

        return array_values(array_unique($matches[1]));
    }

    private function statementCount(string $sql): int
    {
        return count(array_filter(array_map('trim', explode(';', $sql))));
    }

    private function containsBlockedSql(string $sql): bool
    {
        foreach (self::BLOCKED_SQL as $pattern) {
            if (preg_match($pattern, $sql) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>|null
     */
    private function existingTables(string $name): ?array
    {
        $command = array_merge($this->mysqlCommand($name, false), [
            '--batch',
            '--skip-column-names',
            '--execute=SHOW TABLES',
            $name,
        ]);

        $result = Process::env(['MYSQL_PWD' => $this->password()])
            ->timeout(30)
            ->run($command);

        if (! $result->successful()) {
            return null;
        }

        $lines = explode("\n", trim($result->output()));

        return array_values(array_filter(array_map(
            fn (string $line): string => trim($line, " \t\r\n`"),
            $lines
        )));
    }

    /**
     * @return list<string>
     */
    private function mysqlCommand(string $name, bool $withDatabase = true): array
    {
        $command = [
            'mysql',
            '--host='.(string) config('database.connections.mysql.host', '127.0.0.1'),
            '--port='.(string) config('database.connections.mysql.port', '3306'),
            '--user='.(string) config('database.connections.mysql.username', 'root'),
        ];

        if ($withDatabase) {
            $command[] = $name;
        }

        return $command;
    }

    private function password(): string
    {
        return (string) config('database.connections.mysql.password', '');
    }

    private function cacheKey(string $token): string
    {
        return 'sql-import:'.$token;
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
