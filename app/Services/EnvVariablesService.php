<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Manages environment variables for a hosted site.
 *
 * Values are encrypted in the database. The daemon writes a marked block to
 * the site .env file and leaves every line it does not manage in place. The
 * database is only changed after the daemon accepted the full set.
 */
class EnvVariablesService
{
    public const MAX_VARIABLES = 100;

    public const MAX_VALUE_LENGTH = 4096;

    public function __construct(protected DaemonService $daemon) {}

    /**
     * @param  array<int, array{key: mixed, value: mixed, secret: mixed}>  $variables
     */
    public function sync(Site $site, array $variables): bool
    {
        if ($site->isPanel()) {
            throw new \RuntimeException('Cannot change environment variables for the panel site');
        }

        $variables = $this->normalize($variables);

        try {
            $payload = json_encode(array_map(static function (array $variable): array {
                return [
                    'key' => $variable['key'],
                    'value' => $variable['value'],
                ];
            }, $variables), JSON_THROW_ON_ERROR);

            $ok = $this->daemon->setEnvVariables(
                $site->username,
                (string) $site->basepath,
                $payload
            );
        } catch (\Throwable $e) {
            Log::error('EnvVariablesService: daemon call failed', [
                'site_id' => $site->site_id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $ok) {
            Log::error('EnvVariablesService: daemon rejected env change', [
                'site_id' => $site->site_id,
            ]);

            return false;
        }

        DB::transaction(function () use ($site, $variables): void {
            $site->envVariables()->delete();

            foreach ($variables as $variable) {
                $site->envVariables()->create([
                    'key' => $variable['key'],
                    'value' => $variable['value'],
                    'secret' => $variable['secret'],
                ]);
            }
        });

        AuditService::log('update', $site, 'Site environment variables saved ('.count($variables).')');

        return true;
    }

    /**
     * @param  array<int, array{key: mixed, value: mixed, secret: mixed}>  $variables
     * @return array<int, array{key: string, value: string, secret: bool}>
     */
    private function normalize(array $variables): array
    {
        if (count($variables) > self::MAX_VARIABLES) {
            throw new \InvalidArgumentException('Too many variables');
        }

        $normalized = [];
        $seen = [];

        foreach ($variables as $variable) {
            $key = trim(is_string($variable['key'] ?? null) ? $variable['key'] : '');

            if (preg_match('/^[A-Z_][A-Z0-9_]{0,127}$/D', $key) !== 1) {
                throw new \InvalidArgumentException('Invalid variable name');
            }

            if (isset($seen[$key])) {
                throw new \InvalidArgumentException('Duplicate variable name');
            }

            $seen[$key] = true;

            $value = $variable['value'] ?? null;
            if (! is_string($value)
                || strlen($value) > self::MAX_VALUE_LENGTH
                || strpbrk($value, "\n\r\0") !== false) {
                throw new \InvalidArgumentException('Invalid variable value');
            }

            $normalized[] = [
                'key' => $key,
                'value' => $value,
                'secret' => (bool) ($variable['secret'] ?? true),
            ];
        }

        return $normalized;
    }
}
