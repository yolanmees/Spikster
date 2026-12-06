<?php

namespace App\Services;

use App\Models\ExternalDatabaseServer;
use Illuminate\Database\Connection;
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
            $this->connection($server)->getPdo();

            return ['success' => true, 'message' => 'Connection works.'];
        } catch (Throwable) {
            return ['success' => false, 'message' => 'Could not reach this database server.'];
        }
    }

    /** @return array{success: bool, message: string} */
    public function createDatabase(ExternalDatabaseServer $server, string $name): array
    {
        if (! $this->validIdentifier($name)) {
            return $this->error('Invalid database name.');
        }

        return $this->run($server, 'CREATE DATABASE IF NOT EXISTS `'.$name.'`', 'Database created on the external server.');
    }

    /** @return array{success: bool, message: string} */
    public function createUser(ExternalDatabaseServer $server, string $username, string $password): array
    {
        if (! $this->validIdentifier($username) || $password === '') {
            return $this->error('Invalid user name or password.');
        }

        try {
            $connection = $this->connection($server);
            // The password is quoted by PDO. The user name is checked above.
            $sql = "CREATE USER IF NOT EXISTS '{$username}'@'%' IDENTIFIED BY ".$connection->getPdo()->quote($password);

            if (! $connection->statement($sql) || ! $connection->statement('FLUSH PRIVILEGES')) {
                return $this->error('Unable to add user on the external server.');
            }
        } catch (Throwable) {
            return $this->error('Unable to add user on the external server.');
        }

        return ['success' => true, 'message' => 'User added on the external server.'];
    }

    /** @return array{success: bool, message: string} */
    public function grantPrivileges(ExternalDatabaseServer $server, string $database, string $username, string $privileges): array
    {
        if (! $this->validIdentifier($database) || ! $this->validIdentifier($username) || ! $this->validPrivileges($privileges)) {
            return $this->error('Invalid database, user or rights.');
        }

        return $this->run($server, $this->grantSql($privileges, $database, $username), 'Database user rights granted on the external server.');
    }

    /** @return array{success: bool, message: string} */
    public function replacePrivileges(ExternalDatabaseServer $server, string $database, string $username, string $privileges): array
    {
        if (! $this->validIdentifier($database) || ! $this->validIdentifier($username) || ! $this->validPrivileges($privileges)) {
            return $this->error('Invalid database, user or rights.');
        }

        try {
            $connection = $this->connection($server);
            $connection->statement($this->revokeSql($database, $username));
            $connection->statement($this->grantSql($privileges, $database, $username));
            $connection->statement('FLUSH PRIVILEGES');
        } catch (Throwable) {
            return $this->error('Unable to change database user rights on the external server.');
        }

        return ['success' => true, 'message' => 'Database user rights updated on the external server.'];
    }

    /** @return array{success: bool, message: string} */
    public function revokePrivileges(ExternalDatabaseServer $server, string $database, string $username): array
    {
        if (! $this->validIdentifier($database) || ! $this->validIdentifier($username)) {
            return $this->error('Invalid database or user.');
        }

        try {
            $connection = $this->connection($server);
            $connection->statement($this->revokeSql($database, $username));
            $connection->statement('FLUSH PRIVILEGES');
        } catch (Throwable) {
            return $this->error('Unable to change database user rights on the external server.');
        }

        return ['success' => true, 'message' => 'Database user removed from the external database.'];
    }

    /** @return array{success: bool, message: string} */
    public function dropDatabase(ExternalDatabaseServer $server, string $database): array
    {
        if (! $this->validIdentifier($database)) {
            return $this->error('Invalid database name.');
        }

        return $this->run($server, 'DROP DATABASE IF EXISTS `'.$database.'`', 'Database deleted on the external server.');
    }

    /** @return array{success: bool, message: string} */
    public function dropUser(ExternalDatabaseServer $server, string $username): array
    {
        if (! $this->validIdentifier($username)) {
            return $this->error('Invalid user name.');
        }

        return $this->run($server, "DROP USER IF EXISTS '{$username}'@'%'", 'User deleted on the external server.');
    }

    protected function connection(ExternalDatabaseServer $server): Connection
    {
        $name = 'spikster_external_'.$server->id;

        config(['database.connections.'.$name => [
            'driver' => 'mysql',
            'host' => $server->host,
            'port' => $server->port,
            'database' => null,
            'username' => $server->username,
            'password' => $server->password,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
        ]]);
        DB::purge($name);

        $connection = DB::connection($name);
        /** @var Connection $connection */

        return $connection;
    }

    /** @return array{success: bool, message: string} */
    protected function run(ExternalDatabaseServer $server, string $sql, string $message): array
    {
        try {
            if (! $this->connection($server)->statement($sql)) {
                return $this->error('External database server rejected the change.');
            }
        } catch (Throwable) {
            return $this->error('Could not reach the external database server.');
        }

        return ['success' => true, 'message' => $message];
    }

    protected function validIdentifier(string $name): bool
    {
        return preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/', $name) === 1;
    }

    protected function validPrivileges(string $privileges): bool
    {
        return in_array($privileges, ['all', 'admin', 'read', 'write'], true);
    }

    protected function grantSql(string $privileges, string $database, string $username): string
    {
        $rights = match ($privileges) {
            'read' => 'SELECT',
            'write' => 'INSERT, UPDATE, DELETE',
            default => 'ALL PRIVILEGES',
        };

        return "GRANT {$rights} ON `{$database}`.* TO '{$username}'@'%'";
    }

    protected function revokeSql(string $database, string $username): string
    {
        return "REVOKE ALL PRIVILEGES ON `{$database}`.* FROM '{$username}'@'%'";
    }

    /** @return array{success: bool, message: string} */
    protected function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
