<?php

namespace App\Services;

use App\Models\Domain;

/**
 * Builds a BIND zone file from the records stored for a domain.
 *
 * Both the panel download and the API use this service so they always export
 * the same TTL, SOA settings and records.
 */
class ZoneExportService
{
    public function __construct(
        protected DomainService $domains,
        protected DnsService $dns
    ) {}

    public function zone(Domain $domain): string
    {
        $records = $this->domains->getDnsRecords($domain->domain_id)
            ->map(fn ($record): array => [
                'name' => (string) $record->zone,
                'ttl' => $record->ttl === null ? null : (int) $record->ttl,
                'type' => strtoupper((string) $record->type),
                'value' => (string) $record->value,
                'priority' => $record->priority === null ? null : (int) $record->priority,
            ])->all();

        return $this->dns->exportZone(
            $domain->domain,
            $records,
            $this->domains->getDefaultTtl($domain),
            $this->domains->soaSettings($domain)
        );
    }

    public function filename(Domain $domain): string
    {
        return $domain->domain.'.zone';
    }
}
