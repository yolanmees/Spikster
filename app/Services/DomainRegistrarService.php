<?php

namespace App\Services;

use App\Services\Registrar\RegistrarManager;
use InvalidArgumentException;
use RuntimeException;

/**
 * Keeps registrar orders away from the controllers. The name check is shared
 * with the availability check, so punycode and local names follow one rule.
 */
class DomainRegistrarService
{
    public function __construct(
        protected RegistrarManager $registrars,
        protected DomainAvailabilityService $availability
    ) {}

    /**
     * Providers available to the panel and the API.
     *
     * @return array<int, array<string, mixed>>
     */
    public function providers(): array
    {
        return array_map(fn (string $name): array => [
            'name' => $name,
            'configured' => $this->registrars->provider($name)->isConfigured(),
        ], $this->registrars->names());
    }

    /**
     * Place a register order. Nothing is sent until the caller confirms.
     *
     * @param  array<int, string>  $nameservers
     * @return array<string, mixed>
     */
    public function register(string $domain, ?string $provider, array $nameservers, bool $confirmed): array
    {
        $name = $this->availability->normalize($domain);
        $this->assertConfirmed($confirmed);

        $service = $this->registrars->provider($provider);
        $this->assertConfigured($service->isConfigured());

        $result = $service->register($name, ['nameservers' => $nameservers]);
        AuditService::log('domain_register', null, 'Registered '.$name.' at '.$service->name(), [], $result);

        return $result;
    }

    /**
     * Place a transfer order with the code from the current registrar.
     *
     * @param  array<int, string>  $nameservers
     * @return array<string, mixed>
     */
    public function transfer(string $domain, string $authCode, ?string $provider, array $nameservers, bool $confirmed): array
    {
        $name = $this->availability->normalize($domain);
        $code = trim($authCode);

        if ($code === '') {
            throw new InvalidArgumentException('Enter the transfer code from the current registrar.');
        }

        $this->assertConfirmed($confirmed);

        $service = $this->registrars->provider($provider);
        $this->assertConfigured($service->isConfigured());

        $result = $service->transfer($name, $code, ['nameservers' => $nameservers]);
        AuditService::log('domain_transfer', null, 'Started transfer of '.$name.' at '.$service->name(), [], $result);

        return $result;
    }

    /**
     * Replace the nameserver set at the registrar. Nameservers are host names,
     * so Unicode names are converted to punycode first.
     *
     * @param  array<int, mixed>  $nameservers
     * @return array<string, mixed>
     */
    public function setNameservers(string $domain, ?string $provider, array $nameservers, bool $confirmed): array
    {
        $name = $this->availability->normalize($domain);
        $this->assertConfirmed($confirmed);

        $hosts = [];
        foreach ($nameservers as $host) {
            if (! is_string($host)) {
                throw new InvalidArgumentException('Enter nameservers as a list of host names.');
            }

            $host = trim($host);
            if ($host === '') {
                continue;
            }

            $hosts[] = app(DomainNameService::class)->normalize($host);
        }

        if ($hosts === []) {
            throw new InvalidArgumentException('Enter at least one nameserver.');
        }

        $service = $this->registrars->provider($provider);
        $this->assertConfigured($service->isConfigured());

        $result = $service->setNameservers($name, $hosts);
        AuditService::log('domain_nameservers', null, 'Updated nameservers of '.$name.' at '.$service->name(), [], $result);

        return $result;
    }

    /**
     * Replace glue records at the registrar. The host and address come from
     * the panel or the API as host to address pairs.
     *
     * @param  array<mixed, mixed>  $records
     * @return array<string, mixed>
     */
    public function setGlueRecords(string $domain, ?string $provider, array $records, bool $confirmed): array
    {
        $name = $this->availability->normalize($domain);
        $this->assertConfirmed($confirmed);

        $glue = [];
        foreach ($records as $host => $address) {
            if (! is_string($host) || $host === '') {
                throw new InvalidArgumentException('Enter a glue host name.');
            }

            $glue[app(DomainNameService::class)->normalize($host)] = is_string($address) ? trim($address) : '';
        }

        $service = $this->registrars->provider($provider);
        $this->assertConfigured($service->isConfigured());

        $result = $service->setGlueRecords($name, $glue);
        AuditService::log('domain_glue_records', null, 'Updated glue records of '.$name.' at '.$service->name(), [], $result);

        return $result;
    }

    protected function assertConfirmed(bool $confirmed): void
    {
        if (! $confirmed) {
            throw new InvalidArgumentException('Confirm the order before you contact a registrar.');
        }
    }

    protected function assertConfigured(bool $configured): void
    {
        if (! $configured) {
            throw new RuntimeException('That registrar has no API credentials configured.');
        }
    }
}
