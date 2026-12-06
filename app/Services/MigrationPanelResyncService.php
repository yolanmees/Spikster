<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * Holds an uploaded export between a panel resync dry run and the resync.
 *
 * The preview only reads and counts changes. It stores the export in the
 * cache for a short time and returns a token. Resync pulls that token once
 * so the same dry run cannot be used twice.
 */
class MigrationPanelResyncService
{
    public const TOKEN_TTL_MINUTES = 15;

    public function __construct(
        protected MigrationPanelImportService $panelImport,
        protected MigrationResyncService $resync,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(string $source, ?UploadedFile $file): array
    {
        $prepared = $this->panelImport->prepare($source, $file);
        $report = $this->resync->preview($prepared['data']);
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
     * @return array<string, mixed>
     */
    public function resync(string $token): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return $this->error('Invalid resync token. Start the preview again.');
        }

        $held = Cache::pull($this->cacheKey($token));
        if (! is_array($held) || ! isset($held['data'])) {
            return $this->error('Resync preview expired. Start the preview again.');
        }

        $result = $this->resync->resync($held['data']);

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
        return 'spikster:migration-resync:'.$token;
    }
}
