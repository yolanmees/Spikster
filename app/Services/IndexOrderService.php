<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls which file nginx serves first when a visitor opens a folder.
 *
 * The daemon writes a marked index directive to the site vhost. An empty order
 * removes the directive so the nginx default applies. The database column only
 * records the requested state and is updated after the daemon reports success.
 */
class IndexOrderService
{
    /** @var array<string, string> */
    public const PRESETS = [
        'default' => '',
        'php' => 'index.php index.html index.htm',
        'html' => 'index.html index.htm index.php',
    ];

    private const MAX_FILES = 5;

    private const FILE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Validate an index order. An empty or null order means nginx default.
     */
    public static function normalize(?string $order): ?string
    {
        if ($order === null) {
            return null;
        }

        $order = trim($order);
        if ($order === '') {
            return null;
        }

        $files = preg_split('/\s+/', $order) ?: [];
        if (count($files) > self::MAX_FILES) {
            throw new \InvalidArgumentException('Use at most '.self::MAX_FILES.' index files.');
        }

        $seen = [];
        foreach ($files as $file) {
            if (! preg_match(self::FILE_PATTERN, $file)) {
                throw new \InvalidArgumentException("Invalid index file: {$file}");
            }

            $key = strtolower($file);
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException("Duplicate index file: {$file}");
            }

            $seen[$key] = true;
        }

        return implode(' ', $files);
    }

    public function set(Site $site, ?string $order): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change index order for the panel site');
        }

        $normalized = self::normalize($order);
        $previous = $site->index_order;

        try {
            $ok = $this->daemon->setIndexOrder($site->username, $normalized ?? '');
        } catch (\Throwable $e) {
            Log::error('IndexOrderService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('IndexOrderService: daemon rejected change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['index_order' => $normalized]);
        AuditService::logUpdate($site, [
            'index_order' => $previous,
        ], 'Site index order updated');

        return true;
    }
}
