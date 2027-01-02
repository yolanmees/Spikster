<?php

namespace App\Livewire;

use App\Services\StoreCatalogService;
use App\Services\StorePackageInstallService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class StoreBrowser extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $packages = [];

    public bool $offline = false;

    public ?int $snapshot = null;

    public string $search = '';

    public string $category = '';

    public string $author = '';

    public float $minRating = 0.0;

    public bool $verifiedOnly = false;

    public bool $freeOnly = false;

    public bool $openSourceOnly = false;

    public bool $paidOnly = false;

    public ?float $maxPrice = null;

    public ?float $minPrice = null;

    public string $tag = 'all';

    public string $license = 'all';

    public string $sortBy = 'name_asc';

    /** @var list<string> */
    public array $compare = [];

    /** @var array<string, mixed>|null */
    public ?array $pendingInstall = null;

    /** @var array<string, mixed>|null */
    public ?array $detail = null;

    public function mount(StoreCatalogService $catalog): void
    {
        $result = $catalog->verifiedSnapshot();

        $this->packages = $result['packages'];
        $this->offline = $result['offline'];
        $this->snapshot = $result['snapshot'];
    }

    public function install(string $key, string $version, string $expectedSha256, string $signature, ?string $minPanelVersion = null, ?string $maxPanelVersion = null): void
    {
        $package = ['min_panel_version' => $minPanelVersion, 'max_panel_version' => $maxPanelVersion];

        if (! $this->isCompatible($package)) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $this->compatibilityWarning($package) ?? 'Incompatible panel version.',
            ]);

            return;
        }

        $installer = app(StorePackageInstallService::class);

        $result = $installer->downloadAndVerify($key, $version, $expectedSha256);

        if (! $result['success']) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Download failed: '.($result['error'] ?? 'unknown error'),
            ]);

            return;
        }

        $manifest = json_encode(['key' => $key, 'version' => $version]);
        $verified = $installer->verifyManifest((string) $manifest, $signature, config('store.public_key'));

        if (! $verified) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Signature verification failed.',
            ]);

            return;
        }

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Package {$key} v{$version} downloaded and verified.",
        ]);
    }

    public function update(string $key, string $version, string $expectedSha256, string $signature, string $previousVersion, ?string $minPanelVersion = null, ?string $maxPanelVersion = null): void
    {
        $package = ['min_panel_version' => $minPanelVersion, 'max_panel_version' => $maxPanelVersion];

        if (! $this->isCompatible($package)) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => $this->compatibilityWarning($package) ?? 'Incompatible panel version.',
            ]);

            return;
        }

        $installer = app(StorePackageInstallService::class);

        $result = $installer->downloadAndVerify($key, $version, $expectedSha256);

        if (! $result['success']) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Update download failed: '.($result['error'] ?? 'unknown error'),
            ]);

            return;
        }

        $manifest = json_encode(['key' => $key, 'version' => $version]);
        $verified = $installer->verifyManifest((string) $manifest, $signature, config('store.public_key'));

        if (! $verified) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Update signature verification failed.',
            ]);

            return;
        }

        $this->dispatch('notify', [
            'type' => 'success',
            'message' => "Package {$key} updated from v{$previousVersion} to v{$version}. Downloaded and verified.",
        ]);
    }

    /**
     * Filtered packages based on search and category.
     *
     * @return list<array<string, mixed>>
     */
    public function getFilteredPackagesProperty(): array
    {
        $packages = $this->packages;

        if ($this->search !== '') {
            $term = strtolower($this->search);
            $packages = array_values(array_filter($packages, function (array $pkg) use ($term): bool {
                $name = strtolower($pkg['display_name'] ?? $pkg['key'] ?? '');
                $summary = strtolower($pkg['summary'] ?? '');
                $tags = array_map('strtolower', (array) ($pkg['tags'] ?? []));

                if (str_contains($name, $term) || str_contains($summary, $term)) {
                    return true;
                }

                foreach ($tags as $tag) {
                    if (str_contains($tag, $term)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        if ($this->category !== '' && $this->category !== 'all') {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return ($pkg['category'] ?? '') === $this->category;
            }));
        }

        if ($this->author !== '' && $this->author !== 'all') {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return ($pkg['author_name'] ?? '') === $this->author;
            }));
        }

        if ($this->minRating > 0) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return (float) ($pkg['rating'] ?? 0) >= $this->minRating;
            }));
        }

        if ($this->verifiedOnly) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return (bool) ($pkg['verified'] ?? false);
            }));
        }

        if ($this->freeOnly) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return (bool) ($pkg['is_free'] ?? false);
            }));
        }

        if ($this->openSourceOnly) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return in_array(strtolower((string) ($pkg['license'] ?? '')), ['mit', 'gpl', 'apache-2.0', 'bsd', 'mpl', 'isc'], true);
            }));
        }

        if ($this->paidOnly) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return ! (bool) ($pkg['is_free'] ?? false) && (float) ($pkg['price'] ?? 0) > 0;
            }));
        }

        if ($this->maxPrice !== null && $this->maxPrice >= 0) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return (float) ($pkg['price'] ?? 0) <= $this->maxPrice;
            }));
        }

        if ($this->minPrice !== null && $this->minPrice >= 0) {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return (float) ($pkg['price'] ?? 0) >= $this->minPrice;
            }));
        }

        if ($this->tag !== '' && $this->tag !== 'all') {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                $tags = array_map('strtolower', (array) ($pkg['tags'] ?? []));

                return in_array(strtolower($this->tag), $tags, true);
            }));
        }

        if ($this->license !== '' && $this->license !== 'all') {
            $packages = array_values(array_filter($packages, function (array $pkg): bool {
                return strtolower((string) ($pkg['license'] ?? '')) === strtolower($this->license);
            }));
        }

        // Sort
        usort($packages, function (array $a, array $b): int {
            $nameA = $a['display_name'] ?? $a['key'] ?? '';
            $nameB = $b['display_name'] ?? $b['key'] ?? '';
            $dateA = $a['published_at'] ?? '';
            $dateB = $b['published_at'] ?? '';

            return match ($this->sortBy) {
                'name_desc' => strcasecmp($nameB, $nameA),
                'newest' => strcmp($dateB, $dateA),
                'oldest' => strcmp($dateA, $dateB),
                'rating_desc' => (float) ($b['rating'] ?? 0) <=> (float) ($a['rating'] ?? 0),
                'rating_asc' => (float) ($a['rating'] ?? 0) <=> (float) ($b['rating'] ?? 0),
                'price_desc' => (float) ($b['price'] ?? 0) <=> (float) ($a['price'] ?? 0),
                'price_asc' => (float) ($a['price'] ?? 0) <=> (float) ($b['price'] ?? 0),
                default => strcasecmp($nameA, $nameB),
            };
        });

        return $packages;
    }

    public function showDetail(string $key): void
    {
        $catalog = app(StoreCatalogService::class);
        $detail = $catalog->packageDetail($key);

        if ($detail === null) {
            $this->dispatch('notify', [
                'type' => 'error',
                'message' => 'Could not load package details.',
            ]);

            return;
        }

        $this->detail = $detail;
    }

    public function closeDetail(): void
    {
        $this->detail = null;
    }

    /**
     * Check if a package version is compatible with the current panel version.
     */
    /** @param array<string, mixed> $package */
    public function isCompatible(array $package): bool
    {
        $panelVersion = config('store.panel_version', '2.0.0');
        $minVersion = $package['min_panel_version'] ?? null;
        $maxVersion = $package['max_panel_version'] ?? null;

        if ($minVersion && version_compare($panelVersion, $minVersion, '<')) {
            return false;
        }

        if ($maxVersion && version_compare($panelVersion, $maxVersion, '>')) {
            return false;
        }

        return true;
    }

    /**
     * Get a compatibility warning message for a package.
     */
    /** @param array<string, mixed> $package */
    public function compatibilityWarning(array $package): ?string
    {
        $panelVersion = config('store.panel_version', '2.0.0');
        $minVersion = $package['min_panel_version'] ?? null;
        $maxVersion = $package['max_panel_version'] ?? null;

        if ($minVersion && version_compare($panelVersion, $minVersion, '<')) {
            return "Requires panel version {$minVersion} or higher. Your panel is {$panelVersion}.";
        }

        if ($maxVersion && version_compare($panelVersion, $maxVersion, '>')) {
            return "Compatible up to panel version {$maxVersion}. Your panel is {$panelVersion}.";
        }

        return null;
    }

    public function selectForCompare(string $key): void
    {
        if (in_array($key, $this->compare, true)) {
            return;
        }

        if (count($this->compare) >= 2) {
            array_shift($this->compare);
        }

        $this->compare[] = $key;
    }

    public function clearCompare(): void
    {
        $this->compare = [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getComparisonPackagesProperty(): array
    {
        $result = [];

        foreach ($this->compare as $key) {
            foreach ($this->packages as $pkg) {
                if (($pkg['key'] ?? '') === $key) {
                    $result[] = $pkg;
                    break;
                }
            }
        }

        return $result;
    }

    public function requestInstall(string $key, string $version, string $expectedSha256, string $signature, ?string $minPanelVersion = null, ?string $maxPanelVersion = null, bool $isUpdate = false, ?string $previousVersion = null): void
    {
        $this->pendingInstall = [
            'key' => $key,
            'version' => $version,
            'expectedSha256' => $expectedSha256,
            'signature' => $signature,
            'minPanelVersion' => $minPanelVersion,
            'maxPanelVersion' => $maxPanelVersion,
            'isUpdate' => $isUpdate,
            'previousVersion' => $previousVersion,
        ];
    }

    public function cancelInstall(): void
    {
        $this->pendingInstall = null;
    }

    public function confirmInstall(): void
    {
        if ($this->pendingInstall === null) {
            return;
        }

        $p = $this->pendingInstall;
        $this->pendingInstall = null;

        if ($p['isUpdate']) {
            $this->update(
                $p['key'],
                $p['version'],
                $p['expectedSha256'],
                $p['signature'],
                $p['previousVersion'] ?? '',
                $p['minPanelVersion'],
                $p['maxPanelVersion']
            );
        } else {
            $this->install(
                $p['key'],
                $p['version'],
                $p['expectedSha256'],
                $p['signature'],
                $p['minPanelVersion'],
                $p['maxPanelVersion']
            );
        }
    }

    public function render(): View
    {
        return view('livewire.store-browser');
    }
}
