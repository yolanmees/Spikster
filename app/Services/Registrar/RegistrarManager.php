<?php

namespace App\Services\Registrar;

use InvalidArgumentException;

class RegistrarManager
{
    /**
     * Keys of the providers listed in config/registrars.php.
     *
     * @return array<int, string>
     */
    public function names(): array
    {
        $providers = config('registrars.providers', []);

        return is_array($providers) ? array_map('strval', array_keys($providers)) : [];
    }

    public function defaultName(): string
    {
        return (string) config('registrars.default', 'transip');
    }

    public function has(string $name): bool
    {
        return in_array($name, $this->names(), true);
    }

    /**
     * Build the requested provider. The default from config is used when no
     * name is given.
     */
    public function provider(?string $name = null): RegistrarProvider
    {
        $name = $name ?: $this->defaultName();
        $settings = config('registrars.providers.'.$name);

        if (! is_array($settings)) {
            throw new InvalidArgumentException('Unknown registrar. Choose one of: '.implode(', ', $this->names()));
        }

        $driver = (string) ($settings['driver'] ?? $name);
        $login = (string) ($settings['login'] ?? '');
        $key = (string) ($settings['private_key'] ?? '');
        $url = $settings['base_url'] ?? null;

        return match ($driver) {
            'transip' => app()->make(TransIpRegistrar::class, [
                'login' => $login,
                'privateKey' => $key,
                'baseUrl' => is_string($url) ? $url : null,
            ]),
            default => throw new InvalidArgumentException('Unsupported registrar driver: '.$driver),
        };
    }
}
