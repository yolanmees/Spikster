<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Changes the document root (nginx root) of a site.
 *
 * The daemon rewrites every vhost for the site and checks nginx before it
 * reloads. The database is only updated after the daemon reports success, so a
 * failed change never leaves the panel and nginx out of step.
 */
class DocumentRootService
{
    private const MAX_LENGTH = 255;

    private const SEGMENT_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Normalize a document root to a path inside the site web folder.
     * An empty root means the site home itself.
     */
    public static function normalize(?string $root): string
    {
        $root = trim((string) $root);

        if ($root === '' || $root === '/') {
            return '';
        }

        if (! str_starts_with($root, '/')) {
            $root = '/'.$root;
        }

        if (strlen($root) > self::MAX_LENGTH || preg_match('/\s/', $root) || str_contains($root, '\\') || str_contains($root, '..')) {
            throw new \InvalidArgumentException('Use a path inside the site folder without spaces or "..".');
        }

        $segments = explode('/', trim($root, '/'));
        foreach ($segments as $segment) {
            if ($segment === '' || ! preg_match(self::SEGMENT_PATTERN, $segment)) {
                throw new \InvalidArgumentException("Invalid document root: {$root}");
            }
        }

        return '/'.implode('/', $segments);
    }

    public function set(Site $site, ?string $root): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change the document root of the panel site');
        }

        $normalized = self::normalize($root);
        $previous = $site->basepath;

        if ($previous === $normalized) {
            return true;
        }

        try {
            $ok = $this->daemon->setDocumentRoot($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('DocumentRootService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('DocumentRootService: daemon rejected change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['basepath' => $normalized]);
        AuditService::logUpdate($site, ['basepath' => $previous], 'Site document root updated');

        return true;
    }
}
