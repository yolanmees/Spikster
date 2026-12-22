<?php

namespace App\Services;

class DnsService
{
    public function __construct(private readonly string $zoneDirectory = '/etc/bind/zones') {}

    /** @param list<string> $nameservers
     * @param array<string, mixed> $soa */
    public function addZone(
        string $zone,
        string $email,
        array $nameservers,
        array $soa = []
    ): string {
        if (! $zone || ! $email || ! $nameservers) {
            throw new \Exception('Missing required parameter: zone, email or nameservers');
        }
        // Strict zone validation before any file or exec operation
        $this->validateZoneName($zone);
        $zone = strtolower(trim($zone));
        $zone = htmlspecialchars($zone, ENT_QUOTES, 'utf-8');
        $email = htmlspecialchars($email, ENT_QUOTES, 'utf-8');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = str_replace('@', '.', $email);
        } else {
            return (string) json_encode(['code' => 1, 'message' => 'Error: Invalid email address.']);
        }
        foreach ($nameservers as $key => $value) {
            $nameservers[$key] = htmlspecialchars($value, ENT_QUOTES, 'utf-8');
        }

        $zoneFile = $this->zonePath($zone);
        $template = '$TTL    86400'.PHP_EOL.$this->soaBlock([
            'primary_ns' => $soa['primary_ns'] ?? $nameservers[0],
            'hostmaster' => $soa['hostmaster'] ?? $email,
            'refresh' => (int) ($soa['refresh'] ?? DomainService::SOA_REFRESH),
            'retry' => (int) ($soa['retry'] ?? DomainService::SOA_RETRY),
            'expire' => (int) ($soa['expire'] ?? DomainService::SOA_EXPIRE),
            'minimum' => (int) ($soa['minimum'] ?? DomainService::SOA_MINIMUM),
        ], (string) time()).PHP_EOL;
        $validNameservers = [];
        foreach ($nameservers as $i => $nameserver) {
            if (filter_var($nameserver, FILTER_VALIDATE_DOMAIN)) {
                $validNameservers[] = $nameserver;
            }
        }

        if (count($validNameservers) < 2 || count($validNameservers) > 13) {
            return (string) json_encode(['code' => 1, 'message' => 'Error: At least 2 and at most 13 valid nameservers are required.']);
        }

        foreach ($validNameservers as $i => $nameserver) {
            if (strpos($nameserver, $zone) !== false) {
                $template .= '@        IN      NS      ns'.($i + 1).'.'.$zone.'.'.PHP_EOL;
                $template .= 'ns'.($i + 1).'     IN      A       '.$nameserver.PHP_EOL;
            } else {
                $template .= '@        IN      NS       '.$nameserver.'.'.PHP_EOL;
            }
        }
        if (file_exists($zoneFile)) {
            return (string) json_encode(['code' => 1, 'message' => "Error: Zone $zone already exists."]);
        }

        try {
            if (preg_match('/[^a-zA-Z0-9\.\-_]/', basename($zoneFile))) {
                throw new \Exception('Invalid file name.');
            }
            $template = strip_tags($template);
            file_put_contents($zoneFile, $template);
        } catch (\Exception $e) {
            return (string) json_encode(['code' => 1, 'message' => $e->getMessage()]);
        }

        $zoneConfig = 'zone "'.$zone.'" {
            type master;
            file "'.$zoneFile.'";
        };
        ';
        exec('rndc addzone '.escapeshellarg($zone).' '.escapeshellarg($zoneConfig), $output, $return_var);
        if ($return_var != 0) {
            return (string) json_encode(['code' => 1, 'message' => "Error: Failed to add zone $zone. Error: ".implode("\n", $output)]);
        }
        exec('rndc reload');

        return (string) json_encode(['code' => 0, 'message' => "Zone $zone created successfully."]);
    }

    public function deleteZone(string $zone): string
    {
        if (! $zone) {
            throw new \Exception('Missing required parameter: zone');
        }
        $zone = htmlspecialchars($zone, ENT_QUOTES, 'utf-8');

        $zoneFile = $this->zonePath($zone);

        if (file_exists($zoneFile)) {
            unlink($zoneFile);
        }

        exec('rndc delzone '.escapeshellarg($zone), $output, $return_var);
        if ($return_var != 0) {
            return (string) json_encode(['code' => 1, 'message' => "Error: Failed to delete zone $zone. Error: ".implode("\n", $output)]);
        }

        exec('rndc reload');

        return (string) json_encode(['code' => 0, 'message' => "Zone $zone deleted successfully."]);
    }

    public const ALLOWED_RECORD_TYPES = [
        'A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SOA', 'SRV', 'CAA', 'PTR', 'CERT', 'SSHFP', 'TLSA',
        'HTTPS', 'SVCB', 'DS',
    ];

    public function addRecord(
        string $zone,
        string $record,
        string $type,
        string $value,
        int $ttl = 3600
    ): string {
        if (! $zone || ! $record || ! $type || ! $value) {
            throw new \Exception('Missing required parameter: zone, record, type or value');
        }
        $type = strtoupper($type);
        if (! in_array($type, self::ALLOWED_RECORD_TYPES, true)) {
            throw new \Exception("Unsupported DNS record type: {$type}");
        }
        $this->validateRecordValue($type, $value);
        $zone = htmlspecialchars($zone, ENT_QUOTES, 'utf-8');
        $record = htmlspecialchars($record, ENT_QUOTES, 'utf-8');
        $type = htmlspecialchars($type, ENT_QUOTES, 'utf-8');
        $value = htmlspecialchars($value, ENT_QUOTES, 'utf-8');

        $zoneFile = $this->zonePath($zone);

        if (! file_exists($zoneFile)) {
            throw new \Exception('Zone file not found.');
        }

        $zoneContents = (string) file_get_contents($zoneFile);
        if (strpos($zoneContents, "$record\tIN\t$type\t$value") !== false) {
            throw new \Exception('Record already exists.');
        }

        $newRecord = "$record\t$ttl\tIN\t$type\t$value\n";
        $zoneContents = rtrim($zoneContents).PHP_EOL.$newRecord;
        $zoneContents = $this->bumpSerial($zoneContents);
        file_put_contents($zoneFile, $zoneContents);

        exec('rndc reload');

        return (string) json_encode(['code' => 0, 'message' => "Record $record for $zone created successfully."]);
    }

    public function deleteRecord(
        string $zone,
        string $record,
        string $type,
        string $value
    ): string {
        if (! $zone || ! $record || ! $type || ! $value) {
            throw new \Exception('Missing required parameter: zone, record, type or value');
        }
        $type = strtoupper($type);
        if (! in_array($type, self::ALLOWED_RECORD_TYPES, true)) {
            throw new \Exception("Unsupported DNS record type: {$type}");
        }
        $zone = htmlspecialchars($zone, ENT_QUOTES, 'utf-8');
        $record = htmlspecialchars($record, ENT_QUOTES, 'utf-8');
        $type = htmlspecialchars($type, ENT_QUOTES, 'utf-8');
        $value = htmlspecialchars($value, ENT_QUOTES, 'utf-8');

        $zoneFile = $this->zonePath($zone);

        if (! file_exists($zoneFile)) {
            throw new \Exception('Zone file not found.');
        }

        $zoneContents = (string) file_get_contents($zoneFile);

        // Match record lines regardless of optional TTL field
        $pattern = '/^'.preg_quote($record, '/').'\s+\S*\s*IN\s+'.preg_quote($type, '/').'\s+'.preg_quote($value, '/').'\s*$/m';
        if (! preg_match($pattern, $zoneContents)) {
            throw new \Exception('Record not found.');
        }

        $zoneContents = preg_replace($pattern, '', $zoneContents);
        $zoneContents = $this->bumpSerial((string) $zoneContents);
        file_put_contents($zoneFile, $zoneContents);

        exec('rndc reload');

        return (string) json_encode(['code' => 0, 'message' => "Record $record for $zone deleted successfully."]);
    }

    /**
     * Enable DNSSEC for a zone by generating and signing with dnssec-keygen.
     */
    public function enableDnssec(string $zone): string
    {
        if (! preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*$/', $zone)) {
            throw new \Exception('Invalid zone name.');
        }

        $keyDir = '/etc/bind/keys';
        if (! is_dir($keyDir)) {
            mkdir($keyDir, 0755, true);
        }

        // Generate ZSK (Zone Signing Key)
        $zskCmd = sprintf('dnssec-keygen -a NSEC3RSASHA1 -b 2048 -n ZONE %s', escapeshellarg($zone));
        exec("cd {$keyDir} && {$zskCmd} 2>&1", $zskOut, $zskCode);

        if ($zskCode !== 0) {
            throw new \Exception('ZSK generation failed: '.implode("\n", $zskOut));
        }

        // Generate KSK (Key Signing Key)
        $kskCmd = sprintf('dnssec-keygen -f KSK -a NSEC3RSASHA1 -b 4096 -n ZONE %s', escapeshellarg($zone));
        exec("cd {$keyDir} && {$kskCmd} 2>&1", $kskOut, $kskCode);

        if ($kskCode !== 0) {
            throw new \Exception('KSK generation failed: '.implode("\n", $kskOut));
        }

        // Sign the zone
        $zoneFile = $this->zonePath($zone);
        $signedFile = $zoneFile.'.signed';
        $signCmd = sprintf('dnssec-signzone -A -o %s -t %s -k %s/K*.key %s',
            escapeshellarg($zone), escapeshellarg($keyDir), escapeshellarg($keyDir), escapeshellarg($zoneFile));
        exec("cd {$keyDir} && {$signCmd} 2>&1", $signOut, $signCode);

        if ($signCode !== 0) {
            throw new \Exception('Zone signing failed: '.implode("\n", $signOut));
        }

        // Update named.conf to use signed zone
        $conf = (string) file_get_contents('/etc/bind/named.conf.local');
        $conf = str_replace(
            "file \"/etc/bind/zones/{$zone}\";",
            "file \"/etc/bind/zones/{$zone}.signed\";\n\tdnssec-enable yes;\n\tdnssec-validation yes;",
            $conf
        );
        file_put_contents('/etc/bind/named.conf.local', $conf);

        exec('rndc reload 2>&1', $reloadOut, $reloadCode);

        return (string) json_encode(['code' => 0, 'message' => "DNSSEC enabled for zone {$zone}. DS records must be added to the parent zone."]);
    }

    /**
     * Get DNSSEC DS records for a zone.
     */
    /** @return list<array<string, mixed>> */
    public function getDsRecords(string $zone): array
    {
        $keyDir = '/etc/bind/keys';
        $files = glob("{$keyDir}/K{$zone}*.key");

        if (empty($files)) {
            return [];
        }

        $dsRecords = [];
        foreach ($files as $keyFile) {
            $output = [];
            exec("dnssec-dsfromkey {$keyFile} 2>/dev/null", $output);
            foreach ($output as $line) {
                $parts = preg_split('/\s+/', $line);
                if (count((array) $parts) >= 4) {
                    $dsRecords[] = [
                        'key_tag' => $parts[1] ?? '',
                        'algorithm' => $parts[2] ?? '',
                        'digest_type' => $parts[3] ?? '',
                        'digest' => $parts[4] ?? '',
                        'record' => $line,
                    ];
                }
            }
        }

        return $dsRecords;
    }

    /**
     * Check DNS propagation by querying multiple public resolvers.
     * Returns the records found and which resolvers returned them.
     */
    /** @return array<string, mixed> */
    public function checkPropagation(string $domain, string $type = 'A'): array
    {
        $resolvers = ['8.8.8.8', '1.1.1.1', '9.9.9.9'];
        $results = [];

        foreach ($resolvers as $resolver) {
            $output = [];
            $returnVar = 0;
            exec("dig @{$resolver} ".escapeshellarg($domain).' '.escapeshellarg($type).' +short 2>/dev/null', $output, $returnVar);
            $results[$resolver] = [
                'resolver' => $resolver,
                'records' => $returnVar === 0 ? array_filter($output) : [],
                'reachable' => $returnVar === 0,
            ];
        }

        return [
            'domain' => $domain,
            'type' => $type,
            'resolvers' => $results,
            'propagated' => count(array_unique(
                array_map(fn ($r) => implode(',', $r['records']), $results)
            )) === 1 && ! empty($results[array_key_first($results)]['records']),
        ];
    }

    /**
     * Parse a BIND zone file into a default TTL, SOA settings and plain records.
     * Multi line SOA blocks are joined. Directives and uncommon record forms are
     * reported as errors so an import never silently drops zone data.
     *
     * @return array{default_ttl: ?int, soa: ?array<string, int|string>, records: array<int, array{name: string, ttl: ?int, type: string, value: string, priority: ?int}>}
     */
    public function parseZoneFile(string $contents): array
    {
        $contents = preg_replace('/\r\n?/', "\n", $contents) ?? '';
        $lines = explode("\n", $contents);
        $defaultTtl = null;
        $soa = null;
        $records = [];
        $soaLines = null;

        foreach ($lines as $number => $line) {
            $line = trim($this->stripZoneComment($line));
            if ($line === '') {
                continue;
            }

            if ($soaLines !== null) {
                $soaLines[] = $line;
                if (str_contains($line, ')')) {
                    $soa = $this->parseSoaBlock($soaLines, $number + 1);
                    $soaLines = null;

                    continue;
                }

                continue;
            }

            if (preg_match('/^\$(TTL|ORIGIN|INCLUDE|GENERATE)\b/i', $line, $match)) {
                $directive = strtoupper($match[1]);
                if ($directive !== 'TTL') {
                    throw new \Exception('Line '.($number + 1).": {$match[1]} directives cannot be imported.");
                }
                $parts = preg_split('/\s+/', $line) ?: [];
                if (! isset($parts[1]) || ! ctype_digit($parts[1])) {
                    throw new \Exception('Line '.($number + 1).': invalid TTL directive.');
                }
                $defaultTtl = $this->validTtl((int) $parts[1], $number + 1);

                continue;
            }

            $parts = preg_split('/\s+/', $line) ?: [];
            if (count($parts) < 3) {
                throw new \Exception('Line '.($number + 1).': record needs a name, type and value.');
            }

            $name = array_shift($parts);
            if (! preg_match('/^[^\[\];]+$/', $name)) {
                throw new \Exception('Line '.($number + 1).': bracketed owner names cannot be imported.');
            }
            $name = rtrim($name, '.');
            if ($name === '') {
                $name = '@';
            }

            $ttl = null;
            /** @var list<string> $fields */
            $fields = $parts;
            if (ctype_digit($fields[0])) {
                $ttl = $this->validTtl((int) array_shift($fields), $number + 1);
            }
            if ($fields !== [] && strtoupper($fields[0]) === 'IN') {
                array_shift($fields);
            }
            $parts = $fields;
            if ($parts === []) {
                throw new \Exception('Line '.($number + 1).': record has no type.');
            }

            $type = strtoupper(array_shift($parts));
            if ($type === 'SOA') {
                if ($parts === []) {
                    throw new \Exception('Line '.($number + 1).': SOA record has no data.');
                }
                if (str_contains($line, ')')) {
                    $soa = $this->parseSoaBlock($parts, $number + 1);
                } else {
                    $soaLines = $parts;
                }

                continue;
            }

            if ($parts === []) {
                throw new \Exception('Line '.($number + 1).': record has no value.');
            }

            $priority = null;
            if (in_array($type, ['MX', 'SRV'], true) && ctype_digit($parts[0])) {
                $priority = (int) array_shift($parts);
                if ($priority > 65535) {
                    throw new \Exception('Line '.($number + 1).': priority must be between 0 and 65535.');
                }
            }

            $value = implode(' ', $parts);
            if (! in_array($type, self::ALLOWED_RECORD_TYPES, true)) {
                throw new \Exception('Line '.($number + 1).": unsupported record type {$type}.");
            }
            $this->validateRecordValue($type, $value);

            $records[] = [
                'name' => $name,
                'ttl' => $ttl,
                'type' => $type,
                'value' => $value,
                'priority' => $priority,
            ];
        }

        if ($soaLines !== null) {
            throw new \Exception('SOA record is incomplete.');
        }

        return [
            'default_ttl' => $defaultTtl,
            'soa' => $soa,
            'records' => $records,
        ];
    }

    /**
     * Build a BIND zone file from stored records. The SOA block is built from
     * zone settings, so an exported zone can be imported again unchanged.
     *
     * @param  array<int, array{name: string, ttl: ?int, type: string, value: string, priority: ?int}>  $records
     * @param  array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}|null  $soa
     */
    public function exportZone(
        string $zone,
        array $records,
        ?int $defaultTtl = null,
        ?array $soa = null
    ): string {
        $this->validateZoneName($zone);
        $zone = strtolower(trim($zone));

        $ttl = $defaultTtl ?? DomainService::DEFAULT_TTL;
        if ($ttl < 60 || $ttl > 86400) {
            throw new \Exception('Default TTL must be between 60 and 86400 seconds.');
        }

        $settings = $soa ?? [
            'primary_ns' => 'ns1.'.$zone.'.',
            'hostmaster' => 'hostmaster@'.$zone,
            'refresh' => DomainService::SOA_REFRESH,
            'retry' => DomainService::SOA_RETRY,
            'expire' => DomainService::SOA_EXPIRE,
            'minimum' => DomainService::SOA_MINIMUM,
        ];
        $this->validateSoaSettings($settings);

        $lines = [
            '$TTL '.$ttl,
            $this->soaBlock($settings, date('Ymd').'01'),
        ];

        foreach ($records as $record) {
            $name = trim($record['name']);
            $type = strtoupper(trim($record['type']));
            $value = trim($record['value']);

            if ($type === 'SOA') {
                continue;
            }
            if (! in_array($type, self::ALLOWED_RECORD_TYPES, true)) {
                throw new \Exception("Unsupported DNS record type: {$type}.");
            }
            if (preg_match('/[\r\n]/', $name.$value)) {
                throw new \Exception('Record name and value must be a single line.');
            }
            if ($name === '') {
                $name = '@';
            }
            if ($name !== '@' && ! preg_match('/^[a-zA-Z0-9*]([a-zA-Z0-9*_\-]*[a-zA-Z0-9*])?(\.[a-zA-Z0-9*]([a-zA-Z0-9*_\-]*[a-zA-Z0-9*])?)*\.?$/', $name)) {
                throw new \Exception("Invalid record name: {$name}.");
            }
            if ($value === '') {
                throw new \Exception('Record value cannot be empty.');
            }

            $recordTtl = $record['ttl'] ?? $ttl;
            if ($recordTtl < 60 || $recordTtl > 2147483647) {
                throw new \Exception('Record TTL must be between 60 and 2147483647 seconds.');
            }

            $priority = '';
            if (in_array($type, ['MX', 'SRV'], true) && $record['priority'] !== null) {
                if ($record['priority'] < 0 || $record['priority'] > 65535) {
                    throw new \Exception('Record priority must be between 0 and 65535.');
                }
                $priority = $record['priority'].' ';
            }

            if ($type === 'TXT' && ! str_starts_with($value, '"')) {
                $value = '"'.str_replace('"', '\\"', $value).'"';
            }

            if ($name !== '@' && (strcasecmp($name, $zone) === 0 || str_ends_with(strtolower($name), '.'.strtolower($zone)))) {
                $name = rtrim($name, '.').'.';
            }

            $lines[] = sprintf(
                '%-8s %-6d IN     %-6s %s%s',
                $name,
                $recordTtl,
                $type,
                $priority,
                $value
            );
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    /**
     * @param  array<int, string>  $parts
     * @return array<string, int|string>
     */
    private function parseSoaBlock(array $parts, int $line): array
    {
        // The caller passes the tokens after the record type. Continuation
        // lines may still start with the owner and class, so drop them too.
        $text = implode(' ', $parts);
        if (($position = stripos($text, ' SOA ')) !== false) {
            $text = substr($text, $position + 5);
        }
        $text = str_replace(['(', ')'], ' ', $text);
        $fields = array_values(array_filter(
            preg_split('/\s+/', trim($text)) ?: [],
            fn (string $part): bool => strtoupper($part) !== 'IN'
        ));

        if (count($fields) < 2) {
            throw new \Exception("Line {$line}: SOA record needs a nameserver and hostmaster.");
        }

        $names = array_splice($fields, 0, 2);
        foreach ($names as $index => $name) {
            if (! preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*\.?$/', $name)) {
                throw new \Exception("Line {$line}: invalid SOA name.");
            }
            $names[$index] = rtrim($name, '.');
        }

        $numbers = [];
        foreach (array_slice($fields, 0, 5) as $value) {
            if (! ctype_digit($value)) {
                throw new \Exception("Line {$line}: SOA serial and timers must be numbers.");
            }
            $numbers[] = (int) $value;
        }

        return [
            'primary_ns' => $names[0],
            'hostmaster' => $names[1],
            'serial' => $numbers[0],
            'refresh' => $this->validTtl($numbers[1], $line),
            'retry' => $this->validTtl($numbers[2], $line),
            'expire' => $this->validTtl($numbers[3], $line),
            'minimum' => $this->validTtl($numbers[4], $line),
        ];
    }

    private function stripZoneComment(string $line): string
    {
        $quote = null;
        $length = strlen($line);
        for ($i = 0; $i < $length; $i++) {
            $char = $line[$i];
            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === ';') {
                return substr($line, 0, $i);
            }
        }

        return $line;
    }

    private function validTtl(int $ttl, int $line): int
    {
        if ($ttl < 60 || $ttl > 2147483647) {
            throw new \Exception("Line {$line}: TTL must be between 60 and 2147483647 seconds.");
        }

        return $ttl;
    }

    /**
     * Validate values for record types that have a fixed format.
     */
    private function validateRecordValue(string $type, string $value): void
    {
        if (in_array($type, ['HTTPS', 'SVCB'], true)) {
            $this->validateServiceBindingValue($type, $value);

            return;
        }

        if ($type === 'CAA') {
            $this->validateCaaValue($value);

            return;
        }

        if ($type === 'TLSA') {
            $this->validateTlsaValue($value);
        }

        if ($type === 'DS') {
            $this->validateDsValue($value);
        }
    }

    /**
     * Validate a DS record value (RFC 4034).
     * The value holds a key tag, algorithm, digest type and hex digest.
     */
    private function validateDsValue(string $value): void
    {
        $parts = preg_split('/\s+/', trim($value)) ?: [];
        if (count($parts) !== 4) {
            throw new \Exception('DS records need a key tag, algorithm, digest type and digest.');
        }

        if (! ctype_digit($parts[0]) || (int) $parts[0] > 65535) {
            throw new \Exception('DS key tag must be a number between 0 and 65535.');
        }

        if (! ctype_digit($parts[1]) || (int) $parts[1] > 255) {
            throw new \Exception('DS algorithm must be a number between 0 and 255.');
        }

        if (! ctype_digit($parts[2]) || ! in_array((int) $parts[2], [1, 2, 4], true)) {
            throw new \Exception('DS digest type must be 1, 2 or 4.');
        }

        if (! preg_match('/^[0-9a-fA-F]+$/', $parts[3]) || strlen($parts[3]) % 2 !== 0) {
            throw new \Exception('DS digest must be an even number of hex characters.');
        }
    }

    /**
     * Validate an HTTPS or SVCB record value (RFC 9460).
     * The value starts with a priority and a target, followed by optional service params.
     */
    private function validateServiceBindingValue(string $type, string $value): void
    {
        $parts = preg_split('/\s+/', trim($value)) ?: [];
        if (count($parts) < 2) {
            throw new \Exception("{$type} records need a priority and a target.");
        }

        $priority = $parts[0];
        if (! ctype_digit($priority) || (int) $priority > 65535) {
            throw new \Exception("{$type} priority must be a number between 0 and 65535.");
        }

        $target = rtrim($parts[1], '.');
        if ($target !== '' && ! filter_var($target, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \Exception("{$type} target must be a domain name or '.' for the zone apex.");
        }
    }

    /**
     * Validate a CAA record value (RFC 6844).
     * The value holds flags, a tag and one target without quotes or spaces.
     */
    private function validateCaaValue(string $value): void
    {
        $parts = preg_split('/\s+/', trim($value)) ?: [];
        if (count($parts) !== 3) {
            throw new \Exception('CAA records need flags, a tag and a value, for example 0 issue letsencrypt.org.');
        }

        $flags = $parts[0];
        if (! ctype_digit($flags) || (int) $flags > 255) {
            throw new \Exception('CAA flags must be a number between 0 and 255.');
        }

        $tag = strtolower($parts[1]);
        $allowedTags = ['issue', 'issuewild', 'iodef', 'contactemail', 'contactphone'];
        if (! in_array($tag, $allowedTags, true)) {
            throw new \Exception('CAA tag must be issue, issuewild, iodef, contactemail or contactphone.');
        }

        if (! preg_match('/^[a-zA-Z0-9._:\/@?&=+,\-]+$/', $parts[2])) {
            throw new \Exception('CAA value must be one token without quotes or spaces.');
        }
    }

    /**
     * Validate a TLSA record value (RFC 6698).
     * The value holds usage, selector, matching type and the certificate data as hex.
     */
    private function validateTlsaValue(string $value): void
    {
        $parts = preg_split('/\s+/', trim($value)) ?: [];
        if (count($parts) !== 4) {
            throw new \Exception('TLSA records need usage, selector, matching type and certificate data.');
        }

        $usage = $parts[0];
        if (! ctype_digit($usage) || (int) $usage > 3) {
            throw new \Exception('TLSA usage must be a number between 0 and 3.');
        }

        $selector = $parts[1];
        if (! ctype_digit($selector) || (int) $selector > 1) {
            throw new \Exception('TLSA selector must be 0 or 1.');
        }

        $matching = $parts[2];
        if (! ctype_digit($matching) || (int) $matching > 2) {
            throw new \Exception('TLSA matching type must be 0, 1 or 2.');
        }

        $data = $parts[3];
        if (! ctype_xdigit($data) || strlen($data) % 2 !== 0 || strlen($data) < 16) {
            throw new \Exception('TLSA certificate data must be a hex string of even length.');
        }

        $expectedLengths = ['1' => 64, '2' => 128];
        if (isset($expectedLengths[$matching]) && strlen($data) !== $expectedLengths[$matching]) {
            throw new \Exception("TLSA certificate data must be {$expectedLengths[$matching]} hex characters for matching type {$matching}.");
        }
    }

    /**
     * Rewrite the SOA record of an existing zone file. The serial is kept and bumped.
     *
     * @param  array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}  $settings
     */
    public function updateSoa(string $zone, array $settings): string
    {
        $this->validateZoneName($zone);
        $zone = strtolower(trim($zone));

        $this->validateSoaSettings($settings);

        $zoneFile = $this->zonePath($zone);
        if (! file_exists($zoneFile)) {
            throw new \Exception('Zone file not found.');
        }

        $lines = preg_split('/\R/', (string) file_get_contents($zoneFile));
        if ($lines === false) {
            throw new \Exception('Could not read zone file.');
        }

        $start = null;
        foreach ($lines as $index => $line) {
            if (preg_match('/^\s*@\s+IN\s+SOA\s+/i', $line)) {
                $start = $index;
                break;
            }
        }
        if ($start === null) {
            throw new \Exception('SOA record not found.');
        }

        $end = $start;
        $last = count($lines) - 1;
        while ($end < $last && ! preg_match('/\)\s*(?:;.*)?$/', $lines[$end])) {
            $end++;
        }
        if (! preg_match('/\)\s*(?:;.*)?$/', $lines[$end])) {
            throw new \Exception('SOA record is incomplete.');
        }

        $oldBlock = implode(PHP_EOL, array_slice($lines, $start, $end - $start + 1));
        $serial = date('Ymd').'01';
        if (preg_match('/(\d{10})\s*;\s*serial/i', $oldBlock, $matches)) {
            $serial = $matches[1];
        }

        $newBlock = explode(PHP_EOL, $this->soaBlock($settings, $serial));
        array_splice($lines, $start, $end - $start + 1, $newBlock);

        $contents = $this->bumpSerial(implode(PHP_EOL, $lines));
        file_put_contents($zoneFile, $contents);
        exec('rndc reload');

        return (string) json_encode(['code' => 0, 'message' => "SOA for {$zone} updated successfully."]);
    }

    private function zonePath(string $zone): string
    {
        return $this->zoneDirectory.'/'.$zone;
    }

    private function validateZoneName(string $zone): void
    {
        if (! preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*$/', $zone)) {
            throw new \Exception('Invalid zone name.');
        }
    }

    /**
     * @param  array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}  $settings
     */
    private function validateSoaSettings(array $settings): void
    {
        if (! preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*\.?$/', $settings['primary_ns'])) {
            throw new \Exception('Primary nameserver must be a domain name.');
        }

        $hostmaster = str_replace('@', '.', $settings['hostmaster']);
        if (! preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*\.?$/', rtrim($hostmaster, '.'))) {
            throw new \Exception('Hostmaster must be an email address or domain name.');
        }

        foreach (['refresh', 'retry', 'expire', 'minimum'] as $field) {
            if ($settings[$field] < 60 || $settings[$field] > 2147483647) {
                throw new \Exception("SOA {$field} must be between 60 and 2147483647 seconds.");
            }
        }
    }

    /**
     * @param  array{primary_ns: string, hostmaster: string, refresh: int, retry: int, expire: int, minimum: int}  $settings
     */
    private function soaBlock(array $settings, string $serial): string
    {
        $primary = $this->normalizeSoaName($settings['primary_ns']);
        $hostmaster = $this->normalizeSoaName(str_replace('@', '.', $settings['hostmaster']));

        return implode(PHP_EOL, [
            '@       IN      SOA     '.$primary.' '.$hostmaster.' (',
            '                                '.$serial.' ; serial',
            '                                '.$settings['refresh'].' ; refresh',
            '                                '.$settings['retry'].' ; retry',
            '                                '.$settings['expire'].' ; expire',
            '                                '.$settings['minimum'].' ) ; minimum',
        ]);
    }

    private function normalizeSoaName(string $name): string
    {
        $name = trim($name);

        return str_ends_with($name, '.') ? $name : $name.'.';
    }

    /**
     * Bump the SOA serial number in zone file contents.
     * Uses YYYYMMDDNN format: if today's date matches, increment NN; otherwise reset to YYYYMMDD01.
     */
    private function bumpSerial(string $zoneContents): string
    {
        $today = date('Ymd');

        return (string) preg_replace_callback(
            '/(\d{10})\s*(;\s*serial)/i',
            function (array $matches) use ($today): string {
                $current = $matches[1];
                $currentDate = substr($current, 0, 8);
                $currentSeq = (int) substr($current, 8, 2);

                if ($currentDate === $today) {
                    $newSerial = $today.str_pad((string) ($currentSeq + 1), 2, '0', STR_PAD_LEFT);
                } else {
                    $newSerial = $today.'01';
                }

                return $newSerial.' '.$matches[2];
            },
            $zoneContents
        );
    }
}
