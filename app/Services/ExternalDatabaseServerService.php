<?php

namespace App\Services;

use App\Models\ExternalDatabaseServer;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExternalDatabaseServerService
{
    /** Host names and IP addresses only. No scheme, path or shell syntax. */
    public function validHost(string $host): bool
    {
        return strlen($host) <= 253
            && preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9.\-]*[a-zA-Z0-9])?$/', $host) === 1;
    }

    /** @return array{success: bool, message: string} */
    public function create(int $userId, string $name, string $host, int $port, string $username, string $password): array
    {
        $name = trim($name);
        $host = strtolower(trim($host));
        $username = trim($username);

        if ($name === '' || strlen($name) > 100 || $username === '' || strlen($username) > 100 || $password === '') {
            return ['success' => false, 'message' => 'Enter a name, user and password.'];
        }

        if (! $this->validHost($host)) {
            return ['success' => false, 'message' => 'Use a plain host name or IP address.'];
        }

        if ($port < 1 || $port > 65535) {
            return ['success' => false, 'message' => 'Use a port from 1 to 65535.'];
        }

        ExternalDatabaseServer::create([
            'user_id' => $userId,
            'name' => $name,
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password' => $password,
        ]);

        return ['success' => true, 'message' => 'External database server added.'];
    }

    /** @return array{success: bool, message: string} */
    public function test(ExternalDatabaseServer $server): array
    {
        try {
            config([
                'database.connections.spikster_external' => [
                    'driver' => 'mysql',
                    'host' => $server->host,
                    'port' => $server->port,
                    'database' => null,
                    'username' => $server->username,
                    'password' => $server->password,
                    'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci',
                    'prefix' => '',
                ],
            ]);

            DB::connection('spikster_external')->getPdo();

            return ['success' => true, 'message' => 'Connection works.'];
        } catch (Throwable) {
            return ['success' => false, 'message' => 'Could not reach this database server.'];
        } finally {
            config(['database.connections.spikster_external' => null]);
        }
    }
}
