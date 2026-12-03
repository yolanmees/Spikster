<?php

namespace App\Services;

use App\Models\DnsZoneTemplate;
use App\Models\Domain;
use InvalidArgumentException;

/**
 * Saves a zone's records as a reusable template and checks records before use.
 *
 * @phpstan-type TemplateRecord array{name: string, ttl: int|null, type: string, value: string, priority: int|null}
 */
class ZoneTemplateService
{
    public const MAX_RECORDS = 100;

    private const NAME_PATTERN = '/^[A-Za-z0-9@*_.+-]{1,255}$/';

    public function __construct(private readonly DomainService $domains) {}

    /**
     * Take a snapshot of the records and default TTL stored for a zone.
     *
     * @return array{default_ttl: int, records: list<TemplateRecord>}
     */
    public function snapshot(Domain $domain): array
    {
        $records = [];

        foreach ($this->domains->getDnsRecords($domain->domain_id) as $record) {
            $records[] = [
                'name' => (string) $record->zone,
                'ttl' => $record->ttl === null ? null : (int) $record->ttl,
                'type' => strtoupper((string) $record->type),
                'value' => (string) $record->value,
                'priority' => $record->priority === null ? null : (int) $record->priority,
            ];
        }

        return [
            'default_ttl' => $this->domains->getDefaultTtl($domain),
            'records' => self::normalize($records),
        ];
    }

    /**
     * Save or refresh a template with the current records of a zone.
     */
    public function save(Domain $domain, string $name, ?string $description = null): DnsZoneTemplate
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('A template name is required.');
        }

        $snapshot = $this->snapshot($domain);
        if ($snapshot['records'] === []) {
            throw new InvalidArgumentException('This zone has no records to save.');
        }

        $description = $description === null ? null : trim($description);

        return DnsZoneTemplate::updateOrCreate(
            ['name' => $name],
            [
                'description' => $description === '' ? null : $description,
                'records' => $snapshot['records'],
                'default_ttl' => $snapshot['default_ttl'],
            ]
        );
    }

    /**
     * Read the records of a saved template, ignoring broken stored entries.
     *
     * @return list<TemplateRecord>
     */
    public function records(DnsZoneTemplate $template): array
    {
        $stored = $template->records;

        if (! is_array($stored)) {
            throw new InvalidArgumentException('This template has no usable records.');
        }

        return self::normalize($stored);
    }

    /**
     * Check and clean records before they reach a zone file.
     *
     * @param  array<mixed>  $records
     * @return list<TemplateRecord>
     */
    public static function normalize(array $records): array
    {
        if (count($records) > self::MAX_RECORDS) {
            throw new InvalidArgumentException('A zone template can hold at most '.self::MAX_RECORDS.' records.');
        }

        $result = [];
        $seen = [];

        foreach ($records as $record) {
            if (! is_array($record)) {
                throw new InvalidArgumentException('Invalid record in zone template.');
            }

            $name = $record['name'] ?? null;
            $type = $record['type'] ?? null;
            $value = $record['value'] ?? null;
            $ttl = $record['ttl'] ?? null;
            $priority = $record['priority'] ?? null;

            if (! is_string($name) || ! preg_match(self::NAME_PATTERN, $name)) {
                throw new InvalidArgumentException('Invalid record name in zone template.');
            }
            if (! is_string($type)) {
                throw new InvalidArgumentException('Invalid record type in zone template.');
            }

            $type = strtoupper($type);
            if (! in_array($type, DnsService::ALLOWED_RECORD_TYPES, true)) {
                throw new InvalidArgumentException('Unsupported record type in zone template.');
            }
            if (! is_string($value) || $value === '' || strlen($value) > 512 || preg_match('/[\r\n;]/', $value)) {
                throw new InvalidArgumentException('Invalid record value in zone template.');
            }
            if ($ttl !== null && (! is_int($ttl) || $ttl < 60 || $ttl > 86400)) {
                throw new InvalidArgumentException('Invalid record TTL in zone template.');
            }
            if ($priority !== null && (! is_int($priority) || $priority < 0 || $priority > 65535)) {
                throw new InvalidArgumentException('Invalid record priority in zone template.');
            }

            $key = $name.'|'.$type.'|'.$value;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $result[] = [
                'name' => $name,
                'ttl' => $ttl,
                'type' => $type,
                'value' => $value,
                'priority' => $priority,
            ];
        }

        return $result;
    }
}
