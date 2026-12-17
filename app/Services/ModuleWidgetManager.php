<?php

namespace App\Services;

use App\Models\Module;
use App\Models\ModuleWidget;
use Illuminate\Support\Collection;

class ModuleWidgetManager
{
    /**
     * @return Collection<int, ModuleWidget>
     */
    public function getActiveWidgets(bool $checkPermissions = true): Collection
    {
        $query = ModuleWidget::query()
            ->whereHas('module', function ($q) {
                $q->where('is_active', true);
            })
            ->active()
            ->ordered();

        $widgets = $query->get();

        if ($checkPermissions) {
            $widgets = $widgets->filter(fn ($widget) => $widget->hasPermission());
        }

        return $widgets;
    }

    public function renderWidget(ModuleWidget $widget): string
    {
        if (! class_exists($widget->component_class)) {
            return "<div class='text-red-500'>Widget component not found: {$widget->component_class}</div>";
        }

        try {
            $component = app($widget->component_class);

            if (! is_object($component)) {
                return "<div class='text-red-500'>Widget component not found: {$widget->component_class}</div>";
            }

            if (method_exists($component, 'render')) {
                return $component->render()->render();
            }

            return $component instanceof \Stringable ? (string) $component : get_class($component);
        } catch (\Exception $e) {
            return "<div class='text-red-500'>Error rendering widget: {$e->getMessage()}</div>";
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerWidget(Module $module, array $data): ModuleWidget
    {
        // Idempotent upsert: match on stable key (module + widget_key), update the rest.
        return ModuleWidget::updateOrCreate(
            ['module_id' => $module->id, 'widget_key' => $data['key']],
            [
                'module_id' => $module->id,
                'widget_key' => $data['key'],
                'widget_name' => $data['name'],
                'component_class' => $data['component'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'icon' => $data['icon'] ?? null,
                'width' => $data['width'] ?? 'half',
                'height' => $data['height'] ?? 'medium',
                'order_index' => $data['order'] ?? 0,
                'permission' => $data['permission'] ?? null,
                'config' => $data['config'] ?? null,
            ]
        );
    }

    public function unregisterWidgets(Module $module): void
    {
        ModuleWidget::where('module_id', $module->id)->delete();
    }

    public function toggleWidget(ModuleWidget $widget): bool
    {
        $widget->update(['is_active' => ! $widget->is_active]);

        return $widget->is_active;
    }

    /**
     * @param  Collection<int, ModuleWidget>  $widgets
     * @return array<int, array<string, mixed>>
     */
    public function getWidgetGrid(Collection $widgets): array
    {
        return $widgets->map(function ($widget) {
            return [
                'id' => $widget->id,
                'key' => $widget->widget_key,
                'title' => $widget->title,
                'description' => $widget->description,
                'icon' => $widget->icon,
                'width' => $widget->width,
                'height' => $widget->height,
                'widthClass' => $widget->getWidthClass(),
                'heightClass' => $widget->getHeightClass(),
                'component' => $widget->component_class,
                'config' => $widget->config,
            ];
        })->toArray();
    }

    /**
     * @return array<string, string>
     */
    public function getWidthOptions(): array
    {
        return [
            'quarter' => '1/4 Width (3 columns)',
            'half' => '1/2 Width (6 columns)',
            'three-quarter' => '3/4 Width (9 columns)',
            'full' => 'Full Width (12 columns)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getHeightOptions(): array
    {
        return [
            'small' => 'Small (12rem)',
            'medium' => 'Medium (16rem)',
            'large' => 'Large (24rem)',
            'auto' => 'Auto Height',
        ];
    }
}
