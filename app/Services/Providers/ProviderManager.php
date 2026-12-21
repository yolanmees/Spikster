<?php

namespace App\Services\Providers;

class ProviderManager
{
    /** @var array<string, CloudProviderInterface> */
    protected array $providers = [];

    public function __construct()
    {
        $this->register('digitalocean', app(DigitalOceanProvider::class));

        if (config('providers.vultr.token')) {
            $this->register('vultr', app(VultrProvider::class));
        }
    }

    public function register(string $name, CloudProviderInterface $provider): void
    {
        $this->providers[$name] = $provider;
    }

    public function get(string $name): CloudProviderInterface
    {
        if (! isset($this->providers[$name])) {
            throw new \InvalidArgumentException("Provider '{$name}' is not registered");
        }

        return $this->providers[$name];
    }

    public function has(string $name): bool
    {
        return isset($this->providers[$name]);
    }

    /** @return array<string, CloudProviderInterface> */
    public function all(): array
    {
        return $this->providers;
    }

    /** @return array<string, string> */
    public function getAvailableProviders(): array
    {
        return array_map(fn ($p) => $p->getName(), $this->providers);
    }
}
