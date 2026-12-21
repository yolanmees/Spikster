<?php

namespace Modules\WordPress\Providers;

use App\Models\Module;
use App\Services\ModuleMenuManager;
use App\Services\ModuleRegistry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\WordPress\Livewire\PluginManager;
use Modules\WordPress\Livewire\ThemeManager;
use Modules\WordPress\Livewire\UpdatesManager;
use Modules\WordPress\Services\WordPressBadgeService;
use Modules\WordPress\Services\WordPressInstallationService;
use Modules\WordPress\Services\WordPressOrgService;
use Modules\WordPress\Services\WPCLIService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Spatie\Permission\Models\Permission;

class WordPressServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'WordPress';

    protected string $nameLower = 'wordpress';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));

        // Register Livewire components
        $this->registerLivewireComponents();

        // Register module in Spikster Module System
        $this->registerModule();
        $this->registerMenuItems();
        $this->registerPermissions();
    }

    /**
     * Register Livewire components.
     */
    protected function registerLivewireComponents(): void
    {
        if (! class_exists(Livewire::class)) {
            return;
        }

        Livewire::component('wordpress::theme-manager', ThemeManager::class);
        Livewire::component('wordpress::plugin-manager', PluginManager::class);
        Livewire::component('wordpress::updates-manager', UpdatesManager::class);
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        // Register services
        $this->app->singleton(WordPressInstallationService::class);
        $this->app->singleton(WPCLIService::class);
        $this->app->singleton(WordPressOrgService::class);
    }

    /**
     * Register this module in the Spikster Module System.
     */
    protected function registerModule(): void
    {
        if (! app()->bound(ModuleRegistry::class)) {
            return;
        }

        try {
            $registry = app(ModuleRegistry::class);
            $registry->register('wordpress');
        } catch (\Exception $e) {
            \Log::warning('Failed to register WordPress module: '.$e->getMessage());
        }
    }

    /**
     * Register menu items for WordPress module.
     */
    protected function registerMenuItems(): void
    {
        try {
            $menuManager = app(ModuleMenuManager::class);
            $module = Module::where('alias', 'wordpress')->first();

            if (! $module) {
                return;
            }

            // Main WordPress menu item
            $menuManager->registerMenuItem($module, [
                'title' => 'WordPress',
                'route_name' => 'wordpress.overview',
                'icon' => '<svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M7.2 8.2 9.4 16l2.6-6.8L14.6 16l2.2-7.8"/></svg>',
                'icon_type' => 'heroicon',
                'permission' => 'wordpress.view',
                'order_index' => 10,
                'menu_location' => 'main',
                'badge_type' => 'count',
                'badge_source' => WordPressBadgeService::class.'@getPendingUpdatesCount',
                'badge_color' => 'blue',
            ]);

        } catch (\Exception $e) {
            \Log::warning('Failed to register WordPress menu items: '.$e->getMessage());
        }
    }

    /**
     * Register permissions for WordPress module.
     */
    protected function registerPermissions(): void
    {
        if (! class_exists(Permission::class)) {
            return;
        }

        try {
            $permissions = [
                'wordpress.view' => 'View WordPress installations',
                'wordpress.create' => 'Create WordPress installations',
                'wordpress.update' => 'Update WordPress installations',
                'wordpress.delete' => 'Delete WordPress installations',
                'wordpress.manage-themes' => 'Manage WordPress themes',
                'wordpress.manage-plugins' => 'Manage WordPress plugins',
                'wordpress.manage-updates' => 'Manage WordPress updates',
            ];

            foreach ($permissions as $name => $description) {
                Permission::firstOrCreate(
                    ['name' => $name],
                    ['guard_name' => 'web']
                );
            }
        } catch (\Exception $e) {
            \Log::warning('Failed to register WordPress permissions: '.$e->getMessage());
        }
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        // $this->commands([]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        // $this->app->booted(function () {
        //     $schedule = $this->app->make(Schedule::class);
        //     $schedule->command('inspire')->hourly();
        // });
    }

    /**
     * Register translations.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->nameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->nameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->name, 'lang'), $this->nameLower);
            $this->loadJsonTranslationsFrom(module_path($this->name, 'lang'));
        }
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $configPath = module_path($this->name, config('modules.paths.generator.config.path'));

        if (is_dir($configPath)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($configPath));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $config = str_replace($configPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $config_key = str_replace([DIRECTORY_SEPARATOR, '.php'], ['.', ''], $config);
                    $segments = explode('.', $this->nameLower.'.'.$config_key);

                    // Remove duplicated adjacent segments
                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);

                    $this->publishes([$file->getPathname() => config_path($config)], 'config');
                    $this->merge_config_from($file->getPathname(), $key);
                }
            }
        }
    }

    /**
     * Merge config from the given path recursively.
     */
    protected function merge_config_from(string $path, string $key): void
    {
        $existing = config($key, []);
        $module_config = require $path;

        config([$key => array_replace_recursive($existing, $module_config)]);
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);

        Blade::componentNamespace(config('modules.namespace').'\\'.$this->name.'\\View\\Components', $this->nameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->nameLower)) {
                $paths[] = $path.'/modules/'.$this->nameLower;
            }
        }

        return $paths;
    }
}
