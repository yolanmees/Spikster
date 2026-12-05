<?php

namespace App\Services;

use App\Models\DnsRecord;
use App\Models\Domain;
use InvalidArgumentException;
use RuntimeException;

/**
 * Pushes the DNS records of one domain to Cloudflare.
 *
 * Every write is checked. Records created by this service carry a comment with
 * the panel domain id, so only those records may be removed later. A preview
 * makes no write calls.
 */
class CloudflareSyncService
{
    public const SUPPORTED_TYPES = ['A', 'AAAA', 'CNAME', 'TXT', 'MX', 'SRV', 'CAA', 'NS'];

    public function __construct(protected CloudflareService $cloudflare) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(Domain $domain): array
    {
        return $this->sync($domain, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function sync(Domain $domain, bool $preview = false): array
    {
        if (! $this->cloudflare->isConfigured()) {
            throw new RuntimeException('Cloudflare is not configured. Add a token in Settings first.');
        }

        $zoneName = strtolower(trim((string) $domain->domain));

        if (filter_var($zoneName, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException('Invalid domain name.');
        }

        $changes = [];
        $zone = $this->cloudflare->findZone($zoneName);

        if (! $zone) {
            $changes[] = $this->change('create_zone', $zoneName, 'zone', '');

            if ($preview) {
                return $this->result($zoneName, $preview, $changes);
            }

            $zone = $this->cloudflare->createZone($zoneName);

            if (! $zone || empty($zone['id'])) {
                throw new RuntimeException('Could not create the Cloudflare zone.');
            }
        }

        $zoneId = (string) $zone['id'];
        $remote = $this->remoteRecords($zoneId);
        $seen = [];
        $counts = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'kept' => 0, 'skipped' => 0];

        foreach ($domain->dnsRecords as $record) {
            $type = strtoupper(trim((string) $record->type));

            if (! in_array($type, self::SUPPORTED_TYPES, true)) {
                $counts['skipped']++;
                $changes[] = $this->change('skipped', (string) $record->zone, $type, (string) $record->value);

                continue;
            }

            $name = $this->recordName($zoneName, (string) $record->zone);
            $content = $this->recordContent($record, $type);
            $ttl = $this->ttl((int) $record->ttl);
            $comment = 'spikster:'.$domain->domain_id.':'.$record->id;
            $key = $this->key($type, $name);

            if (isset($seen[$key])) {
                $counts['skipped']++;
                $changes[] = $this->change('skipped', $name, $type, $content);

                continue;
            }

            $seen[$key] = true;
            $existing = $remote[$key] ?? null;

            if ($existing && $this->sameRecord($existing, $type, $name, $content, $ttl)) {
                $counts['kept']++;

                continue;
            }

            if ($existing) {
                $changes[] = $this->change('update', $name, $type, $content);

                if ($preview) {
                    continue;
                }

                $updated = $this->cloudflare->updateDnsRecord($zoneId, (string) $existing['id'], [
                    'type' => $type,
                    'name' => $name,
                    'content' => $content,
                    'ttl' => $ttl,
                    'comment' => $comment,
                ]);

                if (! $updated) {
                    throw new RuntimeException('Could not update '.$name.'.');
                }

                $counts['updated']++;

                continue;
            }

            $changes[] = $this->change('create', $name, $type, $content);

            if ($preview) {
                continue;
            }

            $created = $this->cloudflare->createDnsRecord($zoneId, $type, $name, $content, false, $ttl, $comment);

            if (! $created) {
                throw new RuntimeException('Could not create '.$name.'.');
            }

            $counts['created']++;
        }

        $marker = 'spikster:'.$domain->domain_id.':';

        foreach ($remote as $key => $record) {
            if (isset($seen[$key]) || ! str_starts_with((string) ($record['comment'] ?? ''), $marker)) {
                continue;
            }

            $name = (string) $record['name'];
            $changes[] = $this->change('delete', $name, (string) $record['type'], (string) $record['content']);

            if ($preview) {
                continue;
            }

            if (! $this->cloudflare->deleteDnsRecord($zoneId, (string) $record['id'])) {
                throw new RuntimeException('Could not delete '.$name.'.');
            }

            $counts['deleted']++;
        }

        return $this->result($zoneName, $preview, $changes, $counts);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function remoteRecords(string $zoneId): array
    {
        $records = [];

        foreach ($this->cloudflare->listDnsRecords($zoneId) as $record) {
            if (! is_array($record) || empty($record['id'])) {
                continue;
            }

            $type = strtoupper(trim((string) ($record['type'] ?? '')));
            $name = strtolower(rtrim(trim((string) ($record['name'] ?? '')), '.'));

            if ($type === '' || $name === '') {
                continue;
            }

            $records[$this->key($type, $name)] = $record;
        }

        return $records;
    }

    private function recordName(string $zone, string $record): string
    {
        $name = strtolower(rtrim(trim($record), '.'));

        if ($name === '' || $name === '@') {
            return $zone;
        }

        if ($name === $zone || str_ends_with($name, '.'.$zone)) {
            return $name;
        }

        return $name.'.'.$zone;
    }

    private function recordContent(DnsRecord $record, string $type): string
    {
        $value = trim((string) $record->value);
        $priority = (int) $record->priority;

        if (in_array($type, ['MX', 'SRV'], true) && $priority > 0 && ! preg_match('/^\d+\s/', $value)) {
            return $priority.' '.$value;
        }

        return $value;
    }

    private function ttl(int $ttl): int
    {
        if ($ttl <= 0) {
            return 1;
        }

        return max(60, min(86400, $ttl));
    }

    private function key(string $type, string $name): string
    {
        return $type.'|'.strtolower(rtrim($name, '.'));
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function sameRecord(array $remote, string $type, string $name, string $content, int $ttl): bool
    {
        return strtoupper((string) ($remote['type'] ?? '')) === $type
            && strtolower(rtrim((string) ($remote['name'] ?? ''), '.')) === $name
            && trim((string) ($remote['content'] ?? '')) === $content
            && (int) ($remote['ttl'] ?? 0) === $ttl;
    }

    /**
     * @return array<string, string>
     */
    private function change(string $action, string $name, string $type, string $content): array
    {
        return ['action' => $action, 'name' => $name, 'type' => $type, 'content' => $content];
    }

    /**
     * @param  list<array<string, string>>  $changes
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    private function result(
        string $zone,
        bool $preview,
        array $changes,
        array $counts = ['created' => 0, 'updated' => 0, 'deleted' => 0, 'kept' => 0, 'skipped' => 0]
    ): array {
        return array_merge([
            'zone' => $zone,
            'mode' => $preview ? 'preview' : 'live',
            'changes' => $changes,
        ], $counts);
    }
}
