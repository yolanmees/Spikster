<?php

namespace App\Services;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\ExternalDatabaseServer;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * Changes the rights of one database user on one database.
 *
 * The link is only saved after mysql accepted the new grant. A failed
 * grant restores the previous rights, so the panel and the server stay
 * in step. The password is passed through the environment, never in the
 * command line. External databases are handled over their saved server
 * connection instead of the local mysql client.
 */
class DatabaseUserPrivilegeService
{
    /** Kept for links saved before the admin level was added. */
    public const ALL = 'all';

    public const ADMIN = 'admin';

    public const READ = 'read';

    public const WRITE = 'write';

    protected ExternalDatabaseServerService $external;

    public function __construct(?ExternalDatabaseServerService $external = null)
    {
        $this->external = $external ?? app(ExternalDatabaseServerService::class);
    }

    /** @return array{success: bool, message: string} */
    public function set(DatabaseUserLink $link, string $privileges): array
    {
        if (! $this->supported($privileges)) {
            return $this->error('Invalid privilege level.');
        }

        $link->loadMissing(['database', 'databaseUser']);
        $database = $link->database;
        $user = $link->databaseUser;

        if (! $database || ! $user) {
            return $this->error('Link not found.');
        }

        $databaseName = (string) $database->database_name;
        $username = (string) $user->username;

        if (! DatabaseImportService::isValidName($databaseName) || ! DatabaseImportService::isValidName($username)) {
            return $this->error('Invalid database or user name.');
        }

        $previous = $this->supported((string) $link->privileges) ? (string) $link->privileges : self::ADMIN;

        [$server, $externalError] = $this->externalServer($database, $user);
        if ($externalError) {
            return $externalError;
        }

        if ($server) {
            $result = $this->external->replacePrivileges($server, $databaseName, $username, $privileges);
            if (! $result['success']) {
                return $result;
            }

            $link->privileges = $privileges;
            $link->save();

            AuditService::log(
                'update',
                $link,
                'Set rights for '.$username.' on '.$databaseName.' to '.$privileges.' on external server',
                ['privileges' => $previous],
                ['privileges' => $privileges]
            );

            return ['success' => true, 'message' => 'Database user rights updated on the external server.'];
        }

        if (! $this->run($this->revokeSql($databaseName, $username))) {
            return $this->error('Unable to change database user rights.');
        }

        if (! $this->run($this->grantSql($privileges, $databaseName, $username))) {
            $this->run($this->grantSql($previous, $databaseName, $username));

            return $this->error('Unable to change database user rights.');
        }

        if (! $this->run('FLUSH PRIVILEGES')) {
            $this->run($this->grantSql($previous, $databaseName, $username));

            return $this->error('Unable to refresh database user rights.');
        }

        $link->privileges = $privileges;
        $link->save();

        AuditService::log(
            'update',
            $link,
            'Set rights for '.$username.' on '.$databaseName.' to '.$privileges,
            ['privileges' => $previous],
            ['privileges' => $privileges]
        );

        return ['success' => true, 'message' => 'Database user rights updated.'];
    }

    /**
     * Grant the rights already stored on a link that was just created.
     *
     * @return array{success: bool, message: string}
     */
    public function grant(DatabaseUserLink $link): array
    {
        $link->loadMissing(['database', 'databaseUser']);
        $database = $link->database;
        $user = $link->databaseUser;

        if (! $database || ! $user) {
            return $this->error('Link not found.');
        }

        $databaseName = (string) $database->database_name;
        $username = (string) $user->username;
        $privileges = (string) $link->privileges;

        if (! $this->supported($privileges)) {
            return $this->error('Invalid privilege level.');
        }

        if (! DatabaseImportService::isValidName($databaseName) || ! DatabaseImportService::isValidName($username)) {
            return $this->error('Invalid database or user name.');
        }

        [$server, $externalError] = $this->externalServer($database, $user);
        if ($externalError) {
            return $externalError;
        }

        if ($server) {
            return $this->external->grantPrivileges($server, $databaseName, $username, $privileges);
        }

        if (! $this->run($this->grantSql($privileges, $databaseName, $username))) {
            return $this->error('Unable to set database user rights.');
        }

        if (! $this->run('FLUSH PRIVILEGES')) {
            return $this->error('Unable to refresh database user rights.');
        }

        return ['success' => true, 'message' => 'Database user rights granted.'];
    }

    public function supported(string $privileges): bool
    {
        return in_array($privileges, [self::ALL, self::ADMIN, self::READ, self::WRITE], true);
    }

    /** @return array{0: ?ExternalDatabaseServer, 1: ?array{success: bool, message: string}} */
    /**
     * @param  Database  $database
     * @param  DatabaseUser  $user
     * @return array<int, mixed>
     */
    private function externalServer($database, $user): array
    {
        $id = $database->external_database_server_id ?? null;

        if (! $id) {
            return [null, null];
        }

        if ((int) ($user->external_database_server_id ?? 0) !== (int) $id) {
            return [null, $this->error('User and database are on different servers.')];
        }

        $server = ExternalDatabaseServer::find($id);

        return $server
            ? [$server, null]
            : [null, $this->error('External database server not found.')];
    }

    private function grantSql(string $privileges, string $database, string $username): string
    {
        $rights = match ($privileges) {
            self::READ => 'SELECT',
            self::WRITE => 'INSERT, UPDATE, DELETE',
            default => 'ALL PRIVILEGES',
        };

        return 'GRANT '.$rights.' ON `'.$database.'`.* TO \''.$username.'\'@\'localhost\'';
    }

    private function revokeSql(string $database, string $username): string
    {
        return 'REVOKE ALL PRIVILEGES ON `'.$database.'`.* FROM \''.$username.'\'@\'localhost\'';
    }

    private function run(string $sql): bool
    {
        $command = array_merge($this->mysqlCommand(), ['--execute='.$sql]);

        return $this->process()->run($command)->successful();
    }

    private function process(): PendingProcess
    {
        return Process::env(['MYSQL_PWD' => (string) config('database.connections.mysql.password', '')])
            ->timeout(120);
    }

    /** @return list<string> */
    private function mysqlCommand(): array
    {
        return [
            'mysql',
            '--host='.(string) config('database.connections.mysql.host', '127.0.0.1'),
            '--port='.(string) config('database.connections.mysql.port', '3306'),
            '--user='.(string) config('database.connections.mysql.username', 'root'),
        ];
    }

    /** @return array{success: bool, message: string} */
    private function error(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
