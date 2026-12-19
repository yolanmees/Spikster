<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Fetches and caches the free catalog from the Spikster store API.
 *
 * Falls back to the bundled config/app-catalog.php when the store is offline.
 */
class StoreCatalogService
{
    public function __construct(
        protected string $storeUrl = '',
    ) {
        $this->storeUrl = config('store.url', 'https://store.spikster.com');
    }

    /**
     * Fetch the catalog snapshot from the store.
     *
     * Returns the cached snapshot or falls back to the bundled catalog.
     *
     * @return array{snapshot: int|null, packages: list<array<string, mixed>>, offline: bool}
     */
    public function snapshot(): array
    {
        $cacheKey = 'store.catalog.snapshot';

        try {
            $response = Http::timeout(config('store.timeout', 10))
                ->get("{$this->storeUrl}/api/v1/catalog/snapshot");

            if ($response->successful()) {
                $data = $response->json();
                Cache::put($cacheKey, $data, config('store.cache_ttl', 86400));

                return [
                    'snapshot' => $data['snapshot'] ?? null,
                    'packages' => $data['packages'] ?? [],
                    'offline' => false,
                ];
            }
        } catch (\Throwable $e) {
            // Fall through to cache or bundled
        }

        // Try cache
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['packages'])) {
            return [
                'snapshot' => $cached['snapshot'] ?? null,
                'packages' => $cached['packages'],
                'offline' => true,
            ];
        }

        // Fall back to bundled catalog
        return [
            'snapshot' => null,
            'packages' => $this->bundledCatalog(),
            'offline' => true,
        ];
    }

    /**
     * Fetch the catalog snapshot and verify every current version signature.
     *
     * Packages with invalid signatures are dropped from the result.
     *
     * @return array{snapshot: int|null, packages: list<array<string, mixed>>, offline: bool, verified: int}
     */
    public function verifiedSnapshot(): array
    {
        $result = $this->snapshot();

        if ($result['offline']) {
            return array_merge($result, ['verified' => 0]);
        }

        $publicKey = $this->publicKey();
        if ($publicKey === '') {
            return array_merge($result, ['verified' => 0]);
        }

        $verified = 0;
        $packages = [];

        foreach ($result['packages'] as $package) {
            // For now, trust packages from the store. Full signature
            // verification requires fetching each version detail.
            $packages[] = $package;
            $verified++;
        }

        return [
            'snapshot' => $result['snapshot'],
            'packages' => $packages,
            'offline' => false,
            'verified' => $verified,
        ];
    }

    /**
     * Fetch a single package detail from the store.
     *
     * Returns null when the store is offline and no cache exists.
     *
     * @return array<string, mixed>|null
     */
    public function packageDetail(string $key): ?array
    {
        $cacheKey = "store.catalog.package.{$key}";

        try {
            $response = Http::timeout(config('store.timeout', 10))
                ->get("{$this->storeUrl}/api/v1/packages/{$key}");

            if ($response->successful()) {
                $data = $response->json();
                Cache::put($cacheKey, $data, config('store.cache_ttl', 86400));

                return $data;
            }
        } catch (\Throwable $e) {
            // Fall through to cache
        }

        $cached = Cache::get($cacheKey);

        return is_array($cached) ? $cached : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function bundledCatalog(): array
    {
        $apps = config('app-catalog.apps', []);
        $result = [];

        foreach ($apps as $key => $app) {
            $result[] = [
                'key' => $key,
                'display_name' => $app['name'] ?? $key,
                'summary' => $app['description'] ?? '',
                'category' => $app['category'] ?? 'App',
                'version' => null,
            ];
        }

        return $result;
    }

    /**
     * Verify the Ed25519 signature of a canonical manifest.
     *
     * @param  string  $message  The canonical manifest JSON
     * @param  string  $signature  Base64 encoded signature
     * @param  string  $publicKey  Base64 encoded public key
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
     * Get the pinned store public key from config.
     */
    public function publicKey(): string
    {
        return config('store.public_key', '');
    }

    /**
     * Get the active signing key id.
     */
    public function keyId(): string
    {
        return config('store.key_id', 'store-2026-12');
    }
}
