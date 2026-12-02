<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Stores custom HTML error pages for a site.
 *
 * Only a fixed set of status codes is accepted. Pages are written by the
 * daemon, which also edits the nginx vhost and reloads nginx. The database is
 * updated only after the daemon reports success.
 */
class ErrorPagesService
{
    /** @var list<int> */
    public const STATUSES = [403, 404, 500, 502, 503, 504];

    public const MAX_BYTES = 65536;

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Replace all custom error pages for a site. Empty values remove a page.
     *
     * @param  array<mixed>  $pages
     */
    public function save(Site $site, array $pages): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change error pages for the panel site');
        }

        $normalized = self::normalize($pages);
        $previous = self::pages($site);

        try {
            $ok = $this->daemon->setErrorPages($site->username, $normalized);
        } catch (\Throwable $e) {
            Log::error('ErrorPagesService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('ErrorPagesService: daemon rejected error page change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['error_pages' => $normalized]);
        AuditService::logUpdate($site, [
            'error_pages' => $previous,
        ], 'Custom error pages updated');

        return true;
    }

    /**
     * Return the stored pages using the same shape as save() accepts.
     *
     * @return array<int, string>
     */
    public static function pages(Site $site): array
    {
        $stored = $site->error_pages;

        if (! is_array($stored)) {
            return [];
        }

        $result = [];
        foreach ($stored as $status => $html) {
            $code = (int) $status;
            if (! in_array($code, self::STATUSES, true) || strlen($html) > self::MAX_BYTES) {
                continue;
            }
            if ($html !== '') {
                $result[$code] = $html;
            }
        }
        ksort($result);

        return $result;
    }

    /**
     * Validate and sort pages by status code.
     *
     * @param  array<mixed>  $pages
     * @return array<int, string>
     */
    public static function normalize(array $pages): array
    {
        $result = [];

        foreach ($pages as $status => $html) {
            $code = is_numeric($status) ? (int) $status : 0;

            if (! in_array($code, self::STATUSES, true)) {
                if ($html !== '' && $html !== null) {
                    throw new \InvalidArgumentException("Unsupported error page status: {$status}");
                }

                continue;
            }

            if (! is_string($html)) {
                throw new \InvalidArgumentException("Error page for {$code} must be text");
            }

            if (strlen($html) > self::MAX_BYTES) {
                throw new \InvalidArgumentException("Error page for {$code} is too large");
            }

            if ($html !== '') {
                $result[$code] = $html;
            }
        }

        ksort($result);

        return $result;
    }
}
