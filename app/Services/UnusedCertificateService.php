<?php

namespace App\Services;

use App\Models\Alias;
use App\Models\Site;

/**
 * Finds Let's Encrypt certificates that no site or alias uses anymore.
 *
 * Certbot keeps every issued certificate in its live directory. When a site
 * is deleted or a domain changes, the old folder stays behind. This service
 * only reads those folders and compares them with the domains in the panel.
 * It never deletes a certificate.
 */
class UnusedCertificateService
{
    public function __construct(protected readonly string $liveDirectory = '/etc/letsencrypt/live') {}

    /**
     * @return list<array{domain: string, path: string}>
     */
    public function find(): array
    {
        $used = $this->usedDomains();
        $unused = [];

        foreach ($this->certificateFolders() as $folder) {
            if (isset($used[$folder['domain']])) {
                continue;
            }

            $unused[] = $folder;
        }

        usort($unused, fn (array $a, array $b) => strcmp($a['domain'], $b['domain']));

        return $unused;
    }

    /**
     * @return array<string, true>
     */
    protected function usedDomains(): array
    {
        $used = [];

        foreach (Site::query()->select('domain')->get() as $site) {
            $used[strtolower((string) $site->domain)] = true;
        }

        foreach (Alias::query()->select('domain')->get() as $alias) {
            $used[strtolower((string) $alias->domain)] = true;
        }

        return $used;
    }

    /**
     * @return list<array{domain: string, path: string}>
     */
    protected function certificateFolders(): array
    {
        if (! is_dir($this->liveDirectory)) {
            return [];
        }

        $folders = [];

        foreach (scandir($this->liveDirectory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $this->liveDirectory.'/'.$entry;

            if (! is_dir($path)) {
                continue;
            }

            $folders[] = [
                'domain' => strtolower($entry),
                'path' => $path,
            ];
        }

        return $folders;
    }
}
