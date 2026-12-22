<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CustomSiteTemplateService;
use App\Services\SiteTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class SiteTemplateController extends Controller
{
    public function __construct(
        protected SiteTemplateService $templates,
        protected CustomSiteTemplateService $custom
    ) {}

    /**
     * List starter and saved site templates.
     *
     * @OA\Get(
     *     path="/sites/templates",
     *     summary="List site templates",
     *     description="Returns starter templates and the templates saved by the current user. Use a key in the site creation payload to fill in settings.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Available templates",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="templates", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $options = $this->templates->templates();

        foreach ($this->custom->options((int) (Auth::id() ?? 0)) as $key => $option) {
            $options[$key] = $option;
        }

        $templates = [];
        foreach ($options as $key => $option) {
            $templates[] = [
                'key' => $key,
                'name' => $option['name'],
                'description' => $option['description'],
                'settings' => $option['settings'],
            ];
        }

        return response()->json([
            'success' => true,
            'templates' => $templates,
        ]);
    }

    /**
     * Save a private template for the current user.
     *
     * @OA\Post(
     *     path="/sites/templates",
     *     summary="Save a site template",
     *     description="Stores a named set of site settings for the current user. Only known settings and values are kept.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name","settings"},
     *
     *             @OA\Property(property="name", type="string", maxLength=50, example="Big PHP site"),
     *             @OA\Property(property="settings", type="object", example={"php": "8.4", "php_memory_limit": "512M"})
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Template saved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="template", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=422, description="Invalid name or settings")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'settings' => 'required|array',
        ]);

        try {
            $template = $this->custom->save(
                (int) (Auth::id() ?? 0),
                $validated['name'],
                $validated['settings']
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'template' => [
                'id' => $template->id,
                'key' => 'custom:'.$template->id,
                'name' => $template->name,
                'settings' => $this->templates->validateSettings($template->settings),
            ],
        ], 201);
    }

    /**
     * Delete a saved template of the current user.
     *
     * @OA\Delete(
     *     path="/sites/templates/{id}",
     *     summary="Delete a site template",
     *     description="Deletes a saved template. Templates of other users cannot be deleted.",
     *     tags={"Sites"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Saved template identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Template deleted",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Template not found")
     * )
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! $this->custom->delete((int) (Auth::id() ?? 0), $id)) {
            return response()->json([
                'success' => false,
                'message' => 'Template not found.',
            ], 404);
        }

        return response()->json(['success' => true]);
    }
}
