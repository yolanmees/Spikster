<?php

namespace App\Services;

use App\Models\Site;
use InvalidArgumentException;

/**
 * Creates one preview per pull request on a dedicated nginx port.
 *
 * Each build lives in its own folder and has its own vhost. The live site is
 * never touched. Only a valid pull request number with a checked branch and
 * publish dir reaches the daemon.
 */
class PrPreviewService
{
    public const PORT_BASE = 8200;

    public function __construct(protected RemoteDaemonService $daemon) {}

    /**
     * @return array{success: bool, url: string|null, message: string}
     */
    public function create(Site $site, int $pullRequest, ?string $branch = null): array
    {
        $this->validate($site, $pullRequest);

        $branch = $this->validateBranch($branch ?? "pr-{$pullRequest}");
        $port = self::PORT_BASE + $pullRequest;

        if (! $site->server) {
            return $this->failed('No server linked.');
        }

        try {
            $result = $this->daemon->send($site->server, 'site.pr-preview-create', [
                'username' => $site->username,
                'pull_request' => (string) $pullRequest,
                'port' => (string) $pullRequest,
                'repo_url' => $this->validateRepository($site->repository),
                'branch' => $branch,
                'php' => $site->php ?? '8.4',
                'deploy_key' => $site->deployKey()->exists() ? 'true' : 'false',
                'build_command' => $site->build_command ?? '',
                'publish_dir' => $site->publish_dir ?? '',
            ]);
        } catch (\Throwable) {
            return $this->failed('Cannot reach the daemon.');
        }

        if (! ($result['success'] ?? false)) {
            $error = trim((string) ($result['error'] ?? ''));

            return $this->failed($error !== '' ? $error : 'Could not create the preview.');
        }

        AuditService::log('update', $site, "Created a preview for pull request {$pullRequest}");

        return [
            'success' => true,
            'url' => $this->url($site, $port),
            'message' => "Preview for pull request {$pullRequest} ready.",
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function remove(Site $site, int $pullRequest): array
    {
        $this->validate($site, $pullRequest);

        if (! $site->server) {
            return $this->failed('No server linked.');
        }

        try {
            $result = $this->daemon->send($site->server, 'site.pr-preview-remove', [
                'username' => $site->username,
                'pull_request' => (string) $pullRequest,
            ]);
        } catch (\Throwable) {
            return $this->failed('Cannot reach the daemon.');
        }

        if (! ($result['success'] ?? false)) {
            $error = trim((string) ($result['error'] ?? ''));

            return $this->failed($error !== '' ? $error : 'Could not remove the preview.');
        }

        AuditService::log('update', $site, "Removed the preview for pull request {$pullRequest}");

        return [
            'success' => true,
            'message' => "Preview for pull request {$pullRequest} removed.",
        ];
    }

    public static function urlFor(Site $site, int $pullRequest): ?string
    {
        if ($pullRequest < 1 || $pullRequest > 99) {
            return null;
        }

        $ip = $site->server?->ip;

        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $host = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return 'http://'.$host.':'.(self::PORT_BASE + $pullRequest).'/';
    }

    private function url(Site $site, int $port): ?string
    {
        $ip = $site->server?->ip;

        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $host = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return "http://{$host}:{$port}/";
    }

    private function validate(Site $site, int $pullRequest): void
    {
        if (! $site->hasRepository()) {
            throw new InvalidArgumentException('Site does not have a repository configured.');
        }

        if ($pullRequest < 1 || $pullRequest > 99) {
            throw new InvalidArgumentException('Pull request must be a number between 1 and 99.');
        }

        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,31}$/', $site->username)) {
            throw new InvalidArgumentException('Site has an invalid user name.');
        }
    }

    private function validateBranch(string $branch): string
    {
        if (! preg_match('/^[a-zA-Z0-9\/_.-]{1,255}$/', $branch)) {
            throw new InvalidArgumentException('Invalid branch name.');
        }

        return $branch;
    }

    private function validateRepository(?string $url): string
    {
        $url = trim((string) $url);

        if (! preg_match('#^(https://|git@|ssh://)[A-Za-z0-9._/:@-]+$#', $url)) {
            throw new InvalidArgumentException('Invalid repository URL.');
        }

        return $url;
    }

    /**
     * @return array{success: bool, url: null, message: string}
     */
    private function failed(string $message): array
    {
        return ['success' => false, 'url' => null, 'message' => $message];
    }
}
