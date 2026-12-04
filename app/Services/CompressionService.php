<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls compression and static asset browser cache for a hosted site.
 *
 * Only fixed modes are accepted. The daemon writes a marked nginx block in
 * both vhosts and restores the old config if nginx rejects the change. The
 * database state is written only after the daemon accepted the change.
 */
class CompressionService
{
    public const MODES = ['off', 'gzip', 'gzip+brotli'];

    public function __construct(protected DaemonService $daemon) {}

    public function set(Site $site, string $mode, bool $browserCache): bool
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException('Invalid compression mode');
        }

        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change compression for the panel site');
        }

        $previous = [
            'compression_mode' => $site->compression_mode,
            'browser_cache' => (bool) $site->browser_cache,
        ];

        try {
            $ok = $this->daemon->setCompression($site->username, $mode, $browserCache);
        } catch (\Throwable $e) {
            Log::error('CompressionService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('CompressionService: daemon rejected compression change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update([
            'compression_mode' => $mode,
            'browser_cache' => $browserCache,
        ]);
        AuditService::logUpdate($site, $previous, 'Site compression '.$mode.' browser cache '.($browserCache ? 'on' : 'off'));

        return true;
    }
}
