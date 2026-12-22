<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DomainService
{
    public const PURPOSE_WEB = 'web';

    public const PURPOSE_EMAIL = 'email';

    public const PURPOSE_DNS = 'dns';

    public const PURPOSE_PARKED = 'parked';

    public const PURPOSES = [self::PURPOSE_WEB, self::PURPOSE_EMAIL, self::PURPOSE_DNS, self::PURPOSE_PARKED];

    /**
     * Labels for the purpose selector in the panel.
     *
     * @return array<string, string>
     */
    public static function purposeOptions(): array
    {
        return [
            self::PURPOSE_WEB => 'Web hosting',
            self::PURPOSE_EMAIL => 'Email only',
            self::PURPOSE_DNS => 'DNS only',
            self::PURPOSE_PARKED => 'Parking page',
        ];
    }

    /**
     * Readable label for a stored purpose.
     */
    public static function purposeLabel(string $purpose): string
    {
        return self::purposeOptions()[$purpose] ?? 'Web hosting';
    }

    /**
     * Normalize a stored purpose. Empty values keep the classic web hosting mode.
     */
    public static function normalizePurpose(?string $purpose): string
    {
        $value = strtolower(trim((string) $purpose));

        if ($value === '') {
            return self::PURPOSE_WEB;
        }

        if (! in_array($value, self::PURPOSES, true)) {
            throw new InvalidArgumentException('Invalid domain purpose. Use web, email, dns or parked.');
        }

        return $value;
    }

    /**
     * Email, DNS and parked domains never point at a website.
     */
    protected function siteIdForPurpose(string $purpose, ?string $siteId): ?string
    {
        return $purpose === self::PURPOSE_WEB ? $siteId : null;
    }

    /**
     * Get all domains query.
     */
    /** @return Builder<Domain> */
    public function getAllDomainsQuery(): Builder
    {
        return Domain::with(['site', 'server', 'dnsRecords']);
    }

    /**
     * Get all domains.
     */
    /** @return Collection<int, Domain> */
    public function getAllDomains(): Collection
    {
        return $this->getAllDomainsQuery()->get();
    }

    /**
     * Get domain by ID.
     */
    public function getDomainById(string $domainId): ?Domain
    {
        return Domain::where('domain_id', $domainId)
            ->with(['site', 'server', 'dnsRecords'])
            ->first();
    }

    /**
     * Get domains by site.
     */
    /** @return Collection<int, Domain> */
    public function getDomainsBySite(string $siteId): Collection
    {
        return Domain::where('site_id', $siteId)
            ->with(['dnsRecords'])
            ->get();
    }

    /**
     * Get domains by server.
     */
    /** @return Collection<int, Domain> */
    public function getDomainsByServer(string $serverId): Collection
    {
        return Domain::where('server_id', $serverId)
            ->with(['site', 'dnsRecords'])
            ->get();
    }

    /**
     * Create a new domain.
     */
    /** @param array<string, mixed> $data */
    public function createDomain(array $data): Domain
    {
        $purpose = self::normalizePurpose($data['purpose'] ?? null);
        $siteId = $this->siteIdForPurpose($purpose, $data['site_id'] ?? null);

        $domain = Domain::create([
            'domain_id' => Str::uuid(),
            'site_id' => $siteId,
            'server_id' => $data['server_id'],
            'domain' => $this->normalizeDomainName((string) ($data['domain'] ?? '')),
            'purpose' => $purpose,
            'is_primary' => $data['is_primary'] ?? false,
        ]);

        return $domain;
    }

    /**
     * Update a domain.
     */
    /** @param array<string, mixed> $data */
    public function updateDomain(Domain $domain, array $data): Domain
    {
        $purpose = self::normalizePurpose($data['purpose'] ?? $domain->purpose);
        $siteId = $this->siteIdForPurpose($purpose, $data['site_id'] ?? $domain->site_id);

        $domain->update([
            'domain' => $this->normalizeDomainName((string) ($data['domain'] ?? $domain->domain)),
            'site_id' => $siteId,
            'purpose' => $purpose,
        ]);

        return $domain->fresh() ?? $domain;
    }

    /**
     * Change what a domain is used for. Web keeps the site link, email and DNS
     * clear it so the domain cannot serve a website by accident.
     */
    public function setPurpose(Domain $domain, string $purpose): Domain
    {
        $normalized = self::normalizePurpose($purpose);
        $previous = [
            'purpose' => $domain->purpose,
            'site_id' => $domain->site_id,
        ];

        $domain->update([
            'purpose' => $normalized,
            'site_id' => $this->siteIdForPurpose($normalized, $domain->site_id),
        ]);

        $fresh = $domain->fresh();
        AuditService::logUpdate($domain, $previous, 'Domain purpose set to '.$normalized);

        return $fresh ?? $domain;
    }

    /**
     * Store international names as punycode so DNS and the daemon get ASCII.
     */
    protected function normalizeDomainName(?string $domain): string
    {
        return app(DomainNameService::class)->normalize($domain);
    }

    /**
     * Delete a domain.
     */
    public function deleteDomain(Domain $domain): bool
    {
        // Delete all DNS records for this domain
        DnsRecord::where('domain_id', $domain->domain_id)->delete();

        return $domain->delete() ?? false;
    }

    /**
     * Get DNS records for a domain.
     */
    /** @return Collection<int, DnsRecord> */
    public function getDnsRecords(string $domainId): Collection
    {
        return DnsRecord::where('domain_id', $domainId)
            ->orderBy('type')
            ->orderBy('zone')
            ->get();
    }

    public const DEFAULT_TTL = 3600;

    /**
     * Effective TTL for records in this zone. Null means the classic 3600 seconds.
     */
    public function getDefaultTtl(Domain $domain): int
    {
        return $domain->default_ttl ?? self::DEFAULT_TTL;
    }

    /**
     * Pick the TTL for a new or updated record. An empty override uses the
     * zone default, which itself falls back to the classic 3600 seconds.
     */
    public function recordTtl(?int $override, ?int $zoneDefault): int
    {
        foreach ([$override, $zoneDefault] as $candidate) {
            if ($candidate !== null && $candidate >= 60 && $candidate <= 86400) {
                return $candidate;
            }
        }

        return self::DEFAULT_TTL;
    }

    /**
     * Set or clear the zone default TTL. Pass null to use the classic default.
     */
    public function updateDefaultTtl(Domain $domain, ?int $ttl): Domain
    {
        $domain->update(['default_ttl' => $ttl]);

        return $domain->fresh() ?? $domain;
    }

    public const SOA_REFRESH = 3600;

    public const SOA_RETRY = 1800;

    public const SOA_EXPIRE = 604800;

    public const SOA_MINIMUM = 86400;

    /**
     * Effective SOA values for this zone. Null fields fall back to the classic values.
     *
     * @return array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}
     */
    public function soaSettings(Domain $domain): array
    {
        return [
            'primary_ns' => $domain->soa_primary_ns ?: 'ns1.'.$domain->domain.'.',
            'hostmaster' => $domain->soa_hostmaster ?: 'hostmaster@'.$domain->domain,
            'refresh' => $domain->soa_refresh ?? self::SOA_REFRESH,
            'retry' => $domain->soa_retry ?? self::SOA_RETRY,
            'expire' => $domain->soa_expire ?? self::SOA_EXPIRE,
            'minimum' => $domain->soa_minimum ?? self::SOA_MINIMUM,
        ];
    }

    /**
     * Set or clear the SOA settings for a zone.
     *
     * @param  array{primary_ns: ?string, hostmaster: ?string, refresh: ?int, retry: ?int, expire: ?int, minimum: ?int}  $settings
     */
    public function updateSoaSettings(Domain $domain, array $settings): Domain
    {
        $domain->update([
            'soa_primary_ns' => $settings['primary_ns'] ?: null,
            'soa_hostmaster' => $settings['hostmaster'] ?: null,
            'soa_refresh' => $settings['refresh'] ?: null,
            'soa_retry' => $settings['retry'] ?: null,
            'soa_expire' => $settings['expire'] ?: null,
            'soa_minimum' => $settings['minimum'] ?: null,
        ]);

        return $domain->fresh() ?? $domain;
    }

    /**
     * Get domain statistics.
     */
    /** @return array<string, mixed> */
    public function getDomainStats(Domain $domain): array
    {
        return [
            'dns_records_count' => $domain->dnsRecords->count(),
            'site_name' => $domain->site->domain ?? 'N/A',
            'server_name' => $domain->server->name ?? 'N/A',
            'server_ip' => $domain->server->ip ?? 'N/A',
        ];
    }

    /**
     * Expiry status for one domain, or null when no date is set.
     *
     * @return array{domain_id: string, domain: string, expires_at: string, days_remaining: int, is_expired: bool}|null
     */
    public function getExpiryStatus(Domain $domain): ?array
    {
        if (! $domain->expires_at) {
            return null;
        }

        $expiresAt = $domain->expires_at->copy()->startOfDay();
        $daysRemaining = (int) now()->startOfDay()->diffInDays($expiresAt, false);

        return [
            'domain_id' => $domain->domain_id,
            'domain' => $domain->domain,
            'expires_at' => $expiresAt->toDateString(),
            'days_remaining' => $daysRemaining,
            'is_expired' => $daysRemaining < 0,
        ];
    }

    /**
     * Domains that expired or expire within the given number of days.
     *
     * @return array<int, array{domain_id: string, domain: string, expires_at: string, days_remaining: int, is_expired: bool}>
     */
    public function getExpiringDomains(int $withinDays = 30): array
    {
        $deadline = now()->addDays($withinDays)->endOfDay();

        return Domain::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $deadline)
            ->orderBy('expires_at')
            ->limit(20)
            ->get()
            ->map(fn (Domain $domain): ?array => $this->getExpiryStatus($domain))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Check if domain exists on server.
     */
    public function domainExistsOnServer(string $domain, string $serverId, ?string $excludeDomainId = null): bool
    {
        $query = Domain::where('domain', $domain)
            ->where('server_id', $serverId);

        if ($excludeDomainId) {
            $query->where('domain_id', '!=', $excludeDomainId);
        }

        return $query->exists();
    }
}
