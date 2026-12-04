<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * Builds the BIND key and zone snippets needed to send a zone to secondary
 * name servers with TSIG. The generated files are written to disk so the
 * panel can show the same config again, but named.conf is never changed
 * automatically. An admin applies the snippets on the master and the
 * secondary servers.
 */
class DnsSecondaryService
{
    private const MAX_SECONDARIES = 13;

    private const ZONE_PATTERN = '/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*$/';

    public function __construct(
        private readonly string $keyDirectory = '/etc/bind/keys',
        private readonly string $zoneDirectory = '/etc/bind/zones'
    ) {}

    /**
     * @param  array<int, string>  $secondaries
     * @return array{zone: string, key_name: string, secret: string, secondaries: array<int, string>, primary_ip: string, master_config: string, secondary_config: string}
     */
    public function configure(string $zone, array $secondaries, string $primaryIp): array
    {
        $zone = $this->validateZone($zone);
        $secondaries = $this->validateSecondaries($secondaries);
        $primaryIp = $this->validateAddress($primaryIp, 'Primary server');

        $this->ensureDirectory($this->keyDirectory);
        $this->ensureDirectory($this->zoneDirectory);

        $keyName = $this->keyName($zone);
        $secret = $this->secret($keyName);
        $keyBlock = $this->keyBlock($keyName, $secret);

        $result = [
            'zone' => $zone,
            'key_name' => $keyName,
            'secret' => $secret,
            'secondaries' => $secondaries,
            'primary_ip' => $primaryIp,
            'master_config' => $keyBlock.$this->masterZoneBlock($zone, $keyName, $secondaries),
            'secondary_config' => $keyBlock.$this->secondaryZoneBlock($zone, $keyName, $primaryIp),
        ];

        $this->writePrivate($this->keyPath($keyName), $keyBlock);
        $this->writePrivate($this->statePath($zone), json_encode($result, JSON_PRETTY_PRINT) ?: '{}');
        file_put_contents($this->masterConfigPath($zone), $result['master_config']);

        return $result;
    }

    /**
     * Return the saved configuration for a zone, or null when it was never set up.
     *
     * @return array<string, mixed>|null
     */
    public function status(string $zone): ?array
    {
        if (! preg_match(self::ZONE_PATTERN, $zone)) {
            return null;
        }

        $path = $this->statePath(strtolower($zone));

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    public function validateZone(string $zone): string
    {
        $zone = strtolower(trim($zone));

        if (! preg_match(self::ZONE_PATTERN, $zone)) {
            throw new InvalidArgumentException('Invalid zone name.');
        }

        return $zone;
    }

    /**
     * @param  array<int, string>  $secondaries
     * @return array<int, string>
     */
    public function validateSecondaries(array $secondaries): array
    {
        $hosts = [];

        foreach ($secondaries as $secondary) {
            $value = trim((string) $secondary);

            if ($value === '') {
                continue;
            }

            $hosts[] = $this->validateAddress($value, 'Secondary server');
        }

        $hosts = array_values(array_unique($hosts));

        if (count($hosts) === 0) {
            throw new InvalidArgumentException('Add at least one secondary server.');
        }

        if (count($hosts) > self::MAX_SECONDARIES) {
            throw new InvalidArgumentException('At most '.self::MAX_SECONDARIES.' secondary servers are allowed.');
        }

        return $hosts;
    }

    public function keyName(string $zone): string
    {
        return 'tsig-'.str_replace('.', '-', $this->validateZone($zone));
    }

    private function validateAddress(string $value, string $label): string
    {
        $value = trim($value);

        if (filter_var($value, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException($label.' must be an IP address.');
        }

        return $value;
    }

    private function keyBlock(string $keyName, string $secret): string
    {
        return 'key "'.$keyName.'" {'.PHP_EOL.
            '    algorithm hmac-sha256;'.PHP_EOL.
            '    secret "'.$secret.'";'.PHP_EOL.
            '};'.PHP_EOL.PHP_EOL;
    }

    /**
     * @param  array<int, string>  $secondaries
     */
    private function masterZoneBlock(string $zone, string $keyName, array $secondaries): string
    {
        $block = 'zone "'.$zone.'" {'.PHP_EOL.
            '    type master;'.PHP_EOL.
            '    file "'.$this->zoneDirectory.'/'.$zone.'";'.PHP_EOL.
            '    allow-transfer { key "'.$keyName.'"; };'.PHP_EOL.
            '    also-notify {'.PHP_EOL;

        foreach ($secondaries as $secondary) {
            $block .= '        '.$secondary.' key "'.$keyName.'";'.PHP_EOL;
        }

        return $block.'    };'.PHP_EOL.
            '    notify yes;'.PHP_EOL.
            '};'.PHP_EOL;
    }

    private function secondaryZoneBlock(string $zone, string $keyName, string $primaryIp): string
    {
        return 'server '.$primaryIp.' { keys "'.$keyName.'"; };'.PHP_EOL.PHP_EOL.
            'zone "'.$zone.'" {'.PHP_EOL.
            '    type slave;'.PHP_EOL.
            '    file "'.$this->zoneDirectory.'/'.$zone.'";'.PHP_EOL.
            '    masters { '.$primaryIp.'; };'.PHP_EOL.
            '};'.PHP_EOL;
    }

    private function secret(string $keyName): string
    {
        $path = $this->keyPath($keyName);

        if (is_file($path)) {
            $contents = (string) file_get_contents($path);

            if (preg_match('/secret\s+"([A-Za-z0-9+\/=]+)"/', $contents, $matches) === 1) {
                return $matches[1];
            }
        }

        $secret = base64_encode(random_bytes(32));
        $this->writePrivate($path, $this->keyBlock($keyName, $secret));

        return $secret;
    }

    private function ensureDirectory(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if (! mkdir($path, 0750, true) && ! is_dir($path)) {
            throw new RuntimeException('Could not create directory '.$path);
        }
    }

    private function writePrivate(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException('Could not write '.$path);
        }

        chmod($path, 0600);
    }

    private function keyPath(string $keyName): string
    {
        return $this->keyDirectory.'/'.$keyName.'.key';
    }

    private function statePath(string $zone): string
    {
        return $this->keyDirectory.'/dns-secondary-'.$zone.'.json';
    }

    private function masterConfigPath(string $zone): string
    {
        return $this->zoneDirectory.'/'.$zone.'.secondary.conf';
    }
}
