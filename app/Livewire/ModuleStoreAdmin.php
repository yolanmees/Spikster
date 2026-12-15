<?php

namespace App\Livewire;

use App\Models\ModuleMarketplace;
use Illuminate\Contracts\View\View;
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

    public function render(): View
    {
        return view('livewire.module-store-admin', [
            'packages' => ModuleMarketplace::query()->orderBy('display_name')->get(),
        ]);
    }

    private function toggle(string $id, string $field): void
    {
        $this->authorize('server.configure');

        $package = ModuleMarketplace::query()->findOrFail($id);
        $package->{$field} = ! $package->{$field};
        $package->save();
    }
}
