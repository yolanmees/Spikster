<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class DomainAvailabilityService
{
    public const AVAILABLE = 'available';

    public const REGISTERED = 'registered';

    public const UNKNOWN = 'unknown';

    /**
     * Look up a name in the public RDAP directory. A 404 answer means that
     * no registry record was found. Any other answer is reported as unknown.
     *
     * @return array{domain: string, status: string, message: string}
     */
    public function check(string $domain): array
    {
        $name = $this->normalize($domain);

        try {
            $response = Http::withOptions(['allow_redirects' => ['max' => 5]])
                ->accept('application/rdap+json')
                ->timeout(8)
                ->get('https://rdap.org/domain/'.rawurlencode($name));
        } catch (ConnectionException $e) {
            return $this->result($name, self::UNKNOWN, 'The lookup service did not answer. Try again later.');
        } catch (RequestException $e) {
            // Some RDAP servers close the connection after a 404 response.
            $response = $e->response;
        }

        if ($response->status() === 404) {
            return $this->result($name, self::AVAILABLE, 'This name looks free. Check with a registrar before you buy it.');
        }

        if ($response->successful()) {
            return $this->result($name, self::REGISTERED, 'This name is registered.');
        }

        return $this->result($name, self::UNKNOWN, 'The lookup service gave no clear answer. Try again later.');
    }

    /**
     * Accept a host name with at least one dot and a normal top level domain.
     * This keeps the lookup on the public web and blocks local addresses.
     */
    public function normalize(string $domain): string
    {
        try {
            $name = app(DomainNameService::class)->normalize($domain);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Enter a domain name like example.com.');
        }

        if (! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,24}|xn--[a-z0-9-]{2,59})$/', $name)) {
            throw new InvalidArgumentException('Enter a domain name like example.com.');
        }

        return $name;
    }

    /**
     * @return array{domain: string, status: string, message: string}
     */
    protected function result(string $domain, string $status, string $message): array
    {
        return [
            'domain' => $domain,
            'status' => $status,
            'message' => $message,
        ];
    }
}
