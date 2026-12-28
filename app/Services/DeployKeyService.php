<?php

namespace App\Services;

use App\Models\Site;
use App\Models\SiteDeployKey;

/**
 * Creates one deploy key per site on the server that hosts the site.
 * The private key stays on the server. Only the public key is stored here.
 */
class DeployKeyService
{
    public function __construct(protected RemoteDaemonService $daemon) {}

    public static function isValidPublicKey(string $key): bool
    {
        $key = trim($key);

        if ($key === '' || strlen($key) > 1024 || preg_match('/\r|\n|\0/', $key)) {
            return false;
        }

        return (bool) preg_match('/^ssh-ed25519 [A-Za-z0-9+\/=]+(?: [^\s].*)?$/', $key);
    }

    public static function fingerprint(string $key): string
    {
        $parts = explode(' ', trim($key));
        $blob = base64_decode($parts[1] ?? '', true);

        return base64_encode(hash('sha256', $blob === false ? '' : $blob, true));
    }

    /**
     * @return array{success: bool, message: string, public_key: string|null}
     */
    public function generate(Site $site): array
    {
        if ($site->deployKey) {
            return [
                'success' => true,
                'message' => 'Deploy key already exists.',
                'public_key' => $site->deployKey->public_key,
            ];
        }

        try {
            if (! $site->server) {
                return $this->failed('No server linked.');
            }
            $result = $this->daemon->send($site->server, 'site.deploy-key-generate', [
                'username' => $site->username,
            ]);
        } catch (\Throwable) {
            return $this->failed('Cannot reach the daemon.');
        }

        if (! ($result['success'] ?? false)) {
            $error = trim((string) ($result['error'] ?? ''));

            return $this->failed($error !== '' ? $error : 'Could not create the deploy key.');
        }

        $publicKey = trim((string) ($result['output'] ?? ''));

        if (! self::isValidPublicKey($publicKey)) {
            return $this->failed('The daemon returned an invalid public key.');
        }

        SiteDeployKey::create([
            'site_id' => $site->site_id,
            'public_key' => $publicKey,
            'fingerprint' => self::fingerprint($publicKey),
        ]);

        AuditService::log('update', $site, 'Created a deploy key for '.$site->domain);

        return [
            'success' => true,
            'message' => 'Deploy key created.',
            'public_key' => $publicKey,
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function remove(Site $site): array
    {
        if (! $site->deployKey) {
            return ['success' => true, 'message' => 'No deploy key to remove.'];
        }

        try {
            if (! $site->server) {
                return $this->failed('No server linked.');
            }
            $result = $this->daemon->send($site->server, 'site.deploy-key-remove', [
                'username' => $site->username,
            ]);
        } catch (\Throwable) {
            return $this->failed('Cannot reach the daemon.');
        }

        if (! ($result['success'] ?? false)) {
            $error = trim((string) ($result['error'] ?? ''));

            return $this->failed($error !== '' ? $error : 'Could not remove the deploy key.');
        }

        $site->deployKey->delete();
        AuditService::log('update', $site, 'Removed the deploy key for '.$site->domain);

        return ['success' => true, 'message' => 'Deploy key removed.'];
    }

    /**
     * @return array{success: bool, message: string, public_key: string|null}
     */
    private function failed(string $message): array
    {
        return ['success' => false, 'message' => $message, 'public_key' => null];
    }
}
