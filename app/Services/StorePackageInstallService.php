<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Orchestrates the install flow for store packages.
 *
 * Downloads, verifies and stages a package before handing it to the module system.
 */
class StorePackageInstallService
{
    public function __construct(
        protected StoreCatalogService $catalog,
        protected StorePackageInstaller $installer,
        protected StorePackageVerifier $verifier,
    ) {}

    /**
     * Fetch a signed download URL for a package version.
     *
     * @return array{success: bool, url: string|null, sha256: string|null, error: string|null}
     */
    public function fetchDownloadUrl(string $key, string $version): array
    {
        try {
            $response = Http::timeout(config('store.timeout', 10))
                ->get("{$this->catalogUrl()}/api/v1/packages/{$key}/versions/{$version}/download");

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'url' => null,
                    'sha256' => null,
                    'error' => 'Failed to fetch download URL: '.$response->status(),
                ];
            }

            $data = $response->json();

            return [
                'success' => true,
                'url' => $data['download_url'] ?? null,
                'sha256' => $data['sha256'] ?? null,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'url' => null,
                'sha256' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Download and verify a package archive.
     *
     * @return array{success: bool, content: string|null, sha256: string|null, error: string|null}
     */
    public function downloadAndVerify(string $key, string $version, string $expectedSha256): array
    {
        $result = $this->fetchDownloadUrl($key, $version);

        if (! $result['success'] || ! $result['url']) {
            return [
                'success' => false,
                'content' => null,
                'sha256' => null,
                'error' => $result['error'] ?? 'No download URL',
            ];
        }

        return $this->installer->downloadAndVerify($result['url'], $expectedSha256);
    }

    /**
     * Verify a manifest signature.
     */
    public function verifyManifest(string $canonicalManifest, string $signature, ?string $publicKey = null): bool
    {
        return $this->installer->verifyManifestSignature($canonicalManifest, $signature, $publicKey);
    }

    protected function catalogUrl(): string
    {
        return config('store.url', 'https://store.spikster.com');
    }
}
