<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\ModuleMarketplace;
use App\Services\CompatibilityService;
use App\Services\ModuleCatalogStatsService;
use App\Services\ModuleConflictService;
use App\Services\ModuleManifestValidator;
use App\Services\ModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function __construct(
        protected ModuleRegistry $registry,
        protected CompatibilityService $compatibility,
        protected ModuleManifestValidator $manifestValidator,
        protected ModuleCatalogStatsService $catalogStats,
        protected ModuleConflictService $conflicts
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Module::query()
            ->with(['settings', 'dependencies', 'menuItems', 'widgets', 'hooks', 'permissions'])
            ->ordered();

        if ($request->has('category')) {
            $query->byCategory($request->category);
        }

        if ($request->boolean('active_only')) {
            $query->active();
        }

        if ($request->boolean('installed_only')) {
            $query->installed();
        }

        $modules = $query->get();

        return response()->json([
            'success' => true,
            'modules' => $modules->map(fn (Module $module) => [
                'id' => $module->id,
                'name' => $module->name,
                'alias' => $module->alias,
                'description' => $module->description,
                'version' => $module->version,
                'author' => $module->author,
                'category' => $module->category,
                'icon' => $module->icon,
                'color' => $module->color,
                'priority' => $module->priority,
                'is_active' => $module->is_active,
                'is_core' => $module->is_core,
                'is_installed' => $module->is_installed,
                'can_disable' => $module->canBeDisabled(),
                'health' => [
                    'status' => $module->health_status,
                    'data' => $module->health_data,
                    'last_checked' => $module->last_checked_at?->diffForHumans(),
                ],
                'installed_at' => $module->installed_at?->format('Y-m-d H:i:s'),
                'installed_by' => $module->installedBy?->name,
                'stats' => [
                    'settings_count' => $module->settings->count(),
                    'dependencies_count' => $module->dependencies->count(),
                    'menu_items_count' => $module->menuItems->count(),
                    'widgets_count' => $module->widgets->count(),
                    'hooks_count' => $module->hooks->count(),
                    'permissions_count' => $module->permissions->count(),
                ],
            ]),
        ]);
    }

    public function show(Module $module): JsonResponse
    {
        $module->load([
            'settings',
            'dependencies.requiredModule',
            'dependents.module',
            'menuItems.children',
            'widgets',
            'hooks',
            'permissions.permission',
            'installedBy',
        ]);

        return response()->json([
            'success' => true,
            'module' => [
                'id' => $module->id,
                'name' => $module->name,
                'alias' => $module->alias,
                'description' => $module->description,
                'version' => $module->version,
                'author' => $module->author,
                'category' => $module->category,
                'icon' => $module->icon,
                'color' => $module->color,
                'priority' => $module->priority,
                'is_active' => $module->is_active,
                'is_core' => $module->is_core,
                'is_installed' => $module->is_installed,
                'can_disable' => $module->canBeDisabled(),
                'metadata' => $module->metadata,
                'health' => [
                    'status' => $module->health_status,
                    'data' => $module->health_data,
                    'last_checked' => $module->last_checked_at,
                ],
                'installed_at' => $module->installed_at,
                'installed_by' => $module->installedBy?->only(['id', 'name', 'email']),
                'settings' => $module->settings,
                'dependencies' => $module->dependencies,
                'dependents' => $module->dependents,
                'menu_items' => $module->menuItems,
                'widgets' => $module->widgets,
                'hooks' => $module->hooks,
                'permissions' => $module->permissions,
            ],
        ]);
    }

    public function discover(): JsonResponse
    {
        $this->authorize('server.configure');

        try {
            $discovered = $this->registry->discover();

            return response()->json([
                'success' => true,
                'discovered' => $discovered,
                'message' => 'Found '.count($discovered).' module(s)',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to discover modules: '.$e->getMessage(),
            ], 500);
        }
    }

    public function install(Request $request): JsonResponse
    {
        $this->authorize('server.configure');

        $request->validate([
            'alias' => 'required|string',
        ]);

        try {
            $module = $this->registry->register($request->alias);

            return response()->json([
                'success' => true,
                'module' => $module,
                'message' => "Module {$module->name} installed successfully",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to install module: '.$e->getMessage(),
            ], 500);
        }
    }

    public function enable(Module $module): JsonResponse
    {
        $this->authorize('server.configure');

        try {
            $this->registry->enable($module);

            return response()->json([
                'success' => true,
                'module' => $module->fresh(),
                'message' => "Module {$module->name} enabled successfully",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to enable module: '.$e->getMessage(),
            ], 400);
        }
    }

    public function disable(Module $module): JsonResponse
    {
        $this->authorize('server.configure');

        try {
            $this->registry->disable($module);

            return response()->json([
                'success' => true,
                'module' => $module->fresh(),
                'message' => "Module {$module->name} disabled successfully",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to disable module: '.$e->getMessage(),
            ], 400);
        }
    }

    public function checkHealth(Module $module): JsonResponse
    {
        try {
            $health = $this->registry->checkHealth($module);

            return response()->json([
                'success' => true,
                'health' => $health,
                'module' => ($module->fresh() ?? $module)->only(['health_status', 'health_data', 'last_checked_at']),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to check module health: '.$e->getMessage(),
            ], 500);
        }
    }

    public function checkDependencies(Module $module): JsonResponse
    {
        try {
            $unsatisfied = $this->registry->checkDependencies($module);

            return response()->json([
                'success' => true,
                'satisfied' => empty($unsatisfied),
                'unsatisfied' => $unsatisfied,
                'dependencies' => $module->dependencies()->with('requiredModule')->get(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to check dependencies: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Check whether a catalog package is compatible with this panel.
     *
     * @OA\Get(
     *     path="/modules/compatibility/{package}",
     *     summary="Check package compatibility",
     *     description="Runs the public compatibility checks for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Compatibility result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="package", type="string", example="demo"),
     *             @OA\Property(property="compatible", type="boolean", example=true),
     *             @OA\Property(property="checks", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function compatibility(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        $result = $this->compatibility->check($marketplace);

        return response()->json([
            'success' => true,
            'package' => $marketplace->package_name,
            'compatible' => $result['compatible'],
            'checks' => $result['checks'],
        ]);
    }

    /**
     * Validate a module manifest.
     *
     * @OA\Post(
     *     path="/modules/validate-manifest",
     *     summary="Validate a module manifest",
     *     description="Checks the required fields and shape of a module manifest.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="manifest", type="object", required={"package_name","display_name","version","author"})
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Validation result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="valid", type="boolean", example=true),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="string"))
     *         )
     *     )
     * )
     */
    public function validateManifest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'manifest' => ['present', 'array'],
        ]);

        $result = $this->manifestValidator->validate($validated['manifest']);

        return response()->json([
            'success' => true,
            'valid' => $result['valid'],
            'errors' => $result['errors'],
        ]);
    }

    /**
     * Get public catalog statistics.
     *
     * @OA\Get(
     *     path="/modules/stats",
     *     summary="Get catalog statistics",
     *     description="Returns public catalog totals, downloads, ratings and category counts.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Catalog statistics",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="stats", type="object")
     *         )
     *     )
     * )
     */
    public function stats(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'stats' => $this->catalogStats->summary(),
        ]);
    }

    /**
     * Check conflicts for a catalog package.
     *
     * @OA\Get(
     *     path="/modules/{package}/conflicts",
     *     summary="Check package conflicts",
     *     description="Checks installed module and dependency conflicts for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Conflict result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="has_conflicts", type="boolean", example=false),
     *             @OA\Property(property="conflicts", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function conflicts(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        $result = $this->conflicts->check($marketplace);

        return response()->json([
            'success' => true,
            'has_conflicts' => $result['has_conflicts'],
            'conflicts' => $result['conflicts'],
        ]);
    }

    /**
     * List public developer tools for app store packages.
     *
     * @OA\Get(
     *     path="/modules/developer-tools",
     *     summary="List developer tools",
     *     description="Returns the public CLI and API tools available for app store developers.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Developer tools",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="tools", type="array", @OA\Items(type="string"))
     *         )
     *     )
     * )
     */
    public function developerTools(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'tools' => [
                'module:scaffold',
                'module:validate-manifest',
                'module:doctor',
                'module:compare',
                'module:outdated',
                'module:installed',
                'module:details',
                'module:license',
                'module:search',
                'module:export',
                'module:history',
                'module:categories',
                'module:changelog',
                'module:tags',
                'module:authors',
                'module:recommendations',
                'module:compatibility-check',
                'module:check-conflicts',
                'module:compatibility',
                'module:catalog-stats',
            ],
        ]);
    }

    /**
     * Run compatibility and conflict checks for one catalog package.
     *
     * @OA\Get(
     *     path="/modules/{package}/doctor",
     *     summary="Run package doctor checks",
     *     description="Runs compatibility and conflict checks for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Doctor result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="compatible", type="boolean", example=true),
     *             @OA\Property(property="has_conflicts", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function doctor(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        $compatibilityResult = $this->compatibility->check($marketplace);
        $conflictResult = $this->conflicts->check($marketplace);

        return response()->json([
            'success' => true,
            'package' => $marketplace->package_name,
            'compatible' => $compatibilityResult['compatible'],
            'checks' => $compatibilityResult['checks'],
            'has_conflicts' => $conflictResult['has_conflicts'],
            'conflicts' => $conflictResult['conflicts'],
        ]);
    }

    /**
     * List installed modules that are outdated compared to the catalog.
     *
     * @OA\Get(
     *     path="/modules/outdated",
     *     summary="List outdated installed modules",
     *     description="Returns installed modules whose catalog version is newer.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Outdated modules",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="outdated", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function outdated(): JsonResponse
    {
        $installed = Module::query()
            ->where('is_installed', true)
            ->get();

        $outdated = [];

        foreach ($installed as $module) {
            $package = ModuleMarketplace::query()
                ->where('slug', $module->alias)
                ->orWhere('package_name', $module->alias)
                ->first();

            if (! $package || ! $package->version || ! $module->version) {
                continue;
            }

            if (version_compare($package->version, (string) $module->version, '>')) {
                $outdated[] = [
                    'module' => $module->name,
                    'alias' => $module->alias,
                    'installed' => (string) $module->version,
                    'latest' => (string) $package->version,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'outdated' => $outdated,
        ]);
    }

    /**
     * List installed modules with version and status.
     *
     * @OA\Get(
     *     path="/modules/installed",
     *     summary="List installed modules",
     *     description="Returns installed modules with version and status.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Installed modules",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="modules", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function installed(): JsonResponse
    {
        $modules = Module::query()
            ->where('is_installed', true)
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'modules' => $modules->map(fn (Module $module): array => [
                'name' => $module->name,
                'alias' => $module->alias,
                'version' => $module->version,
                'is_active' => $module->is_active,
                'health_status' => $module->health_status,
            ]),
        ]);
    }

    /**
     * Show manifest details for one catalog package.
     *
     * @OA\Get(
     *     path="/modules/{package}/details",
     *     summary="Show package details",
     *     description="Returns public manifest details for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Package details",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="package", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function details(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'package' => [
                'package_name' => $marketplace->package_name,
                'slug' => $marketplace->slug,
                'display_name' => $marketplace->display_name,
                'description' => $marketplace->description,
                'author' => $marketplace->author,
                'version' => $marketplace->version,
                'license_type' => $marketplace->license_type,
                'category' => $marketplace->category,
                'rating' => $marketplace->rating,
                'rating_count' => $marketplace->rating_count,
                'downloads' => $marketplace->downloads,
                'is_verified' => $marketplace->is_verified,
                'is_active' => $marketplace->is_active,
                'compatibility' => $marketplace->compatibility,
            ],
        ]);
    }

    /**
     * Show the license of one catalog package.
     *
     * @OA\Get(
     *     path="/modules/{package}/license",
     *     summary="Show package license",
     *     description="Returns the public license type for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Package license",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="license", type="string", example="free")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function license(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'package' => $marketplace->package_name,
            'license' => $marketplace->license_type ?? '-',
        ]);
    }

    /**
     * Run compatibility checks for one catalog package via API.
     *
     * @OA\Get(
     *     path="/modules/{package}/compatibility-check",
     *     summary="Run compatibility checks",
     *     description="Runs public compatibility checks for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Compatibility result",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="compatible", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function compatibilityCheck(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        $result = $this->compatibility->check($marketplace);

        return response()->json([
            'success' => true,
            'package' => $marketplace->package_name,
            'compatible' => $result['compatible'],
            'checks' => $result['checks'],
        ]);
    }

    /**
     * Search the catalog by term and optional category.
     *
     * @OA\Get(
     *     path="/modules/search",
     *     summary="Search catalog packages",
     *     description="Searches active catalog packages by term and optional category.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="term",
     *         in="query",
     *         required=true,
     *         description="Search term",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="category",
     *         in="query",
     *         required=false,
     *         description="Filter by category",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Search results",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="packages", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function search(Request $request): JsonResponse
    {
        $term = (string) $request->query('term', '');
        $category = $request->query('category');

        $query = ModuleMarketplace::query()->active();

        if (is_string($category) && $category !== '') {
            $query->where('category', $category);
        }

        $packages = $query->get()->filter(function (ModuleMarketplace $package) use ($term): bool {
            $haystack = strtolower(implode(' ', [
                $package->display_name,
                $package->package_name,
                $package->slug,
                (string) $package->description,
                (string) $package->author,
            ]));

            return $term === '' || str_contains($haystack, strtolower($term));
        })->values();

        return response()->json([
            'success' => true,
            'packages' => $packages->map(fn (ModuleMarketplace $package) => [
                'package_name' => $package->package_name,
                'display_name' => $package->display_name,
                'slug' => $package->slug,
                'version' => $package->version,
                'category' => $package->category,
                'rating' => $package->rating,
            ]),
        ]);
    }

    /**
     * Export the active catalog to JSON.
     *
     * @OA\Get(
     *     path="/modules/export",
     *     summary="Export catalog",
     *     description="Returns the active catalog as JSON.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Catalog export",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="packages", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function export(): JsonResponse
    {
        $packages = ModuleMarketplace::query()
            ->active()
            ->orderBy('package_name')
            ->get()
            ->map(fn (ModuleMarketplace $package): array => [
                'package_name' => $package->package_name,
                'slug' => $package->slug,
                'display_name' => $package->display_name,
                'description' => $package->description,
                'author' => $package->author,
                'version' => $package->version,
                'license_type' => $package->license_type,
                'category' => $package->category,
                'rating' => $package->rating,
                'downloads' => $package->downloads,
                'is_verified' => $package->is_verified,
                'is_free' => $package->isFree(),
            ])
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'packages' => $packages,
        ]);
    }

    /**
     * Show version history details for one catalog package.
     *
     * @OA\Get(
     *     path="/modules/{package}/history",
     *     summary="Show package history",
     *     description="Returns public history details for one catalog package.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Package history",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="package", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function history(string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'package' => [
                'package_name' => $marketplace->package_name,
                'slug' => $marketplace->slug,
                'display_name' => $marketplace->display_name,
                'description' => $marketplace->description,
                'author' => $marketplace->author,
                'version' => $marketplace->version,
                'license_type' => $marketplace->license_type,
                'category' => $marketplace->category,
                'rating' => $marketplace->rating,
                'rating_count' => $marketplace->rating_count,
                'downloads' => $marketplace->downloads,
                'is_verified' => $marketplace->is_verified,
                'is_active' => $marketplace->is_active,
                'created_at' => (string) $marketplace->created_at,
                'updated_at' => (string) $marketplace->updated_at,
            ],
        ]);
    }

    /**
     * List catalog categories with package counts.
     *
     * @OA\Get(
     *     path="/modules/categories",
     *     summary="List catalog categories",
     *     description="Returns active catalog categories with package counts.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Categories",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="categories", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function categories(): JsonResponse
    {
        $counts = ModuleMarketplace::query()
            ->active()
            ->selectRaw('COALESCE(category, ?) as category, COUNT(*) as total', ['uncategorized'])
            ->groupBy('category')
            ->orderBy('category')
            ->get();

        return response()->json([
            'success' => true,
            'categories' => $counts->map(fn ($row): array => [
                'category' => (string) $row->category,
                'total' => (int) $row->getAttribute('total'),
            ]),
        ]);
    }

    /**
     * List recent catalog releases.
     *
     * @OA\Get(
     *     path="/modules/changelog",
     *     summary="List recent catalog releases",
     *     description="Returns recently updated catalog packages.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="limit",
     *         in="query",
     *         required=false,
     *         description="Number of releases to return",
     *
     *         @OA\Schema(type="integer", example=10)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Recent releases",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="releases", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function changelog(Request $request): JsonResponse
    {
        $limit = (int) $request->query('limit', 10);
        if ($limit < 1) {
            $limit = 10;
        }

        $packages = ModuleMarketplace::query()
            ->active()
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'releases' => $packages->map(fn (ModuleMarketplace $package) => [
                'package_name' => $package->package_name,
                'slug' => $package->slug,
                'display_name' => $package->display_name,
                'version' => $package->version,
                'updated_at' => (string) $package->updated_at,
            ]),
        ]);
    }

    /**
     * List related catalog packages for one package.
     *
     * @OA\Get(
     *     path="/modules/{package}/recommendations",
     *     summary="List related packages",
     *     description="Returns related catalog packages from the same category.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="package",
     *         in="path",
     *         required=true,
     *         description="Package name or slug",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="limit",
     *         in="query",
     *         required=false,
     *         description="Number of related packages to return",
     *
     *         @OA\Schema(type="integer", example=5)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Related packages",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="packages", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Package not found")
     * )
     */
    public function recommendations(Request $request, string $package): JsonResponse
    {
        $marketplace = ModuleMarketplace::query()
            ->where('package_name', $package)
            ->orWhere('slug', $package)
            ->first();

        if (! $marketplace) {
            return response()->json([
                'success' => false,
                'message' => 'Package not found.',
            ], 404);
        }

        $limit = (int) $request->query('limit', 5);
        if ($limit < 1) {
            $limit = 5;
        }

        $related = ModuleMarketplace::query()
            ->active()
            ->where('package_name', '!=', $marketplace->package_name)
            ->where('slug', '!=', $marketplace->slug)
            ->when($marketplace->category, fn ($query, $category) => $query->where('category', $category))
            ->orderByDesc('rating')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'packages' => $related->map(fn (ModuleMarketplace $item) => [
                'package_name' => $item->package_name,
                'display_name' => $item->display_name,
                'slug' => $item->slug,
                'version' => $item->version,
                'rating' => $item->rating,
            ]),
        ]);
    }

    /**
     * List catalog tags with package counts.
     *
     * @OA\Get(
     *     path="/modules/tags",
     *     summary="List catalog tags",
     *     description="Returns active catalog tags with package counts.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tags",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="tags", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function tags(): JsonResponse
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            foreach ((array) ($package->tags ?? []) as $tag) {
                if ($tag === '') {
                    continue;
                }

                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }

        ksort($counts);

        return response()->json([
            'success' => true,
            'tags' => array_map(fn (string $tag, int $total): array => [
                'tag' => $tag,
                'total' => $total,
            ], array_keys($counts), array_values($counts)),
        ]);
    }

    /**
     * List catalog authors with package counts.
     *
     * @OA\Get(
     *     path="/modules/authors",
     *     summary="List catalog authors",
     *     description="Returns active catalog authors with package counts.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Authors",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="authors", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function authors(): JsonResponse
    {
        $counts = [];

        foreach (ModuleMarketplace::query()->active()->get() as $package) {
            $author = trim((string) ($package->author ?? ''));
            if ($author === '') {
                continue;
            }

            $counts[$author] = ($counts[$author] ?? 0) + 1;
        }

        ksort($counts);

        return response()->json([
            'success' => true,
            'authors' => array_map(fn (string $author, int $total): array => [
                'author' => $author,
                'total' => $total,
            ], array_keys($counts), array_values($counts)),
        ]);
    }

    /**
     * Compare up to four catalog packages.
     *
     * @OA\Get(
     *     path="/modules/compare",
     *     summary="Compare catalog packages",
     *     description="Returns public catalog data for up to four packages.",
     *     tags={"Modules"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="packages",
     *         in="query",
     *         required=true,
     *         description="Comma separated package names or slugs",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Package comparison",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="packages", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function compare(Request $request): JsonResponse
    {
        $raw = $request->query('packages', '');
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $keys = array_values(array_filter(array_map('trim', $parts)));

        $packages = ModuleMarketplace::query()
            ->active()
            ->where(fn ($query) => $query->whereIn('slug', $keys)->orWhereIn('package_name', $keys))
            ->get()
            ->sortBy(function (ModuleMarketplace $item) use ($keys): int {
                $slugPos = array_search($item->slug, $keys, true);
                $namePos = array_search($item->package_name, $keys, true);

                return min($slugPos === false ? PHP_INT_MAX : $slugPos, $namePos === false ? PHP_INT_MAX : $namePos);
            })
            ->take(4)
            ->values();

        return response()->json([
            'success' => true,
            'packages' => $packages->map(fn (ModuleMarketplace $package) => [
                'package_name' => $package->package_name,
                'display_name' => $package->display_name,
                'version' => $package->version,
                'author' => $package->author,
                'license_type' => $package->license_type,
                'rating' => $package->rating,
                'rating_count' => $package->rating_count,
                'downloads' => $package->downloads,
                'is_verified' => $package->is_verified,
                'is_free' => $package->isFree(),
                'compatibility' => $package->compatibility,
            ]),
        ]);
    }
}
