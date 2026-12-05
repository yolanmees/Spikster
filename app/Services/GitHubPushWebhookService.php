<?php

namespace App\Services;

use App\Jobs\PublishReleaseOnPush;
use App\Models\Site;
use App\Models\SitePushWebhook;
use Illuminate\Http\Request;

/**
 * Turns a signed GitHub push into one queued release publish.
 *
 * Every site has its own secret and branch. Only a push from the configured
 * repository and branch can queue work, and one commit is never queued twice.
 */
class GitHubPushWebhookService
{
    public function verifySignature(Request $request, SitePushWebhook $config): bool
    {
        $header = (string) $request->header('X-Hub-Signature-256', '');
        $secret = (string) $config->secret;

        if ($secret === '' || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $expected = hash_hmac('sha256', (string) $request->getContent(), $secret);

        return hash_equals($expected, substr($header, 7));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{queued: bool, message: string}
     */
    public function handle(Site $site, SitePushWebhook $config, array $payload): array
    {
        if (! $config->is_active) {
            return $this->ignored('Push publishing is turned off.');
        }

        if (! $site->hasRepository()) {
            return $this->ignored('Site has no repository.');
        }

        $branch = (string) $config->branch;
        $ref = $payload['ref'] ?? null;

        if (! is_string($ref) || $ref !== 'refs/heads/'.$branch) {
            return $this->ignored('Push is not for the published branch.');
        }

        $commit = $payload['after'] ?? null;

        if (! is_string($commit) || ! preg_match('/^[0-9a-f]{40}$/i', $commit)) {
            return $this->ignored('Push has no valid commit.');
        }

        $repository = $payload['repository'] ?? null;

        if (! is_array($repository) || ! $this->matchesRepository($repository, (string) $site->repository)) {
            return $this->ignored('Push is from another repository.');
        }

        $claimed = SitePushWebhook::query()
            ->where('id', $config->getKey())
            ->where(function ($query) use ($commit): void {
                $query->whereNull('last_commit')->orWhere('last_commit', '!=', $commit);
            })
            ->update([
                'last_commit' => $commit,
                'last_push_at' => now(),
            ]);

        if ($claimed === 0) {
            return $this->ignored('This push was already queued.');
        }

        PublishReleaseOnPush::dispatch($site->site_id, $branch, $commit);

        return ['queued' => true, 'message' => 'Release publish queued.'];
    }

    /**
     * @param  array<string, mixed>  $repository
     */
    public function matchesRepository(array $repository, string $siteRepository): bool
    {
        $target = $this->normalizeRepository($siteRepository);

        if ($target === '') {
            return false;
        }

        foreach (['full_name', 'clone_url', 'ssh_url', 'html_url', 'git_url'] as $key) {
            $value = $repository[$key] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $candidate = $key === 'full_name'
                ? 'github.com/'.trim($value, '/')
                : $this->normalizeRepository($value);

            if ($candidate !== '' && hash_equals($target, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reduce a git URL to a lower case host and owner or repository path.
     */
    public function normalizeRepository(string $url): string
    {
        $url = trim($url);

        if (preg_match('#^([A-Za-z0-9._-]+)@([A-Za-z0-9.-]+):(.+)$#', $url, $matches) === 1) {
            return $this->normalizePath($matches[2], $matches[3]);
        }

        if (preg_match('#^[a-z]+://(?:[^@/]+@)?([^/:]+)(?::[0-9]+)?/(.+)$#i', $url, $matches) === 1) {
            return $this->normalizePath($matches[1], $matches[2]);
        }

        return '';
    }

    /**
     * @return array{queued: bool, message: string}
     */
    private function ignored(string $message): array
    {
        return ['queued' => false, 'message' => $message];
    }

    private function normalizePath(string $host, string $path): string
    {
        $path = trim($path);
        $path = preg_replace('/\?.*$/', '', $path) ?? $path;
        $path = preg_replace('/#.*$/', '', $path) ?? $path;
        $path = trim($path, '/');
        $path = preg_replace('/\.git$/i', '', $path) ?? $path;

        return strtolower($host).'/'.strtolower($path);
    }
}
