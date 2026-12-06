<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * Holds an uploaded migration export between a panel dry run and the import.
 *
 * The preview validates and checks the file without writing. It stores the
 * export in the cache for a short time and returns a token. Import pulls that
 * token once so the same preview cannot be used twice.
 */
class MigrationPanelImportService
{
    public const MAX_FILE_BYTES = 2097152;

    public const MAX_BACKUP_BYTES = 20971520;

    public const TOKEN_TTL_MINUTES = 15;

    /** @var list<string> */
    private const SOURCES = ['plesk', 'cpanel', 'directadmin'];

    public function __construct(
        protected MigrationImporterService $importer,
        protected MigrationBackupReader $backupReader,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(string $source, ?UploadedFile $file): array
    {
        $prepared = $this->prepare($source, $file);

        $report = $this->importer->getDryRunReport($prepared['data']);
        $token = bin2hex(random_bytes(16));
        Cache::put($this->cacheKey($token), [
            'source' => $source,
            'data' => $prepared['data'],
            'filename' => $prepared['filename'],
        ], now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return array_merge($report, [
            'token' => $token,
            'source' => $source,
            'filename' => $prepared['filename'],
            'export_file' => $prepared['export_file'],
            'other_files' => $prepared['other_files'],
        ]);
    }

    /**
     * Validate an uploaded export without caching or writing anything.
     * Shared with the resync panel so both flows accept the same files.
     *
     * @return array<string, mixed>
     */
    public function prepare(string $source, ?UploadedFile $file): array
    {
        if (! in_array($source, self::SOURCES, true)) {
            throw ValidationException::withMessages(['source' => 'Choose Plesk, cPanel or DirectAdmin.']);
        }

        if (! $file || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Choose a JSON export or a backup archive.']);
        }

        $isBackup = $this->backupReader->isBackup($file);
        $maxBytes = $isBackup ? self::MAX_BACKUP_BYTES : self::MAX_FILE_BYTES;
        if ($file->getSize() > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => $isBackup ? 'Choose a backup archive of at most 20 MB.' : 'Choose a JSON export file of at most 2 MB.',
            ]);
        }

        $contents = file_get_contents((string) $file->getRealPath());
        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'The export file could not be read.']);
        }

        if ($isBackup) {
            $backup = $this->backupReader->read($file);
            $decoded = $backup['data'];
        } else {
            try {
                $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw ValidationException::withMessages(['file' => 'The export file must contain valid JSON.']);
            }

            if (! is_array($decoded)) {
                throw ValidationException::withMessages(['file' => 'The export file must contain a JSON object.']);
            }
        }

        $data = Validator::make(['data' => $decoded], $this->rules())->validate()['data'];

        return [
            'source' => $source,
            'data' => $data,
            'filename' => $file->getClientOriginalName(),
            'export_file' => $isBackup ? $backup['export_file'] : null,
            'other_files' => $isBackup ? $backup['other_files'] : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function import(string $token): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $this->error('Invalid import token. Start the preview again.');
        }

        $held = Cache::pull($this->cacheKey($token));
        if (! is_array($held) || ! isset($held['source'], $held['data'])) {
            return $this->error('Import preview expired. Start the preview again.');
        }

        $data = $held['data'];
        $report = $this->importer->getDryRunReport($data);
        if ($report['domain_conflicts'] !== [] || $report['dns_conflicts'] !== []) {
            return $this->error('The export has conflicts. Start a new preview after you fix them.');
        }

        $result = $this->importer->import($data, (string) $held['source']);

        return array_merge($result, [
            'success' => $result['completed'],
            'filename' => (string) ($held['filename'] ?? 'export.json'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }

    private function cacheKey(string $token): string
    {
        return 'spikster:migration-panel:'.$token;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'data' => ['required', 'array'],
            'data.preflight' => ['sometimes', 'array'],
            'data.sites' => ['sometimes', 'array', 'max:100'],
            'data.sites.*' => ['array'],
            'data.sites.*.domain' => ['required', 'string', 'max:255'],
            'data.sites.*.username' => ['sometimes', 'string', 'max:64'],
            'data.sites.*.password' => ['sometimes', 'string', 'max:255'],
            'data.sites.*.db_password' => ['sometimes', 'string', 'max:255'],
            'data.sites.*.php' => ['sometimes', 'string', 'max:16'],
            'data.sites.*.basepath' => ['sometimes', 'string', 'max:255'],
            'data.sites.*.aliases' => ['sometimes', 'array', 'max:50'],
            'data.sites.*.aliases.*' => ['string', 'max:255'],
            'data.databases' => ['sometimes', 'array', 'max:100'],
            'data.databases.*' => ['array'],
            'data.databases.*.name' => ['required', 'string', 'max:64'],
            'data.databases.*.site_domain' => ['sometimes', 'string', 'max:255'],
            'data.databases.*.users' => ['sometimes', 'array', 'max:50'],
            'data.databases.*.users.*.username' => ['required', 'string', 'max:64'],
            'data.databases.*.users.*.password' => ['sometimes', 'string', 'max:255'],
            'data.dns' => ['sometimes', 'array', 'max:500'],
            'data.dns.*' => ['array'],
            'data.dns.*.zone' => ['required', 'string', 'max:255'],
            'data.dns.*.value' => ['required', 'string', 'max:4096'],
            'data.dns.*.domain' => ['sometimes', 'string', 'max:255'],
            'data.dns.*.domain_id' => ['sometimes', 'string', 'max:64'],
            'data.dns.*.site_id' => ['sometimes', 'string', 'max:64'],
            'data.dns.*.type' => ['sometimes', 'string', 'max:32'],
            'data.dns.*.ttl' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
            'data.dns.*.priority' => ['sometimes', 'nullable', 'integer'],
            'data.mailboxes' => ['sometimes', 'array', 'max:200'],
            'data.mailboxes.*' => ['array'],
            'data.mailboxes.*.email' => ['required', 'email', 'max:255'],
            'data.mailboxes.*.domain' => ['sometimes', 'string', 'max:255'],
            'data.mailboxes.*.password' => ['sometimes', 'string', 'max:255'],
            'data.mailboxes.*.quota_mb' => ['sometimes', 'integer', 'min:1', 'max:1048576'],
            'data.mailboxes.*.forwarders' => ['sometimes', 'array', 'max:50'],
            'data.mailboxes.*.forwarders.*.destination' => ['required', 'email', 'max:255'],
            'data.mailboxes.*.forwarders.*.source' => ['sometimes', 'email', 'max:255'],
        ];
    }
}
