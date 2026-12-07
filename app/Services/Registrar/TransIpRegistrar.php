<?php

namespace App\Services\Registrar;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * TransIP is the first driver. It is a Dutch registrar with a public REST API
 * that supports register and transfer through the same /domains endpoint.
 * Authentication uses a short lived token signed with the account private key.
 */
class TransIpRegistrar implements RegistrarProvider
{
    protected string $baseUrl;

    public function __construct(
        protected string $login,
        protected string $privateKey,
        ?string $baseUrl = null
    ) {
        $this->baseUrl = rtrim($baseUrl ?: 'https://api.transip.nl/v6', '/');
    }

    public function name(): string
    {
        return 'transip';
    }

    public function isConfigured(): bool
    {
        return $this->login !== '' && $this->privateKey !== '';
    }

    public function register(string $domain, array $options = []): array
    {
        $payload = ['domainName' => $domain];
        $nameservers = $this->nameservers($options['nameservers'] ?? []);

        if ($nameservers !== []) {
            $payload['nameservers'] = $nameservers;
        }

        $this->post('/domains', $payload);

        return $this->result($domain, 'register', 'Domain order placed with TransIP.');
    }

    public function transfer(string $domain, string $authCode, array $options = []): array
    {
        $payload = ['domainName' => $domain, 'authCode' => $authCode];
        $nameservers = $this->nameservers($options['nameservers'] ?? []);

        if ($nameservers !== []) {
            $payload['nameservers'] = $nameservers;
        }

        $this->post('/domains', $payload);

        return $this->result($domain, 'transfer', 'Transfer order placed with TransIP.');
    }

    public function setNameservers(string $domain, array $nameservers): array
    {
        $hosts = $this->nameservers($nameservers);

        $this->put('/domains/'.rawurlencode($domain).'/nameservers', ['nameservers' => $hosts]);

        return $this->result($domain, 'nameservers', 'Nameservers updated at TransIP.');
    }

    public function setGlueRecords(string $domain, array $records): array
    {
        $glue = [];
        foreach ($records as $host => $address) {
            if (! is_string($host) || ! is_string($address)) {
                throw new InvalidArgumentException('Enter glue records as a host and address pair.');
            }

            $host = strtolower(trim($host));
            if (! str_ends_with($host, '.'.strtolower($domain))) {
                throw new InvalidArgumentException('A glue host must be inside your domain.');
            }

            $hosts = $this->nameservers([$host]);
            $ip = trim($address);

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $glue[] = ['hostname' => $hosts[0]['hostname'], 'ipv4' => $ip];
            } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $glue[] = ['hostname' => $hosts[0]['hostname'], 'ipv6' => $ip];
            } else {
                throw new InvalidArgumentException('Enter a valid IPv4 or IPv6 address for the glue record.');
            }
        }

        $path = '/domains/'.rawurlencode($domain).'/glue-records';

        if ($glue === []) {
            $this->delete($path);
        } else {
            $this->put($path, ['glueRecords' => $glue]);
        }

        return $this->result($domain, 'glue_records', 'Glue records updated at TransIP.');
    }

    /**
     * Turn panel nameserver strings into the objects the API expects.
     *
     * @return array<int, array<string, string>>
     */
    protected function nameservers(mixed $hosts): array
    {
        if (! is_array($hosts)) {
            throw new InvalidArgumentException('Enter nameservers as a list of host names.');
        }

        $nameservers = [];
        foreach ($hosts as $host) {
            if (! is_string($host)) {
                throw new InvalidArgumentException('Enter nameservers as a list of host names.');
            }

            $host = strtolower(trim($host));
            if ($host === '') {
                continue;
            }

            if (strlen($host) > 253 || ! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $host)) {
                throw new InvalidArgumentException('Enter a valid nameserver host name.');
            }

            $nameservers[] = ['hostname' => $host];
        }

        return $nameservers;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function post(string $path, array $payload): array
    {
        $response = Http::withToken($this->token())
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post($this->baseUrl.$path, $payload);

        if (! $response->successful()) {
            $error = $response->json('error');
            $message = is_string($error) && $error !== ''
                ? $error
                : 'The registrar request failed ('.$response->status().').';

            throw new RuntimeException($message);
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function put(string $path, array $payload): array
    {
        return $this->send('put', $path, $payload);
    }

    protected function delete(string $path): void
    {
        $this->send('delete', $path);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function send(string $method, string $path, array $payload = []): array
    {
        $request = Http::withToken($this->token())
            ->acceptJson()
            ->asJson()
            ->timeout(15);

        $response = $payload === []
            ? $request->delete($this->baseUrl.$path)
            : $request->{$method}($this->baseUrl.$path, $payload);

        if (! $response->successful()) {
            $error = $response->json('error');
            $message = is_string($error) && $error !== ''
                ? $error
                : 'The registrar request failed ('.$response->status().').';

            throw new RuntimeException($message);
        }

        return $response->json() ?? [];
    }

    protected function token(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('TransIP has no API login or private key. Add them to the environment file.');
        }

        $cacheKey = 'registrar.transip.token.'.sha1($this->login);

        return Cache::remember($cacheKey, 20 * 60, function (): string {
            $body = json_encode([
                'login' => $this->login,
                'nonce' => Str::random(16),
            ], JSON_THROW_ON_ERROR);

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Signature' => $this->sign($body),
            ])->withBody($body, 'application/json')
                ->acceptJson()
                ->timeout(10)
                ->post($this->baseUrl.'/auth');

            $token = $response->json('token');

            if (! is_string($token) || $token === '') {
                throw new RuntimeException('TransIP login failed. Check the API login and private key.');
            }

            return $token;
        });
    }

    /**
     * Sign the login body with the account key. Kept separate so tests can
     * replace signing without an openssl private key.
     */
    protected function sign(string $body): string
    {
        $signature = '';
        if (! @openssl_sign($body, $signature, $this->privateKey, OPENSSL_ALGO_SHA512)) {
            throw new RuntimeException('Could not sign the TransIP login request.');
        }

        return base64_encode($signature);
    }

    /**
     * @return array<string, mixed>
     */
    protected function result(string $domain, string $action, string $message): array
    {
        return [
            'provider' => $this->name(),
            'domain' => $domain,
            'action' => $action,
            'status' => 'ordered',
            'reference' => null,
            'message' => $message,
        ];
    }
}
