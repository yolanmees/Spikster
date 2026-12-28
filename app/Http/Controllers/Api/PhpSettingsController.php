<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\PhpSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PhpSettingsController extends Controller
{
    public function __construct(protected PhpSettingsService $phpSettings) {}

    /**
     * List the PHP limits stored for a site.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/php-settings",
     *     summary="List PHP settings",
     *     description="Returns the PHP limits stored for a site. An empty value means the PHP default.",
     *     tags={"PhpSettings"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="PHP settings",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="site_id", type="string", example="site_123"),
     *             @OA\Property(property="fields", type="array", @OA\Items(type="string")),
     *             @OA\Property(
     *                 property="values",
     *                 type="object",
     *                 example={"php_memory_limit": "512M", "php_upload_max_filesize": "", "php_max_execution_time": "30", "php_max_input_vars": "1000", "php_post_max_size": "64M"}
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found")
     * )
     */
    public function show(string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('site.view');

        return response()->json([
            'success' => true,
            'site_id' => $site->site_id,
            'fields' => PhpSettingsService::FIELDS,
            'values' => $this->currentValues($site),
        ]);
    }

    /**
     * Save PHP limits for a site. Only the given fields are changed.
     *
     * @OA\Put(
     *     path="/sites/{site_id}/php-settings",
     *     summary="Save PHP settings",
     *     description="Writes the given PHP limits through the daemon and updates the PHP FPM pool. Short names such as memory_limit are accepted. An empty value removes the override.",
     *     tags={"PhpSettings"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="site_id",
     *         in="path",
     *         required=true,
     *         description="Site identifier",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"values"},
     *
     *             @OA\Property(
     *                 property="values",
     *                 type="object",
     *                 description="Field names or short names with a value. Use an empty string for the PHP default.",
     *                 example={"php_memory_limit": "512M", "max_execution_time": "30"}
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="PHP settings saved."),
     *             @OA\Property(
     *                 property="values",
     *                 type="object",
     *                 example={"php_memory_limit": "512M", "php_upload_max_filesize": "", "php_max_execution_time": "30", "php_max_input_vars": "1000", "php_post_max_size": "64M"}
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Site not found"),
     *     @OA\Response(response=422, description="Invalid value or no settings given"),
     *     @OA\Response(response=500, description="Daemon or PHP FPM update failed")
     * )
     */
    public function update(Request $request, string $site_id): JsonResponse
    {
        $site = $this->findSite($site_id);
        $this->authorize('site.edit');

        $validated = $request->validate([
            'values' => 'required|array',
            'values.*' => 'nullable|string|max:32',
        ]);

        if ($validated['values'] === []) {
            return response()->json([
                'success' => false,
                'message' => 'Give at least one PHP setting.',
            ], 422);
        }

        try {
            $values = PhpSettingsService::normalizeAll($validated['values']);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        try {
            $saved = $this->phpSettings->save($site, $values);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if (! $saved) {
            return response()->json([
                'success' => false,
                'message' => 'Could not update PHP settings. Check the daemon and PHP FPM config.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'PHP settings saved.',
            'values' => $this->currentValues($site->fresh() ?? $site),
        ]);
    }

    /** @return array<string, string> */
    private function currentValues(Site $site): array
    {
        $values = [];

        foreach (PhpSettingsService::FIELDS as $field) {
            $values[$field] = $site->{$field} !== null ? (string) $site->{$field} : '';
        }

        return $values;
    }

    private function findSite(string $site_id): Site
    {
        $site = Site::where('site_id', $site_id)->first();

        if (! $site) {
            abort(404, 'Site not found');
        }

        return $site;
    }
}
