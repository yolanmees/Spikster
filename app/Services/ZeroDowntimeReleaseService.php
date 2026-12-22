<?php

namespace App\Services;

use App\Models\Deployment;
use App\Models\Site;
use InvalidArgumentException;

/**
 * Builds a release and activates it with one symlink swap.
 *
 * The new release is complete before the current link changes, so visitors
 * keep using the old release while the build runs. Failed calls are checked
 * and leave the current link untouched.
 */
class ZeroDowntimeReleaseService
{
    public function __construct(protected RemoteDaemonService $daemon) {}

    /**
     * @return array{success: bool, release_dir: string|null, deployment: Deployment|null, message: string}
     */
    public function activate(
        Site $site,
        ?string $branch = null,
        ?string $userId = null,
        string $triggeredBy = 'user',
        ?string $commitHash = null
    ): array {
        $branch = $this->validateBranch($branch ?? $site->branch ?? 'main');
        $publishDir = $this->validatePublishDir($site->publish_dir);
        $triggeredBy = in_array($triggeredBy, ['user', 'webhook'], true) ? $triggeredBy : 'user';

        $deployment = Deployment::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server_id,
            'status' => 'running',
            'branch' => $branch,
            'commit_hash' => $commitHash,
            'triggered_by' => $triggeredBy,
            'user_id' => $userId,
            'started_at' => now(),
        ]);

        try {
            if (! $site->server) {
                return $this->failed($deployment, 'No server linked.');
            }
            $result = $this->daemon->send($site->server, 'site.release-activate', [
                'username' => $site->username,
                'repo_url' => $this->validateRepository($site->repository),
                'branch' => $branch,
                'php' => $site->php ?? '8.4',
                'deploy_key' => $site->deployKey()->exists() ? 'true' : 'false',
                'build_command' => $site->build_command ?? '',
                'publish_dir' => $publishDir,
            ]);

            if (! ($result['success'] ?? false)) {
                $error = trim((string) ($result['error'] ?? ''));
                $message = $error !== '' ? $error : 'Could not activate the release.';
                $deployment->markAsFailed($message);

                return $this->failed($deployment, $message);
            }

            $releaseDir = trim((string) ($result['output'] ?? ''));

            if ($releaseDir === '' || ! str_starts_with($releaseDir, '/home/'.$site->username.'/releases/release-')) {
                $deployment->markAsFailed('The daemon returned an invalid release path.');

                return $this->failed($deployment, 'The daemon returned an invalid release path.');
            }

            $rootResult = $this->daemon->send($site->server, 'site.release-root', [
                'username' => $site->username,
                'publish_dir' => $publishDir,
            ]);

            if (! ($rootResult['success'] ?? false)) {
                $error = trim((string) ($rootResult['error'] ?? ''));
                $message = $error !== '' ? $error : 'Could not point nginx at the release.';
                $deployment->markAsFailed($message);

                return $this->failed($deployment, $message, $releaseDir);
            }

            $deployment->markAsCompleted([
                'commit_message' => "Activated release {$releaseDir}",
                'steps' => ['clone', 'build', 'swap symlink', 'nginx root'],
            ]);

            return [
                'success' => true,
                'release_dir' => $releaseDir,
                'deployment' => $deployment,
                'message' => 'Release activated.',
            ];
        } catch (\Throwable $e) {
            $message = $e->getMessage() !== '' ? $e->getMessage() : 'Could not reach the daemon.';
            $deployment->markAsFailed($message);

            return $this->failed($deployment, $message);
        }
    }

    /**
     * Point the site at the previous release, or at one chosen release dir.
     *
     * @return array{success: bool, release_dir: string|null, deployment: Deployment|null, message: string}
     */
    public function rollback(Site $site, ?string $releaseDir = null, ?string $userId = null): array
    {
        $target = $releaseDir !== null ? $this->validateReleaseDir($site, $releaseDir) : '';

        $deployment = Deployment::create([
            'site_id' => $site->site_id,
            'server_id' => $site->server_id,
            'status' => 'running',
            'branch' => 'rollback',
            'triggered_by' => 'user',
            'user_id' => $userId,
            'started_at' => now(),
        ]);

        try {
            if (! $site->server) {
                return $this->failed($deployment, 'No server linked.');
            }
            $result = $this->daemon->send($site->server, 'site.release-rollback', [
                'username' => $site->username,
                'release_dir' => $target,
            ]);

            if (! ($result['success'] ?? false)) {
                $error = trim((string) ($result['error'] ?? ''));
                $message = $error !== '' ? $error : 'Could not roll back the release.';
                $deployment->markAsFailed($message);

                return $this->failed($deployment, $message);
            }

            $activated = trim((string) ($result['output'] ?? ''));

            if ($activated === '' || ! str_starts_with($activated, '/home/'.$site->username.'/releases/release-')) {
                $deployment->markAsFailed('The daemon returned an invalid release path.');

                return $this->failed($deployment, 'The daemon returned an invalid release path.');
            }

            $deployment->markAsCompleted([
                'commit_message' => "Rolled back to release {$activated}",
                'steps' => ['swap symlink'],
            ]);

            return [
                'success' => true,
                'release_dir' => $activated,
                'deployment' => $deployment,
                'message' => 'Release rolled back.',
            ];
        } catch (\Throwable $e) {
            $message = $e->getMessage() !== '' ? $e->getMessage() : 'Could not reach the daemon.';
            $deployment->markAsFailed($message);

            return $this->failed($deployment, $message);
        }
    }

    protected function validateBranch(string $branch): string
    {
        if (! preg_match('/^[a-zA-Z0-9\/_.-]{1,255}$/', $branch)) {
            throw new InvalidArgumentException('Invalid branch name.');
        }

        return $branch;
    }

    protected function validateRepository(?string $url): string
    {
        $url = trim((string) $url);

        if (! preg_match('#^(https://|git@|ssh://)[A-Za-z0-9._/:@-]+$#', $url)) {
            throw new InvalidArgumentException('Invalid repository URL.');
        }

        return $url;
    }

    protected function validateReleaseDir(Site $site, string $dir): string
    {
        $dir = trim($dir);
        $prefix = '/home/'.$site->username.'/releases/';

        if (! str_starts_with($dir, $prefix)) {
            throw new InvalidArgumentException('Invalid release directory.');
        }

        $name = substr($dir, strlen($prefix));

        if (! preg_match('/^release-[0-9]{8}-[0-9]{6}\.[0-9]{9}$/', $name)) {
            throw new InvalidArgumentException('Invalid release directory.');
        }

        return $dir;
    }

    protected function validatePublishDir(?string $dir): string
    {
        $dir = trim((string) $dir);

        if ($dir === '') {
            return '';
        }

        if (mb_strlen($dir) > 255 || str_contains($dir, '..') || ! preg_match('#^[A-Za-z0-9._/-]+$#', $dir)) {
            throw new InvalidArgumentException('Invalid publish directory.');
        }

        return $dir;
    }

    /**
     * @return array{success: bool, release_dir: string|null, deployment: Deployment|null, message: string}
     */
    private function failed(Deployment $deployment, string $message, ?string $releaseDir = null): array
    {
        return [
            'success' => false,
            'release_dir' => $releaseDir,
            'deployment' => $deployment,
            'message' => $message,
        ];
    }
}
