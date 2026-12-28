<?php

namespace App\Livewire;

use App\Models\ModuleMarketplace;
use App\Models\StoreSearchSynonym;
use App\Services\ModuleCatalogStatsService;
use App\Services\ModuleManifestValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

class ModuleStoreAdmin extends Component
{
    /**
     * @var array<string, string> Tag input per package id.
     */
    public array $tagDrafts = [];

    /**
     * @var array<string, string> Category input per package id.
     */
    public array $categoryDrafts = [];

    /**
     * @var array<string, string>
     */
    public array $newPackage = [
        'package_name' => '',
        'display_name' => '',
        'description' => '',
        'author' => '',
        'version' => '',
        'category' => '',
        'license_type' => 'free',
        'repository_url' => '',
        'documentation_url' => '',
        'demo_url' => '',
    ];

    public string $screenshotDraft = '';

    /**
     * @var array<string, string>
     */
    /** @var array<string, mixed> */
    public array $editPackage = [];

    /** @var list<string> */
    public array $manifestErrors = [];

    public ?string $editingId = null;

    /**
     * @var list<string>
     */
    public array $licenseTypes = ['free', 'paid', 'freemium', 'open-source'];

    public string $synonymTerm = '';

    public string $synonymValue = '';

    public function addSynonym(): void
    {
        $this->authorize('server.configure');

        $data = $this->validate([
            'synonymTerm' => ['required', 'string', 'max:255'],
            'synonymValue' => ['required', 'string', 'max:255'],
        ]);

        StoreSearchSynonym::query()->firstOrCreate([
            'term' => strtolower(trim($data['synonymTerm'])),
            'synonym' => strtolower(trim($data['synonymValue'])),
        ]);

        $this->synonymTerm = '';
        $this->synonymValue = '';
    }

    public function deleteSynonym(string $id): void
    {
        $this->authorize('server.configure');

        StoreSearchSynonym::query()->where('id', $id)->delete();
    }

    public function toggleActive(string $id): void
    {
        $this->toggle($id, 'is_active');
    }

    public function toggleFeatured(string $id): void
    {
        $this->toggle($id, 'is_featured');
    }

    public function toggleVerified(string $id): void
    {
        $this->toggle($id, 'is_verified');
    }

    public function setCategory(string $id): void
    {
        $this->authorize('server.configure');

        $category = strtolower(trim($this->categoryDrafts[$id] ?? ''));

        $package = ModuleMarketplace::query()->findOrFail($id);
        $package->category = $category === '' ? null : $category;
        $package->save();

        $this->categoryDrafts[$id] = '';
    }

    public function addTag(string $id): void
    {
        $this->authorize('server.configure');

        $tag = strtolower(trim($this->tagDrafts[$id] ?? ''));

        if ($tag === '') {
            return;
        }

        $package = ModuleMarketplace::query()->findOrFail($id);
        $tags = $package->tags ?? [];

        if (! in_array($tag, $tags, true)) {
            $tags[] = $tag;
            $package->tags = $tags;
            $package->save();
        }

        $this->tagDrafts[$id] = '';
    }

    public function removeTag(string $id, string $tag): void
    {
        $this->authorize('server.configure');

        $package = ModuleMarketplace::query()->findOrFail($id);
        $package->tags = array_values(array_filter($package->tags ?? [], fn (string $item): bool => $item !== $tag));
        $package->save();
    }

    public function createPackage(): void
    {
        $this->authorize('server.configure');

        $this->manifestErrors = [];
        $validation = app(ModuleManifestValidator::class)->validate($this->newPackage);

        if (! $validation['valid']) {
            $this->manifestErrors = $validation['errors'];

            return;
        }

        $validated = $this->validate($this->packageRules(true));
        $data = $validated['newPackage'] ?? $this->newPackage;

        $slug = Str::slug($data['package_name']);
        $baseSlug = $slug;
        $suffix = 2;
        while (ModuleMarketplace::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        ModuleMarketplace::query()->create([
            'package_name' => $data['package_name'],
            'display_name' => $data['display_name'],
            'slug' => $slug,
            'description' => $data['description'],
            'author' => $data['author'],
            'version' => $data['version'],
            'category' => $data['category'] !== '' ? strtolower($data['category']) : null,
            'license_type' => $data['license_type'],
            'repository_url' => ($data['repository_url'] ?? '') ?: null,
            'documentation_url' => ($data['documentation_url'] ?? '') ?: null,
            'demo_url' => ($data['demo_url'] ?? '') ?: null,
            'is_active' => true,
        ]);

        $this->newPackage = ['package_name' => '', 'display_name' => '', 'description' => '', 'author' => '', 'version' => '', 'category' => '', 'license_type' => 'free', 'repository_url' => '', 'documentation_url' => '', 'demo_url' => ''];

        $this->dispatch('notify', ['type' => 'success', 'message' => 'Package added successfully']);
    }

    public function startEdit(string $id): void
    {
        $package = ModuleMarketplace::query()->findOrFail($id);

        $this->editingId = $id;
        $this->manifestErrors = [];
        $this->editPackage = [
            'display_name' => $package->display_name,
            'description' => $package->description,
            'author' => $package->author,
            'version' => (string) $package->version,
            'category' => $package->category ?? '',
            'license_type' => $package->license_type,
            'repository_url' => $package->repository_url ?? '',
            'documentation_url' => $package->documentation_url ?? '',
            'demo_url' => $package->demo_url ?? '',
        ];
        $this->screenshotDraft = '';
    }

    public function saveEdit(): void
    {
        $this->authorize('server.configure');

        if ($this->editingId === null) {
            return;
        }

        $package = ModuleMarketplace::query()->findOrFail($this->editingId);

        $this->manifestErrors = [];
        $validation = app(ModuleManifestValidator::class)->validate(array_merge(
            ['package_name' => $package->package_name],
            $this->editPackage
        ));

        if (! $validation['valid']) {
            $this->manifestErrors = $validation['errors'];

            return;
        }

        $validated = $this->validate($this->packageRules(false));
        $data = $validated['editPackage'] ?? $this->editPackage;

        $package = ModuleMarketplace::query()->findOrFail($this->editingId);
        $package->update([
            'display_name' => $data['display_name'],
            'description' => $data['description'],
            'author' => $data['author'],
            'version' => $data['version'],
            'category' => $data['category'] !== '' ? strtolower($data['category']) : null,
            'license_type' => $data['license_type'],
            'repository_url' => ($data['repository_url'] ?? '') ?: null,
            'documentation_url' => ($data['documentation_url'] ?? '') ?: null,
            'demo_url' => ($data['demo_url'] ?? '') ?: null,
        ]);

        $this->editingId = null;
        $this->editPackage = [];

        $this->dispatch('notify', ['type' => 'success', 'message' => 'Package updated successfully']);
    }

    public function addScreenshot(): void
    {
        $this->authorize('server.configure');

        if ($this->editingId === null) {
            return;
        }

        $this->validate(['screenshotDraft' => ['required', 'url', 'max:255']]);

        $package = ModuleMarketplace::query()->findOrFail($this->editingId);
        $shots = $package->screenshots ?? [];
        $url = trim($this->screenshotDraft);

        if (! in_array($url, $shots, true)) {
            $shots[] = $url;
            $package->screenshots = $shots;
            $package->save();
        }

        $this->screenshotDraft = '';
    }

    public function removeScreenshot(string $url): void
    {
        $this->authorize('server.configure');

        if ($this->editingId === null) {
            return;
        }

        $package = ModuleMarketplace::query()->findOrFail($this->editingId);
        $package->screenshots = array_values(array_filter($package->screenshots ?? [], fn (string $item): bool => $item !== $url));
        $package->save();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editPackage = [];
    }

    /**
     * @return array<string, mixed> Validation rules for the package forms.
     */
    private function packageRules(bool $creating): array
    {
        $prefix = $creating ? 'newPackage' : 'editPackage';

        $rules = [
            $prefix.'.display_name' => ['required', 'string', 'max:255'],
            $prefix.'.description' => ['required', 'string'],
            $prefix.'.author' => ['required', 'string', 'max:255'],
            $prefix.'.version' => ['required', 'string', 'max:64'],
            $prefix.'.category' => ['nullable', 'string', 'max:255'],
            $prefix.'.license_type' => ['required', 'in:'.implode(',', $this->licenseTypes)],
            $prefix.'.repository_url' => ['nullable', 'url', 'max:255'],
            $prefix.'.documentation_url' => ['nullable', 'url', 'max:255'],
            $prefix.'.demo_url' => ['nullable', 'url', 'max:255'],
        ];

        if ($creating) {
            $rules[$prefix.'.package_name'] = ['required', 'string', 'regex:/^[a-z0-9][a-z0-9\-_]*$/', 'unique:module_marketplace,package_name'];
        }

        return $rules;
    }

    public function render(): View
    {
        return view('livewire.module-store-admin', [
            'packages' => ModuleMarketplace::query()->orderBy('display_name')->get(),
            'catalogStats' => app(ModuleCatalogStatsService::class)->summary(),
            'synonyms' => StoreSearchSynonym::query()->orderBy('term')->orderBy('synonym')->get(),
            'categoryCounts' => $this->categoryCounts(),
            'licenseCounts' => $this->licenseCounts(),
            'statusCounts' => $this->statusCounts(),
            'authorCounts' => $this->authorCounts(),
            'topDownloads' => $this->topDownloads(),
        ]);
    }

    /**
     * Top five packages by download count.
     *
     * @return array<int, array{name: string, downloads: int}>
     */
    private function topDownloads(): array
    {
        return ModuleMarketplace::query()
            ->orderByDesc('downloads')
            ->orderBy('display_name')
            ->take(5)
            ->get()
            ->map(fn (ModuleMarketplace $item): array => [
                'name' => $item->display_name,
                'downloads' => (int) $item->downloads,
            ])
            ->all();
    }

    /**
     * Package counts per author, most packages first.
     *
     * @return array<int, array{author: string, packages: int, rating_avg: float|null, ratings: int}>
     */
    private function authorCounts(): array
    {
        return ModuleMarketplace::query()
            ->selectRaw('author as author_name, COUNT(*) as packages_count, AVG(CASE WHEN rating_count > 0 THEN rating END) as rating_avg, SUM(rating_count) as ratings_sum')
            ->groupBy('author_name')
            ->orderByDesc('packages_count')
            ->orderBy('author_name')
            ->get()
            ->map(fn (ModuleMarketplace $item): array => [
                'author' => (string) $item->getAttribute('author_name'),
                'packages' => (int) $item->getAttribute('packages_count'),
                'rating_avg' => ($avg = $item->getAttribute('rating_avg')) !== null ? round((float) $avg, 1) : null,
                'ratings' => (int) ($item->getAttribute('ratings_sum') ?? 0),
            ])
            ->all();
    }

    /**
     * Package counts per active status.
     *
     * @return array<int, array{status: string, packages: int}>
     */
    private function statusCounts(): array
    {
        $counts = ModuleMarketplace::query()
            ->selectRaw('is_active, COUNT(*) as packages_count')
            ->groupBy('is_active')
            ->get()
            ->map(fn (ModuleMarketplace $item): array => [
                'status' => $item->is_active ? 'Active' : 'Inactive',
                'packages' => (int) $item->getAttribute('packages_count'),
            ])
            ->all();

        $byStatus = [];
        foreach ($counts as $row) {
            $byStatus[$row['status']] = $row;
        }

        return [
            $byStatus['Active'] ?? ['status' => 'Active', 'packages' => 0],
            $byStatus['Inactive'] ?? ['status' => 'Inactive', 'packages' => 0],
        ];
    }

    /**
     * Package counts per licence type, most packages first.
     *
     * @return array<int, array{license: string, packages: int, rating_avg: float|null, ratings: int}>
     */
    private function licenseCounts(): array
    {
        return ModuleMarketplace::query()
            ->selectRaw('license_type as license_name, COUNT(*) as packages_count, AVG(CASE WHEN rating_count > 0 THEN rating END) as rating_avg, SUM(rating_count) as ratings_sum')
            ->groupBy('license_name')
            ->orderByDesc('packages_count')
            ->orderBy('license_name')
            ->get()
            ->map(fn (ModuleMarketplace $item): array => [
                'license' => (string) $item->getAttribute('license_name'),
                'packages' => (int) $item->getAttribute('packages_count'),
                'rating_avg' => ($avg = $item->getAttribute('rating_avg')) !== null ? round((float) $avg, 1) : null,
                'ratings' => (int) ($item->getAttribute('ratings_sum') ?? 0),
            ])
            ->all();
    }

    /**
     * Package counts per category, Uncategorized last.
     *
     * @return array<int, array{category: string, packages: int, downloads: int, rating_avg: float|null, ratings: int}>
     */
    private function categoryCounts(): array
    {
        $counts = ModuleMarketplace::query()
            ->selectRaw('COALESCE(category, ?) as category_name, COUNT(*) as packages_count, SUM(downloads) as downloads_sum, AVG(CASE WHEN rating_count > 0 THEN rating END) as rating_avg, SUM(rating_count) as ratings_sum', ['Uncategorized'])
            ->groupBy('category_name')
            ->orderByDesc('packages_count')
            ->orderBy('category_name')
            ->get()
            ->map(fn (ModuleMarketplace $item): array => [
                'category' => (string) $item->getAttribute('category_name'),
                'packages' => (int) $item->getAttribute('packages_count'),
                'downloads' => (int) ($item->getAttribute('downloads_sum') ?? 0),
                'rating_avg' => ($avg = $item->getAttribute('rating_avg')) !== null ? round((float) $avg, 1) : null,
                'ratings' => (int) ($item->getAttribute('ratings_sum') ?? 0),
            ])
            ->all();

        usort($counts, function (array $a, array $b): int {
            $aUncategorized = $a['category'] === 'Uncategorized';
            $bUncategorized = $b['category'] === 'Uncategorized';

            if ($aUncategorized !== $bUncategorized) {
                return $aUncategorized ? 1 : -1;
            }

            return $b['packages'] <=> $a['packages'];
        });

        return $counts;
    }

    private function toggle(string $id, string $field): void
    {
        $this->authorize('server.configure');

        $package = ModuleMarketplace::query()->findOrFail($id);
        $package->{$field} = ! $package->{$field};
        $package->save();
    }
}
