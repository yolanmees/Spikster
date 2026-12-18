<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Downloads and verifies packages from the Spikster store.
 *
 * Verifies archive checksum and Ed25519 manifest signature before install.
 */
class StorePackageInstaller
{
    public function __construct(
        protected StoreCatalogService $catalog,
        protected StorePackageVerifier $verifier,
    ) {}

    /**
     * Download an archive from a signed URL and verify its checksum.
     *
     * @return array{success: bool, content: string|null, sha256: string|null, error: string|null}
     */
    public function downloadAndVerify(string $downloadUrl, string $expectedSha256): array
    {
        try {
            $response = Http::timeout(config('store.timeout', 10))
                ->get($downloadUrl);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'content' => null,
                    'sha256' => null,
                    'error' => 'Download failed with status '.$response->status(),
                ];
            }

            $content = $response->body();
            $actualSha256 = hash('sha256', $content);

            if (! $this->verifier->verifyChecksum($content, $expectedSha256)) {
                return [
                    'success' => false,
                    'content' => null,
                    'sha256' => $actualSha256,
                    'error' => 'Checksum mismatch. Expected '.$expectedSha256.', got '.$actualSha256,
                ];
            }

            return [
                'success' => true,
                'content' => $content,
                'sha256' => $actualSha256,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'content' => null,
                'sha256' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Verify a manifest signature against the pinned public key.
     */
    public function verifyManifestSignature(string $canonicalManifest, string $signature, ?string $publicKey = null): bool
    {
        $key = $publicKey ?? $this->catalog->publicKey();

        if ($key === '') {
            return false;
        }

        return $this->verifier->verifySignature($canonicalManifest, $signature, $key);
    }
}
