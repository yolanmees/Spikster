<?php

namespace App\Services;

use App\Models\Server;
use Illuminate\Support\Facades\Log;
use phpseclib3\Net\SFTP;
use RuntimeException;
use Throwable;

/**
 * Reads a migration export from a managed server over SFTP.
 * The path is restricted to plain JSON files in safe folders.
 */
class MigrationRemoteReader
{
    public const MAX_BYTES = 2097152;

    public function isAllowedPath(string $path): bool
    {
        return preg_match('#^/(?:tmp|root|home/[A-Za-z0-9._-]+)/[A-Za-z0-9._-]+\.json$#', $path) === 1;
    }

    /**
     * @throws RuntimeException
     */
    public function read(Server $server, string $path): string
    {
        if (! $this->isAllowedPath($path)) {
            throw new RuntimeException('The remote export path is not allowed.');
        }

        try {
            $sftp = new SFTP($server->ip, 22, 30);

            if (! $sftp->login('root', (string) $server->password)) {
                throw new RuntimeException('The remote login failed.');
            }

            $stat = $sftp->stat($path);
            $size = is_array($stat) ? ($stat['size'] ?? null) : null;

            if (! $sftp->is_file($path) || ! is_int($size) || $size > self::MAX_BYTES) {
                throw new RuntimeException('The remote export is missing or too large.');
            }

            $contents = $sftp->get($path);

            if (! is_string($contents) || strlen($contents) > self::MAX_BYTES) {
                throw new RuntimeException('The remote export could not be read.');
            }

            return $contents;
        } catch (Throwable $e) {
            Log::warning('Remote migration export read failed', [
                'server_id' => $server->server_id,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('The remote export could not be read.', 0, $e);
        }
    }
}
