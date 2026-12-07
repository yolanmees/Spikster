<?php

namespace App\Services\Registrar;

interface RegistrarProvider
{
    /**
     * Short key used in the panel and the API.
     */
    public function name(): string;

    /**
     * False when the API credentials are missing.
     */
    public function isConfigured(): bool;

    /**
     * Place a register order.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function register(string $domain, array $options = []): array;

    /**
     * Place a transfer order with the code from the current registrar.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function transfer(string $domain, string $authCode, array $options = []): array;

    /**
     * Replace the nameserver set at the registrar.
     *
     * @param  array<int, string>  $nameservers
     * @return array<string, mixed>
     */
    public function setNameservers(string $domain, array $nameservers): array;

    /**
     * Replace the glue records for the domain itself.
     *
     * @param  array<mixed, mixed>  $records  Host name to IPv4 or IPv6 address
     * @return array<string, mixed>
     */
    public function setGlueRecords(string $domain, array $records): array;
}
