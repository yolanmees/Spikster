<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\Domain;
use InvalidArgumentException;
use RuntimeException;

/**
 * Parses and imports BIND zone text into a domain.
 *
 * The panel forms and the REST API share this service, so both use the same
 * conflict checks, TTL rules, SOA settings and rollback behaviour.
 *
 * @phpstan-type ParsedRecord array{name: string, ttl: int|null, type: string, value: string, priority: int|null}
 * @phpstan-type ParsedSoa array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}
 */
class ZoneImportService
{
    public function __construct(
        private readonly DnsService $dns,
        private readonly DomainService $domains,
        private readonly DnsConflictService $conflicts
    ) {}

    /**
     * What would be imported, without writing anything.
     *
     * @return array{default_ttl: int|null, soa: ParsedSoa|null, records: list<ParsedRecord>, conflicts: list<string>}
     */
    public function preview(Domain $domain, string $zoneText): array
    {
        $parsed = $this->parse($zoneText);
        $conflicts = [];

        foreach ($parsed['records'] as $record) {
            $conflict = $this->findConflict($domain, $record['name'], $record['type'], $record['value']);
            if ($conflict !== null) {
                $conflicts[] = $record['type'].' '.$record['name'].': '.$conflict;
            }
        }

        return [
            'default_ttl' => $parsed['default_ttl'],
            'soa' => $parsed['soa'],
            'records' => $parsed['records'],
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Store the records in the database and the local zone file.
     *
     * @return array{imported: int, default_ttl: int, soa_updated: bool}
     */
    public function import(Domain $domain, string $zoneText): array
    {
        $parsed = $this->parse($zoneText);
        $createdRecords = [];

        try {
            foreach ($parsed['records'] as $record) {
                $conflict = $this->findConflict($domain, $record['name'], $record['type'], $record['value']);
                if ($conflict !== null) {
                    throw new InvalidArgumentException("Record {$record['type']} {$record['name']} conflicts: {$conflict}");
                }

                $dnsRecord = new DnsRecord;
                $dnsRecord->domain_id = $domain->domain_id;
                $dnsRecord->site_id = (string) $domain->site_id;
                $dnsRecord->ttl = $this->domains->recordTtl(
                    $record['ttl'],
                    $parsed['default_ttl'] ?? $domain->default_ttl
                );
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

            if ($parsed['soa'] !== null) {
                $settings = [
                    'primary_ns' => $parsed['soa']['primary_ns'],
                    'hostmaster' => $parsed['soa']['hostmaster'],
                    'refresh' => (int) $parsed['soa']['refresh'],
                    'retry' => (int) $parsed['soa']['retry'],
                    'expire' => (int) $parsed['soa']['expire'],
                    'minimum' => (int) $parsed['soa']['minimum'],
                ];
                $this->domains->updateSoaSettings($domain, $settings);
                $this->dns->updateSoa($domain->domain, $this->domains->soaSettings($domain->fresh() ?? $domain));
            }

            if ($parsed['default_ttl'] !== null) {
                $this->domains->updateDefaultTtl($domain, $parsed['default_ttl']);
            }
        } catch (InvalidArgumentException $e) {
            $this->rollback($domain, $createdRecords);

            throw $e;
        } catch (\Exception $e) {
            $this->rollback($domain, $createdRecords);

            throw new RuntimeException('Import failed: '.$e->getMessage(), 0, $e);
        }

        return [
            'imported' => count($createdRecords),
            'default_ttl' => $this->domains->getDefaultTtl($domain->fresh() ?? $domain),
            'soa_updated' => $parsed['soa'] !== null,
        ];
    }

    /**
     * @param  list<DnsRecord>  $createdRecords
     */
    private function rollback(Domain $domain, array $createdRecords): void
    {
        foreach ($createdRecords as $created) {
            try {
                $this->dns->deleteRecord($domain->domain, $created->zone, $created->type, $created->value);
            } catch (\Exception) {
                // Keep the database consistent even when the zone file has no copy yet.
            }
            $created->delete();
        }
    }

    /**
     * @return array{default_ttl: int|null, soa: ParsedSoa|null, records: list<ParsedRecord>}
     */
    private function parse(string $zoneText): array
    {
        try {
            $parsed = $this->dns->parseZoneFile($zoneText);
        } catch (\Exception $e) {
            throw new InvalidArgumentException($e->getMessage(), 0, $e);
        }

        $records = [];
        foreach ($parsed['records'] as $record) {
            $records[] = [
                'name' => (string) $record['name'],
                'ttl' => isset($record['ttl']) ? (int) $record['ttl'] : null,
                'type' => strtoupper($record['type']),
                'value' => (string) $record['value'],
                'priority' => isset($record['priority']) ? (int) $record['priority'] : null,
            ];
        }

        $soa = null;
        if (is_array($parsed['soa'] ?? null)) {
            $raw = $parsed['soa'];
            $soa = [
                'primary_ns' => (string) ($raw['primary_ns'] ?? ''),
                'hostmaster' => (string) ($raw['hostmaster'] ?? ''),
                'refresh' => (int) ($raw['refresh'] ?? 0),
                'retry' => (int) ($raw['retry'] ?? 0),
                'expire' => (int) ($raw['expire'] ?? 0),
                'minimum' => (int) ($raw['minimum'] ?? 0),
            ];
        }

        return [
            'default_ttl' => isset($parsed['default_ttl']) ? (int) $parsed['default_ttl'] : null,
            'soa' => $soa,
            'records' => $records,
        ];
    }

    private function findConflict(Domain $domain, string $name, string $type, string $value): ?string
    {
        $existing = $domain->dnsRecords()
            ->get(['id', 'zone', 'type', 'value'])
            ->toArray();

        return $this->conflicts->findConflict(
            $existing,
            $name,
            $type,
            $value,
            $domain->domain
        );
    }
}
