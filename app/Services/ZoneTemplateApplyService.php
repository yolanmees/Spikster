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

        $conflicts = $this->conflicts($domain, $template);
        if ($conflicts !== []) {
            throw new InvalidArgumentException('DNS record conflict: '.implode(', ', $conflicts));
        }

        $createdRecords = [];

        try {
            foreach ($records as $record) {
                $dnsRecord = new DnsRecord;
                $dnsRecord->domain_id = $domain->domain_id;
                $dnsRecord->site_id = $domain->site_id;
                $dnsRecord->ttl = $this->domains->recordTtl($record['ttl'], $template->default_ttl);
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

        return [
            'applied' => count($records),
            'template' => $template->name,
        ];
    }
}
