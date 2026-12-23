<?php

namespace App\Services;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Models\Server;
use App\Models\Site;

class CompatibilityService
{
    /**
     * Check whether a catalog package can run on this panel and server.
     *
     * @return array{compatible: bool, checks: array<string, array{ok: bool, message: string}>}
     */
    public function check(ModuleMarketplace $package, ?Server $server = null, ?Site $site = null): array
    {
        $checks = [];

        $checks['panel_version'] = $this->checkPanelVersion($package);
        $checks['php_version'] = $this->checkPhpVersion($package);
        $checks['operating_system'] = $this->checkOperatingSystem($package);
        $checks['architecture'] = $this->checkArchitecture($package);
        $checks['extensions'] = $this->checkExtensions($package);
        $checks['database'] = $this->checkDatabase($package);
        $checks['disk_space'] = $this->checkDiskSpace($package, $site);
        $checks['memory'] = $this->checkMemory($package);
        $checks['conflicts'] = $this->checkConflicts($package, $server);

        $compatible = true;
        foreach ($checks as $check) {
            if (! $check['ok']) {
                $compatible = false;
                break;
            }
        }

        return [
            'compatible' => $compatible,
            'checks' => $checks,
        ];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkPanelVersion(ModuleMarketplace $package): array
    {
        $panelVersion = (string) config('app.version', '2.0.0');

        if ($package->isCompatible($panelVersion)) {
            return ['ok' => true, 'message' => "Panel version {$panelVersion} is supported."];
        }

        return ['ok' => false, 'message' => "Panel version {$panelVersion} is not supported."];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkPhpVersion(ModuleMarketplace $package): array
    {
        $required = $package->compatibility['php'] ?? null;

        if (! is_string($required) || $required === '') {
            return ['ok' => true, 'message' => 'No PHP version requirement.'];
        }

        if (version_compare(PHP_VERSION, $required, '>=')) {
            return ['ok' => true, 'message' => 'PHP '.PHP_VERSION." meets {$required}."];
        }

        return ['ok' => false, 'message' => 'PHP '.PHP_VERSION." is below {$required}."];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkOperatingSystem(ModuleMarketplace $package): array
    {
        $required = $package->compatibility['os'] ?? $package->compatibility['operating_system'] ?? null;

        if (! is_string($required) || $required === '') {
            return ['ok' => true, 'message' => 'No operating system requirement.'];
        }

        if (stripos(PHP_OS_FAMILY, $required) !== false || stripos($required, PHP_OS_FAMILY) !== false) {
            return ['ok' => true, 'message' => PHP_OS_FAMILY.' is supported.'];
        }

        return ['ok' => false, 'message' => PHP_OS_FAMILY." does not match {$required}."];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkArchitecture(ModuleMarketplace $package): array
    {
        $required = $package->compatibility['architecture'] ?? $package->compatibility['arch'] ?? null;

        if (! is_string($required) || $required === '') {
            return ['ok' => true, 'message' => 'No architecture requirement.'];
        }

        $architecture = php_uname('m');

        if (stripos($architecture, $required) !== false || stripos($required, $architecture) !== false) {
            return ['ok' => true, 'message' => "{$architecture} is supported."];
        }

        return ['ok' => false, 'message' => "{$architecture} does not match {$required}."];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkExtensions(ModuleMarketplace $package): array
    {
        $required = $package->compatibility['extensions'] ?? [];

        if (! is_array($required) || $required === []) {
            return ['ok' => true, 'message' => 'No PHP extension requirement.'];
        }

        $missing = [];
        foreach ($required as $extension) {
            if (! is_string($extension) || $extension === '') {
                continue;
            }

            if (! extension_loaded($extension)) {
                $missing[] = $extension;
            }
        }

        if ($missing === []) {
            return ['ok' => true, 'message' => 'All required PHP extensions are loaded.'];
        }

        return ['ok' => false, 'message' => 'Missing PHP extensions: '.implode(', ', $missing).'.'];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkDatabase(ModuleMarketplace $package): array
    {
        $required = $package->compatibility['database'] ?? null;

        if (! is_string($required) || $required === '') {
            return ['ok' => true, 'message' => 'No database requirement.'];
        }

        $current = (string) config('database.default', '');

        if (stripos($current, $required) !== false || stripos($required, $current) !== false) {
            return ['ok' => true, 'message' => "Database {$current} is supported."];
        }

        return ['ok' => false, 'message' => "Database {$current} does not match {$required}."];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkDiskSpace(ModuleMarketplace $package, ?Site $site): array
    {
        $required = $package->compatibility['disk'] ?? $package->compatibility['storage'] ?? null;

        if (! is_string($required) || $required === '') {
            return ['ok' => true, 'message' => 'No disk space requirement.'];
        }

        if (! preg_match('/^(\d+(?:\.\d+)?)\s*(kb|mb|gb|tb)?$/i', trim($required), $matches)) {
            return ['ok' => true, 'message' => 'Disk requirement is not a size.'];
        }

        $requiredBytes = $this->toBytes((float) $matches[1], strtolower($matches[2] ?? 'mb'));
        $path = $site ? '/home/'.$site->username.'/web' : '/';
        $freeBytes = @disk_free_space($path);

        if ($freeBytes === false) {
            return ['ok' => true, 'message' => 'Disk space could not be checked.'];
        }

        if ($freeBytes >= $requiredBytes) {
            return ['ok' => true, 'message' => 'Enough disk space is available.'];
        }

        return ['ok' => false, 'message' => 'Not enough disk space is available.'];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkMemory(ModuleMarketplace $package): array
    {
        $required = $package->compatibility['memory'] ?? $package->compatibility['ram'] ?? null;

        if (! is_string($required) || $required === '') {
            return ['ok' => true, 'message' => 'No memory requirement.'];
        }

        if (! preg_match('/^(\d+(?:\.\d+)?)\s*(kb|mb|gb|tb)?$/i', trim($required), $matches)) {
            return ['ok' => true, 'message' => 'Memory requirement is not a size.'];
        }

        $requiredBytes = $this->toBytes((float) $matches[1], strtolower($matches[2] ?? 'mb'));
        $limit = (string) ini_get('memory_limit');

        if ($limit === '-1') {
            return ['ok' => true, 'message' => 'PHP memory limit is unlimited.'];
        }

        $availableBytes = $this->toBytes((float) $limit, strtolower(substr($limit, -2)) === 'kb' ? 'kb' : (strtolower(substr($limit, -2)) === 'gb' ? 'gb' : 'mb'));

        // ini_get returns values such as 128M, so normalise them before comparing.
        if (preg_match('/^(\d+(?:\.\d+)?)([kmg])$/i', $limit, $limitMatches)) {
            $unit = strtolower($limitMatches[2]).'b';
            $availableBytes = $this->toBytes((float) $limitMatches[1], $unit === 'kb' ? 'kb' : ($unit === 'gb' ? 'gb' : 'mb'));
        }

        if ($availableBytes >= $requiredBytes) {
            return ['ok' => true, 'message' => 'Enough PHP memory is available.'];
        }

        return ['ok' => false, 'message' => 'Not enough PHP memory is available.'];
    }

    /** @return array{ok: bool, message: string} */
    protected function checkConflicts(ModuleMarketplace $package, ?Server $server): array
    {
        $installed = Module::query()
            ->where('is_installed', true)
            ->where('alias', $package->package_name)
            ->exists();

        if ($installed) {
            return ['ok' => false, 'message' => 'This package is already installed.'];
        }

        return ['ok' => true, 'message' => 'No installed module conflict.'];
    }

    protected function toBytes(float $value, string $unit): int
    {
        return (int) round(match ($unit) {
            'kb' => $value * 1024,
            'mb' => $value * 1024 * 1024,
            'gb' => $value * 1024 * 1024 * 1024,
            'tb' => $value * 1024 * 1024 * 1024 * 1024,
            default => $value,
        });
    }
}
