<?php

namespace App\Services;

use App\Jobs\Database\InstallPhpMyAdminSSH;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\ExternalDatabaseServer;
use App\Models\Site;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PDO;
use PDOException;

class DatabaseService
{
    protected DatabaseUserPrivilegeService $privilegeService;

    protected ExternalDatabaseServerService $external;

    public function __construct(DatabaseUserPrivilegeService $privilegeService, ?ExternalDatabaseServerService $external = null)
    {
        $this->privilegeService = $privilegeService;
        $this->external = $external ?? app(ExternalDatabaseServerService::class);
    }

    /** Queue the phpMyAdmin package install on the site server. */
    public function installPhpMyAdmin(Site $site): void
    {
        InstallPhpMyAdminSSH::dispatch($site);
    }

    /** Allowed chars for database names and usernames: letters, digits, underscore, max 64. */
    protected function validateIdentifier(string $name): bool
    {
        return (bool) preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/', $name);
    }

    protected function pdoConnect(): PDO
    {
        $host = config('database.connections.mysql.host', '127.0.0.1');
        $port = config('database.connections.mysql.port', '3306');
        $user = config('database.connections.mysql.username', 'spikster');
        $password = config('database.connections.mysql.password', '');

        try {
            return new PDO("mysql:host={$host};port={$port}", $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException('DB connection failed: '.$e->getMessage());
        }
    }

    /** @return array{0: ?ExternalDatabaseServer, 1: ?array{success: bool, message: string}} */
    protected function externalServer(?int $externalServerId): array
    {
        if ($externalServerId === null) {
            return [null, null];
        }

        $server = ExternalDatabaseServer::where('user_id', Auth::id())->find($externalServerId);

        return $server
            ? [$server, null]
            : [null, ['success' => false, 'message' => 'External database server not found.']];
    }

    /** @return array{0: ?ExternalDatabaseServer, 1: ?array{success: bool, message: string}} */
    protected function savedExternalServer(?int $externalServerId): array
    {
        if ($externalServerId === null) {
            return [null, null];
        }

        $server = ExternalDatabaseServer::find($externalServerId);

        return $server
            ? [$server, null]
            : [null, ['success' => false, 'message' => 'External database server not found.']];
    }

    /** @return array<string, mixed> */
    public function createDatabase(string $databaseName, int|string $siteId, ?int $externalServerId = null): array
    {
        if (! $this->validateIdentifier($databaseName)) {
            return ['success' => false, 'message' => 'Invalid database name.'];
        }

        [$server, $error] = $this->externalServer($externalServerId);
        if ($error) {
            return $error;
        }

        if ($server) {
            $result = $this->external->createDatabase($server, $databaseName);
            if (! $result['success']) {
                return $result;
            }
        }

        try {
            // Backtick-quoted identifiers are safe after validateIdentifier()
            if (! $server) {
                $this->pdoConnect()->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}`;");
            }

            $database = new Database;
            $database->user_id = max(0, (int) (Auth::id() ?? 0));
            $database->database_name = $databaseName;
            $database->site_id = (string) $siteId;
            $database->external_database_server_id = $server?->id;
            $database->save();

            return ['success' => true, 'message' => 'Database created.', 'database' => $database];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Unable to create database: '.$e->getMessage()];
        }
    }

    /** @return array<string, mixed> */
    public function createUser(string $username, string $password, int|string $siteId, ?int $externalServerId = null): array
    {
        if (! $this->validateIdentifier($username)) {
            return ['success' => false, 'message' => 'Invalid username.'];
        }

        [$server, $error] = $this->externalServer($externalServerId);
        if ($error) {
            return $error;
        }

        if ($server) {
            $result = $this->external->createUser($server, $username, $password);
            if (! $result['success']) {
                return $result;
            }
        }

        try {
            if (! $server) {
                $pdo = $this->pdoConnect();

                // Prepared statement for the existence check
                $stmt = $pdo->prepare('SELECT user FROM mysql.user WHERE user = ?');
                $stmt->execute([$username]);
                if ($stmt->rowCount() > 0) {
                    return ['success' => false, 'message' => "User '{$username}' already exists."];
                }

                // CREATE USER requires identifier quoting; password is a value → use prepared stmt
                $pdo->prepare("CREATE USER ?@'localhost' IDENTIFIED BY ?")->execute([$username, $password]);
                $pdo->exec('FLUSH PRIVILEGES;');
            }

            $databaseUser = new DatabaseUser;
            $databaseUser->user_id = max(0, (int) (Auth::id() ?? 0));
            $databaseUser->username = $username;
            $databaseUser->password = Hash::make($password);
            $databaseUser->site_id = (string) $siteId;
            $databaseUser->external_database_server_id = $server?->id;
            $databaseUser->save();

            return ['success' => true, 'message' => 'User added.', 'user' => $databaseUser];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Unable to add user: '.$e->getMessage()];
        }
    }

    /** @return array<string, mixed> */
    public function linkDatabaseUser(int $userId, int $databaseId, int|string $siteId, string $privileges = 'all'): array
    {
        $databaseUser = DatabaseUser::where('id', $userId)->where('site_id', $siteId)->first();
        $database = Database::where('id', $databaseId)->where('site_id', $siteId)->first();

        if (! $databaseUser || ! $database) {
            return ['success' => false, 'message' => 'User or database not found.'];
        }

        if (($database->external_database_server_id ?? null) !== ($databaseUser->external_database_server_id ?? null)) {
            return ['success' => false, 'message' => 'User and database are on different servers.'];
        }

        if (! $this->privilegeService->supported($privileges)) {
            return ['success' => false, 'message' => 'Invalid privilege level.'];
        }

        $link = new DatabaseUserLink;
        $link->database_id = $database->id;
        $link->database_user_id = $databaseUser->id;
        $link->privileges = $privileges;
        $link->save();

        $result = $this->privilegeService->grant($link);

        if (! $result['success']) {
            $link->delete();

            return $result;
        }

        return ['success' => true, 'message' => 'Linked.', 'link' => $link];
    }

    /** @return array<string, mixed> */
    public function deleteDatabase(int $databaseId, int|string $siteId): array
    {
        $database = Database::where('id', $databaseId)->where('site_id', $siteId)->first();

        if (! $database) {
            return ['success' => false, 'message' => 'Database not found.'];
        }

        [$server, $error] = $this->savedExternalServer($database->external_database_server_id ? (int) $database->external_database_server_id : null);
        if ($error) {
            return $error;
        }

        try {
            if ($server) {
                $result = $this->external->dropDatabase($server, (string) $database->database_name);
                if (! $result['success']) {
                    return $result;
                }
            } else {
                $this->pdoConnect()->exec("DROP DATABASE IF EXISTS `{$database->database_name}`;");
            }

            $database->delete();

            return ['success' => true, 'message' => 'Database deleted.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Unable to delete database: '.$e->getMessage()];
        }
    }

    /** @return array<string, mixed> */
    public function deleteUser(int $userId, int|string $siteId): array
    {
        $databaseUser = DatabaseUser::where('id', $userId)->where('site_id', $siteId)->first();

        if (! $databaseUser) {
            return ['success' => false, 'message' => 'User not found.'];
        }

        [$server, $error] = $this->savedExternalServer($databaseUser->external_database_server_id ? (int) $databaseUser->external_database_server_id : null);
        if ($error) {
            return $error;
        }

        try {
            if ($server) {
                $result = $this->external->dropUser($server, (string) $databaseUser->username);
                if (! $result['success']) {
                    return $result;
                }
            } else {
                $pdo = $this->pdoConnect();
                $pdo->prepare("DROP USER ?@'localhost'")->execute([$databaseUser->username]);
                $pdo->exec('FLUSH PRIVILEGES;');
            }

            $databaseUser->delete();

            return ['success' => true, 'message' => 'User deleted.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Unable to delete user: '.$e->getMessage()];
        }
    }

    /** @return array<string, mixed> */
    public function unlinkDatabaseUser(int $linkId, int|string $siteId): array
    {
        $link = DatabaseUserLink::with(['database', 'databaseUser'])->whereKey($linkId)->first();

        if (! $link) {
            return ['success' => false, 'message' => 'Link not found.'];
        }

        // Ownership check: ensure both sides of the link belong to this site
        if (
            ($link->database && $link->database->site_id != $siteId) ||
            ($link->databaseUser && $link->databaseUser->site_id != $siteId)
        ) {
            return ['success' => false, 'message' => 'Link not found.'];
        }

        if (! $link->database || ! $link->databaseUser) {
            $link->delete(); // orphaned link — clean it up

            return ['success' => true, 'message' => 'Orphaned link removed.'];
        }

        [$server, $error] = $this->savedExternalServer($link->database->external_database_server_id ? (int) $link->database->external_database_server_id : null);
        if ($error) {
            return $error;
        }

        try {
            if ($server) {
                $result = $this->external->revokePrivileges(
                    $server,
                    (string) $link->database->database_name,
                    (string) $link->databaseUser->username
                );
                if (! $result['success']) {
                    return $result;
                }
            } else {
                $pdo = $this->pdoConnect();
                $pdo->exec("REVOKE ALL PRIVILEGES ON `{$link->database->database_name}`.* FROM '{$link->databaseUser->username}'@'localhost';");
                $pdo->exec('FLUSH PRIVILEGES;');
            }

            $link->delete();

            return ['success' => true, 'message' => 'Unlinked.'];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Unable to unlink: '.$e->getMessage()];
        }
    }
}
