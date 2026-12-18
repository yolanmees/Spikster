<?php

namespace App\Services;

use App\Models\Module;
use App\Models\ModuleMenuItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

class ModuleMenuManager
{
    /**
     * @return Collection<int, ModuleMenuItem>
     */
    public function getMenuItems(string $location = 'main', bool $checkPermissions = true): Collection
    {
        $query = ModuleMenuItem::query()
            ->whereHas('module', function ($q) {
                $q->where('is_active', true);
            })
            ->active()
            ->byLocation($location)
            ->rootItems()
            ->withChildren()
            ->ordered();

        /** @var Collection<int, ModuleMenuItem> $items */
        $items = $query->get();

        if ($checkPermissions) {
            $items = $items->filter(function ($item) {
                /** @var ModuleMenuItem $item */

                return $item->hasPermission();
            });

            // Filter children by permission
            $items->each(function ($item) {
                /** @var ModuleMenuItem $item */
                if ($item->children->isNotEmpty()) {
                    $item->setRelation(
                        'children',
                        $item->children->filter(function ($child) {
                            /** @var ModuleMenuItem $child */

                            return $child->hasPermission();
                        })
                    );
                }
            });
        }

        return $items;
    }

    /**
     * @param  Collection<int|string, mixed>  $items
     * @return array<int|string, mixed>
     */
    public function buildTree(Collection $items): array
    {
        return $items->map(function ($item) {
            return [
                'id' => $item->id,
                'title' => $item->title,
                'url' => $item->getUrl(),
                'icon' => $item->icon,
                'icon_type' => $item->icon_type,
                'badge' => $this->getBadge($item),
                'target' => $item->target,
                'is_external' => $item->is_external,
                'children' => $this->buildTree($item->children),
            ];
        })->toArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBadge(ModuleMenuItem $item): ?array
    {
        if ($item->badge_type === 'none') {
            return null;
        }

        $value = $item->getBadgeValue();

        if ($value === null) {
            return null;
        }

        return [
            'type' => $item->badge_type,
            'value' => $value,
            'color' => $item->badge_color ?? 'blue',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerMenuItem(Module $module, array $data): ModuleMenuItem
    {
        // Find parent if specified
        if (isset($data['parent_title'])) {
            $parent = ModuleMenuItem::where('module_id', $module->id)
                ->where('title', $data['parent_title'])
                ->first();

            $data['parent_id'] = $parent?->id;
            unset($data['parent_title']);
        }

        // Idempotent upsert: match on stable key (module + title + parent), update the rest.
        $match = [
            'module_id' => $module->id,
            'title' => $data['title'] ?? null,
            'parent_id' => $data['parent_id'] ?? null,
        ];

        $values = array_merge(['module_id' => $module->id], $data);

        try {
            return ModuleMenuItem::updateOrCreate($match, $values);
        } catch (QueryException $e) {
            // Race condition: another request created the row between our
            // check and insert. Retry the upsert once.
            return ModuleMenuItem::updateOrCreate($match, $values);
        }
    }

    public function unregisterMenuItems(Module $module): void
    {
        ModuleMenuItem::where('module_id', $module->id)->delete();
    }

    /**
     * @return array<string, string>
     */
    public function getMenuLocations(): array
    {
        return [
            'main' => 'Main Navigation',
            'admin' => 'Admin Panel',
            'user' => 'User Dropdown',
            'footer' => 'Footer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getBadgeTypes(): array
    {
        return [
            'none' => 'No Badge',
            'count' => 'Count Badge',
            'text' => 'Text Badge',
            'dot' => 'Dot Badge',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getIconTypes(): array
    {
        return [
            'heroicon' => 'Heroicon',
            'fontawesome' => 'Font Awesome',
            'custom' => 'Custom Icon',
        ];
    }
}
