<?php

namespace App\Services;

use App\Models\Site;
use App\Support\AliasDomain;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Issues a wildcard certificate through Cloudflare DNS validation.
 *
 * The Cloudflare token stays on the server. The daemon writes it to a root
 * only credentials file and certbot handles the ACME TXT record itself, so
 * the token never reaches the browser, the socket log or a process list.
 */
class WildcardCertificateService
{
    public function __construct(
        protected CloudflareService $cloudflare,
        protected DaemonService $daemon
    ) {}

    public function issue(Site $site, string $domain): bool
    {
        if ($site->isPanel()) {
            throw new RuntimeException('Cannot issue a wildcard certificate for the panel site');
        }

        $domain = $this->normalizeDomain($domain);
        $this->assertDomainBelongsToSite($site, $domain);
        $token = $this->token();

        try {
            $result = $this->daemon->issueWildcardSSL($site->username, $domain, $token);
        } catch (\Throwable $e) {
            Log::error('WildcardCertificateService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $result) {
            Log::error('WildcardCertificateService: daemon rejected wildcard certificate', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        Cache::forget("ssl_cert_{$site->domain}");
        AuditService::log('update', $site, 'Wildcard certificate issued');

        return true;
    }

    protected function normalizeDomain(string $domain): string
    {
        $normalized = AliasDomain::normalize($domain);

        if ($normalized === null || str_starts_with($normalized, '*.') || substr_count($normalized, '.') < 1) {
            throw new InvalidArgumentException('Use a valid domain such as example.com.');
        }

        return $normalized;
    }

    protected function assertDomainBelongsToSite(Site $site, string $domain): void
    {
        $allowed = [strtolower((string) $site->domain)];

        foreach ($site->aliases as $alias) {
            $allowed[] = strtolower((string) $alias->domain);
        }

        foreach ($site->server->domains ?? [] as $domainRecord) {
            $allowed[] = strtolower((string) $domainRecord->domain);
        }

        if (! in_array($domain, $allowed, true)) {
            throw new InvalidArgumentException('This domain is not linked to the site.');
        }
    }

    protected function token(): string
    {
        if (! $this->cloudflare->isConfigured()) {
            throw new RuntimeException('Cloudflare is not configured. Add a token in Settings first.');
        }

        $token = (string) config('services.cloudflare.api_token');
        if ($token === '') {
            throw new RuntimeException('Cloudflare is not configured. Add a token in Settings first.');
        }

        return $token;
    }
}
