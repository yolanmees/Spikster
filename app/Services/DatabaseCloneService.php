<?php

namespace App\Services;

use App\Models\Database;
use Illuminate\Support\Facades\Process;

/**
 * Copies one site database into a new empty database on the same server.
 *
 * The source is dumped through the export service. The dump is checked before
 * it is fed to the import service, which blocks unsafe statements and checks
 * for table conflicts. The password stays outside the process command line.
 */
class DatabaseCloneService
{
    public function __construct(
        private readonly DatabaseExportService $export,
        private readonly DatabaseService $databases,
        private readonly DatabaseImportService $import
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function clone(Database $source, string $targetName): array
    {
        $sourceName = (string) $source->database_name;
        $siteId = (string) $source->site_id;

        if (! DatabaseImportService::isValidName($targetName)) {
            return $this->error('Invalid database name.');
        }

        if ($targetName === $sourceName) {
            return $this->error('Choose a different database name.');
        }

        if (Database::where('site_id', $siteId)->where('database_name', $targetName)->exists()) {
            return $this->error('That database already exists.');
        }

        $exists = $this->serverHasDatabase($targetName);
        if ($exists === null) {
            return $this->error('Cannot read databases from the server.');
        }

        if ($exists) {
            return $this->error('That database already exists on the server.');
        }

        $dump = $this->export->dump($source);
        if (! $dump['success']) {
            return $this->error('Database export failed.');
        }

        $sql = (string) ($dump['sql'] ?? '');
        if (trim($sql) === '') {
            return $this->error('The dump is empty.');
        }

        if (strlen($sql) > DatabaseImportService::MAX_FILE_BYTES) {
            return $this->error('SQL dump is too large. The limit is 2 MB.');
        }

        if (! $this->import->isSafeSql($sql)) {
            return $this->error('This SQL dump contains a blocked statement.');
        }

        $created = $this->databases->createDatabase($targetName, $siteId);
        if (! $created['success'] || ! isset($created['database']) || ! $created['database'] instanceof Database) {
            return $this->error('Unable to create the target database.');
        }

        /** @var Database $target */
        $target = $created['database'];
        $preview = $this->import->previewText($target, $sql, $targetName.'.sql');
        if (! $preview['success']) {
            return $this->error('The target database could not be prepared.');
        }

        $import = $this->import->import($target, (string) $preview['token']);
        if (! $import['success']) {
            return $this->error('Database import failed. The empty target database is still there.');
        }

        AuditService::log('create', $target, 'Cloned '.$sourceName.' into '.$targetName);

        return [
            'success' => true,
            'message' => 'Database cloned into '.$targetName.'.',
            'database' => $target,
        ];
    }

    private function serverHasDatabase(string $name): ?bool
    {
        $command = array_merge($this->mysqlCommand(), [
            '--batch',
            '--skip-column-names',
            '--execute=SHOW DATABASES',
        ]);

        $result = Process::env(['MYSQL_PWD' => (string) config('database.connections.mysql.password', '')])
            ->timeout(30)
            ->run($command);

        if (! $result->successful()) {
            return null;
        }

        $databases = array_map('trim', explode("\n", $result->output()));

        return in_array($name, $databases, true);
    }

    /**
     * @return list<string>
     */
    private function mysqlCommand(): array
    {
        return [
            'mysql',
            '--host='.(string) config('database.connections.mysql.host', '127.0.0.1'),
            '--port='.(string) config('database.connections.mysql.port', '3306'),
            '--user='.(string) config('database.connections.mysql.username', 'root'),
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
