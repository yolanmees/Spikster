<?php

namespace App\Services;

/**
 * Verifies signed packages from the Spikster store.
 *
 * Checks Ed25519 manifest signatures and archive checksums.
 */
class StorePackageVerifier
{
    /**
     * Verify an Ed25519 signature over a canonical manifest.
     */
    public function verifySignature(string $message, string $signature, string $publicKey): bool
    {
        try {
            $signatureBin = base64_decode($signature, true);
            $publicKeyBin = base64_decode($publicKey, true);

            if ($signatureBin === false || $publicKeyBin === false || $signatureBin === '' || $publicKeyBin === '') {
                return false;
            }

            return sodium_crypto_sign_verify_detached($signatureBin, $message, $publicKeyBin);
        } catch (\SodiumException $e) {
            return false;
        }
    }

    /**
     * Verify the sha256 checksum of archive bytes.
     */
    public function verifyChecksum(string $content, string $expectedSha256): bool
    {
        return hash('sha256', $content) === strtolower($expectedSha256);
    }

    /**
     * Build the canonical manifest JSON from a manifest array.
     */
    /**
     * @param  array<string, mixed>  $manifest
     */
    public function canonicalManifest(array $manifest): string
    {
        ksort($manifest);

        $encoded = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $encoded === false ? '' : $encoded;
    }

    /**
     * Verify that all manifest files exist in the archive with matching checksums.
     *
     * @param  array<int, array{path: string, sha256: string}>  $manifestFiles
     * @param  array<string, string>  $archiveFiles  path => sha256
     */
    public function verifyManifestFiles(array $manifestFiles, array $archiveFiles): bool
    {
        foreach ($manifestFiles as $entry) {
            $path = $entry['path'];
            $expected = $entry['sha256'];

            if (! isset($archiveFiles[$path]) || $archiveFiles[$path] !== $expected) {
                return false;
            }
        }

        // Reject extra files not in manifest
        foreach (array_keys($archiveFiles) as $path) {
            $found = false;
            foreach ($manifestFiles as $entry) {
                if ($entry['path'] === $path) {
                    $found = true;
                    break;
                }
            }
            if (! $found && $path !== 'manifest.json') {
                return false;
            }
        }

        return true;
    }
}
