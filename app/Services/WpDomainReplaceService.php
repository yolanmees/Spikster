<?php

namespace App\Services;

use App\Models\Site;
use App\Models\Wordpress;
use Illuminate\Support\Facades\Log;
use Throwable;

class WpDomainReplaceService
{
    private const DOMAIN_PATTERN = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    public function __construct(private RemoteDaemonService $daemon) {}

    /**
     * Preview or apply a domain replace on a WordPress install.
     * The daemon always runs a dry run first and saves a database backup before applying.
     *
     * @return array{success: bool, output?: string, backup?: string, message?: string}
     */
    public function run(Site $site, Wordpress $wordpress, string $from, string $to, bool $apply = false): array
    {
        if ((string) $wordpress->site_id !== (string) $site->site_id) {
            return ['success' => false, 'message' => 'This WordPress install does not belong to the site.'];
        }

        $from = strtolower(trim($from));
        $to = strtolower(trim($to));

        foreach ([$from, $to] as $domain) {
            if (strlen($domain) > 253 || preg_match(self::DOMAIN_PATTERN, $domain) !== 1) {
                return ['success' => false, 'message' => 'Use plain domain names such as example.com.'];
            }
        }

        if ($from === $to) {
            return ['success' => false, 'message' => 'The old and new domain must be different.'];
        }

        try {
            if (! $site->server) {
                return ['success' => false, 'message' => 'No server linked.'];
            }
            $result = $this->daemon->send($site->server, 'site.wp-domain-replace', [
                'username' => (string) $site->username,
                'path' => (string) $wordpress->path,
                'from' => $from,
                'to' => $to,
                'apply' => $apply ? '1' : '0',
            ]);
        } catch (Throwable $e) {
            Log::error('WordPress domain replace failed', ['site_id' => $site->getKey(), 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Could not replace this domain.'];
        }

        if (! ($result['success'] ?? false)) {
            return ['success' => false, 'message' => 'Could not replace this domain.'];
        }

        return [
            'success' => true,
            'output' => (string) ($result['output'] ?? ''),
            'backup' => (string) ($result['backup'] ?? ''),
        ];
    }
}
