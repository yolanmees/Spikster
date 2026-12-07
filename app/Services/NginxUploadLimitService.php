<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * Controls the nginx client_max_body_size for one site.
 *
 * The daemon writes a marked directive to the site vhost. An empty limit
 * removes the directive so the nginx default applies. The database column is
 * updated only after the daemon reports success.
 */
class NginxUploadLimitService
{
    /** @var array<string, string> */
    public const PRESETS = [
        'default' => '',
        '64m' => '64M',
        '256m' => '256M',
        '1g' => '1G',
    ];

    private const LIMIT_PATTERN = '/^(?:[1-9][0-9]{0,3})[KMG]$/';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Validate an upload limit. An empty value means the nginx default.
     */
    public static function normalize(?string $limit): ?string
    {
        if ($limit === null) {
            return null;
        }

        $limit = trim($limit);
        if ($limit === '') {
            return null;
        }

        if (! preg_match(self::LIMIT_PATTERN, $limit)) {
            throw new \InvalidArgumentException('Use a size like 64M, 256M or 1G.');
        }

        return $limit;
    }

    public function set(Site $site, ?string $limit): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change the upload limit for the panel site');
        }

        $normalized = self::normalize($limit);
        $previous = $site->nginx_upload_limit;

        if ($previous === $normalized) {
            return true;
        }

        try {
            $ok = $this->daemon->setNginxUploadLimit($site->username, $normalized ?? '');
        } catch (\Throwable $e) {
            Log::error('NginxUploadLimitService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('NginxUploadLimitService: daemon rejected change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        $site->update(['nginx_upload_limit' => $normalized]);
        AuditService::logUpdate($site, [
            'nginx_upload_limit' => $previous,
        ], 'Site nginx upload limit updated');

        return true;
    }
}
