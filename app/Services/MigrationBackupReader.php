<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Reads a migration export from an uploaded tar.gz backup.
 *
 * Only a JSON export file is used. Other backup parts are reported so the
 * user knows they still need a separate restore. Nothing is extracted to disk.
 */
class MigrationBackupReader
{
    public const MAX_ARCHIVE_BYTES = 20971520;

    public const MAX_EXPORT_BYTES = 2097152;

    public const MAX_ENTRIES = 100;

    /** @var list<string> */
    private const PREFERRED_NAMES = ['migration.json', 'export.json'];

    public function isBackup(UploadedFile $file): bool
    {
        $name = strtolower($file->getClientOriginalName());

        return str_ends_with($name, '.tar.gz') || str_ends_with($name, '.tgz');
    }

    /**
     * @return array{data: array<string, mixed>, export_file: string, other_files: list<string>}
     */
    public function read(UploadedFile $file): array
    {
        if (! $file->isValid() || $file->getSize() > self::MAX_ARCHIVE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Choose a backup archive of at most 20 MB.',
            ]);
        }

        $entries = $this->listEntries((string) $file->getRealPath());
        $candidates = [];

        foreach ($entries as $entry) {
            if ($entry['type'] !== '-' || ! str_ends_with(strtolower($entry['name']), '.json')) {
                continue;
            }

            if ($entry['size'] > self::MAX_EXPORT_BYTES) {
                throw ValidationException::withMessages([
                    'file' => 'The export file in the backup is too large.',
                ]);
            }

            $candidates[] = $entry;
        }

        if ($candidates === []) {
            throw ValidationException::withMessages([
                'file' => 'The backup must contain a migration JSON export.',
            ]);
        }

        usort($candidates, function (array $a, array $b): int {
            $rank = fn (array $entry): int => in_array(strtolower(basename($entry['name'])), self::PREFERRED_NAMES, true) ? 0 : 1;

            return [$rank($a), strlen($a['name'])] <=> [$rank($b), strlen($b['name'])];
        });

        $export = $candidates[0];
        $contents = $this->readEntry((string) $file->getRealPath(), $export['name']);

        if (strlen($contents) > self::MAX_EXPORT_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'The export file in the backup is too large.',
            ]);
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'file' => 'The export file in the backup must contain valid JSON.',
            ]);
        }

        if (! is_array($data)) {
            throw ValidationException::withMessages([
                'file' => 'The export file in the backup must contain a JSON object.',
            ]);
        }

        $otherFiles = [];
        foreach ($entries as $entry) {
            if ($entry['name'] !== $export['name']) {
                $otherFiles[] = $entry['name'];
            }
        }

        return [
            'data' => $data,
            'export_file' => $export['name'],
            'other_files' => $otherFiles,
        ];
    }

    /**
     * @return list<array{name: string, size: int, type: string}>
     */
    private function listEntries(string $path): array
    {
        $output = $this->run(['tar', '-tzvf', $path]);
        $entries = [];

        foreach (explode("\n", trim($output)) as $line) {
            if ($line === '') {
                continue;
            }

            if (preg_match('/^([-dl])\S*\s+\S+\s+(\d+)\s+\S+\s+\S+\s+(.+)$/', trim($line), $matches) !== 1) {
                continue;
            }

            $name = trim($matches[3]);
            if (str_starts_with($name, '/') || str_contains($name, '..')) {
                throw ValidationException::withMessages([
                    'file' => 'The backup contains unsafe paths.',
                ]);
            }

            if (preg_match('#^(?:[A-Za-z0-9._-]+/){0,3}[A-Za-z0-9._-]+$#', $name) !== 1) {
                continue;
            }

            $entries[] = ['name' => $name, 'size' => (int) $matches[2], 'type' => $matches[1]];

            if (count($entries) > self::MAX_ENTRIES) {
                throw ValidationException::withMessages([
                    'file' => 'The backup has too many files.',
                ]);
            }
        }

        return $entries;
    }

    private function readEntry(string $path, string $name): string
    {
        return $this->run(['tar', '-xOzf', $path, '--', $name]);
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): string
    {
        try {
            $process = new Process($command);
            $process->setTimeout(15);
            $process->mustRun();

            return $process->getOutput();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'file' => 'The backup archive could not be read.',
            ]);
        }
    }
}
