<?php

namespace App\Services;

use App\Models\Server;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;

/**
 * Reads a remote migration export and returns a dry run report.
 * Nothing is created or changed on either server.
 */
class MigrationRemotePreviewService
{
    public function __construct(
        protected MigrationRemoteReader $reader,
        protected MigrationImporterService $importer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(Server $server, string $path, string $source): array
    {
        $data = $this->readAndValidate($server, $path);

        $report = $this->importer->getDryRunReport($data);
        $preflight = $this->importer->preflight($data['preflight'] ?? $data);

        return array_merge([
            'success' => true,
            'source' => $source,
            'path' => $path,
            'preflight' => $preflight,
        ], $report);
    }

    /**
     * Import a checked export from a managed server.
     *
     * @return array<string, mixed>
     */
    public function import(Server $server, string $path, string $source): array
    {
        $data = $this->readAndValidate($server, $path);

        $report = $this->importer->getDryRunReport($data);
        if (($report['domain_conflicts'] ?? []) !== [] || ($report['dns_conflicts'] ?? []) !== []) {
            throw ValidationException::withMessages([
                'path' => 'The remote export has conflicts. Run a new preview after you fix them.',
            ]);
        }

        $result = $this->importer->import($data, $source);

        return array_merge([
            'success' => true,
            'source' => $source,
            'path' => $path,
            'dry_run' => false,
        ], $result);
    }

    /**
     * @return array<string, mixed>
     */
    private function readAndValidate(Server $server, string $path): array
    {
        if (! $this->reader->isAllowedPath($path)) {
            throw ValidationException::withMessages([
                'path' => 'Use a JSON file under /tmp, /root or /home.',
            ]);
        }

        try {
            $contents = $this->reader->read($server, $path);
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'path' => 'The remote export could not be read.',
            ]);
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'path' => 'The remote export must contain valid JSON.',
            ]);
        }

        if (! is_array($data)) {
            throw ValidationException::withMessages([
                'path' => 'The remote export must contain a JSON object.',
            ]);
        }

        $data = Validator::make($data, [
            'preflight' => ['sometimes', 'array'],
            'sites' => ['sometimes', 'array', 'max:100'],
            'databases' => ['sometimes', 'array', 'max:100'],
            'dns' => ['sometimes', 'array', 'max:500'],
            'mailboxes' => ['sometimes', 'array', 'max:100'],
        ])->validate();

        return $data;
    }
}
