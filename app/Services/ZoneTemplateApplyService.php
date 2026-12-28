<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\DnsZoneTemplate;
use App\Models\Domain;
use InvalidArgumentException;
use RuntimeException;

/**
 * Applies a saved zone template to a domain.
 *
 * The panel form and the REST API share this service, so both use the same
 * conflict checks, TTL rules and rollback behaviour.
 */
class ZoneTemplateApplyService
{
    public function __construct(
        private readonly ZoneTemplateService $templates,
        private readonly DnsConflictService $conflicts,
        private readonly DnsService $dns,
        private readonly DomainService $domains
    ) {}

    /**
     * Conflict check without writing anything.
     *
     * @return list<string>
     */
    public function conflicts(Domain $domain, DnsZoneTemplate $template): array
    {
        $records = $this->templates->records($template);

        return $this->conflictsForRecords($domain, $records);
    }

    /**
     * Check a set of records against an existing zone without writing anything.
     *
     * @param  list<array{name: string, ttl: int|null, type: string, value: string, priority: int|null}>  $records
     * @return list<string>
     */
    public function conflictsForRecords(Domain $domain, array $records): array
    {
        $existing = $domain->dnsRecords()->get(['id', 'zone', 'type', 'value'])->toArray();
        $conflicts = [];

        foreach ($records as $record) {
            $conflict = $this->conflicts->findConflict(
                $existing,
                $record['name'],
                $record['type'],
                $record['value'],
                $domain->domain
            );
            if ($conflict) {
                $conflicts[] = $record['type'].' '.$record['name'].': '.$conflict;
            }
        }

        return $conflicts;
    }

    /**
     * Store the template records in the database and the local zone file.
     *
     * @return array{applied: int, template: string}
     */
    public function apply(Domain $domain, DnsZoneTemplate $template): array
    {
        $records = $this->templates->records($template);

        $conflicts = $this->conflictsForRecords($domain, $records);
        if ($conflicts !== []) {
            throw new InvalidArgumentException('DNS record conflict: '.implode(', ', $conflicts));
        }

        $applied = $this->applyRecords($domain, $records, $template->default_ttl);

        return [
            'applied' => $applied,
            'template' => $template->name,
        ];
    }

    /**
     * Store records in the database and the local zone file with rollback.
     *
     * @param  list<array{name: string, ttl: int|null, type: string, value: string, priority: int|null}>  $records
     */
    public function applyRecords(Domain $domain, array $records, ?int $defaultTtl): int
    {
        $createdRecords = [];

        try {
            foreach ($records as $record) {
                $dnsRecord = new DnsRecord;
                $dnsRecord->domain_id = $domain->domain_id;
                $dnsRecord->site_id = (string) $domain->site_id;
                $dnsRecord->ttl = $this->domains->recordTtl($record['ttl'], $defaultTtl);
                $dnsRecord->zone = $record['name'];
                $dnsRecord->type = $record['type'];
                $dnsRecord->value = $record['value'];
                $dnsRecord->priority = $record['priority'];
                $dnsRecord->save();
                $createdRecords[] = $dnsRecord;

                $this->dns->addRecord(
                    $domain->domain,
                    $record['name'],
                    $record['type'],
                    $record['value'],
                    $dnsRecord->ttl
                );
            }
        } catch (\Exception $e) {
            foreach ($createdRecords as $created) {
                try {
                    $this->dns->deleteRecord($domain->domain, $created->zone, $created->type, $created->value);
                } catch (\Exception) {
                    // Keep the database consistent even when the zone file has no copy yet.
                }
                $created->delete();
            }

            throw new RuntimeException('Failed to apply template: '.$e->getMessage(), 0, $e);
        }

        return count($records);
    }
}
