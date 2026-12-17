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
}
