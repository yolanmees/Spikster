<?php

namespace App\Services;

use App\Models\Server;
use Illuminate\Support\Facades\Log;
use phpseclib3\Net\SFTP;
use RuntimeException;
use Throwable;

/**
 * Streams one finished backup archive between two managed servers over SFTP.
 * Both paths are generated here so user input never reaches SFTP.
 */
class RemoteBackupTransferService
{
    public const MAX_BYTES = 5368709120;

    public function isAllowedPath(string $path): bool
    {
        return preg_match('#^/home/spikster/backups/[A-Za-z0-9._-]+/[A-Za-z0-9._-]+\.tar\.gz$#', $path) === 1;
    }

    public function isManagedTargetPath(string $path): bool
    {
        return preg_match('#^/tmp/spikster-restore-[0-9a-f-]{36}\.tar\.gz$#', $path) === 1;
    }

    /**
     * Copy a remote archive to a generated path on the second server.
     * The stream never lands on the panel server and both sides are checked.
     *
     * @throws RuntimeException
     */
    public function copy(Server $source, string $sourcePath, Server $target, string $targetPath): void
    {
        if (! $this->isAllowedPath($sourcePath) || ! $this->isManagedTargetPath($targetPath)) {
            throw new RuntimeException('The backup path is not allowed.');
        }

        try {
            $from = $this->connect($source);
            $stat = $from->stat($sourcePath);
            $size = is_array($stat) ? ($stat['size'] ?? null) : null;

            if (! $from->is_file($sourcePath) || ! is_int($size) || $size < 1 || $size > self::MAX_BYTES) {
                throw new RuntimeException('The remote backup is missing or too large.');
            }

            // Keep the archive in a temporary PHP stream. No copy is kept on
            // the panel disk after the request ends.
            $stream = fopen('php://temp', 'w+');
            if ($stream === false || $from->get($sourcePath, $stream) === false) {
                throw new RuntimeException('The remote backup could not be read.');
            }

            rewind($stream);
            $to = $this->connect($target);
            $written = $to->put($targetPath, $stream);
            fclose($stream);

            if (! $written) {
                throw new RuntimeException('The backup could not be copied to the target server.');
            }

            $copied = $to->stat($targetPath);
            $copiedSize = is_array($copied) ? ($copied['size'] ?? null) : null;
            if (! is_int($copiedSize) || $copiedSize !== $size) {
                $to->delete($targetPath);

                throw new RuntimeException('The copied backup has a different size.');
            }

            Log::info('Remote backup copied between servers', [
                'source_server_id' => $source->server_id,
                'target_server_id' => $target->server_id,
            ]);
        } catch (Throwable $e) {
            Log::warning('Remote backup copy failed', [
                'source_server_id' => $source->server_id,
                'target_server_id' => $target->server_id,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException('The backup could not be copied between servers.', 0, $e);
        }
    }

    private function connect(Server $server): SFTP
    {
        $sftp = new SFTP($server->ip, 22, 30);

        if (! $sftp->login('root', (string) $server->password)) {
            throw new RuntimeException('The remote login failed.');
        }

        return $sftp;
    }
}
