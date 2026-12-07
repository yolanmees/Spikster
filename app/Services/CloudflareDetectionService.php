<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Detects whether a domain uses Cloudflare nameservers.
 *
 * The lookup uses DNS over HTTPS so it works on hosts without a local DNS tool.
 * A failed lookup is treated as "not detected" instead of breaking the page.
 */
class CloudflareDetectionService
{
    protected string $endpoint = 'https://cloudflare-dns.com/dns-query';

    /**
     * @return array{usesCloudflare: bool, nameservers: list<string>, domain: string}
     */
    public function detect(string $domain): array
    {
        $domain = strtolower(rtrim(trim($domain), '.'));

        if ($domain === '' || filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return $this->result($domain, false, []);
        }

        /** @var array{usesCloudflare: bool, nameservers: list<string>, domain: string} $cached */
        $cached = Cache::remember('cloudflare.ns.'.$domain, 300, function () use ($domain) {
            [$usesCloudflare, $nameservers] = $this->lookup($domain);

            return $this->result($domain, $usesCloudflare, $nameservers);
        });

        return $cached;
    }

    /**
     * @return array{0: bool, 1: list<string>}
     */
    private function lookup(string $domain): array
    {
        try {
            $response = Http::withHeaders(['accept' => 'application/dns-json'])
                ->timeout(5)
                ->get($this->endpoint, ['name' => $domain, 'type' => 'NS']);
        } catch (\Throwable) {
            return [false, []];
        }

        if (! $response->successful()) {
            return [false, []];
        }

        $nameservers = [];
        foreach ($response->json('Answer', []) as $answer) {
            $name = strtolower(rtrim(trim((string) ($answer['data'] ?? '')), '.'));

            if ($name !== '' && ! in_array($name, $nameservers, true)) {
                $nameservers[] = $name;
            }
        }

        foreach ($nameservers as $name) {
            if ($this->isCloudflareNameServer($name)) {
                return [true, $nameservers];
            }
        }

        return [false, $nameservers];
    }

    private function isCloudflareNameServer(string $nameserver): bool
    {
        return $nameserver === 'ns.cloudflare.com' || str_ends_with($nameserver, '.ns.cloudflare.com');
    }

    /**
     * @param  list<string>  $nameservers
     * @return array{usesCloudflare: bool, nameservers: list<string>, domain: string}
     */
    private function result(string $domain, bool $usesCloudflare, array $nameservers): array
    {
        return [
            'usesCloudflare' => $usesCloudflare,
            'nameservers' => $nameservers,
            'domain' => $domain,
        ];
    }
}
