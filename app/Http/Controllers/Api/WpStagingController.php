<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\Wordpress;
use App\Services\WpStagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WpStagingController extends Controller
{
    public function __construct(
        protected WpStagingService $staging
    ) {}

    /**
     * List the staging copies of a WordPress install.
     *
     * @OA\Get(
     *     path="/sites/{site_id}/wordpress/{wordpress}/staging",
     *     summary="List WordPress staging copies",
     *     description="Returns the staging copies of one WordPress install. Only users with the manageWordPress permission can use this call.",
     *     tags={"Sites"},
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
     *     @OA\Parameter(
     *         name="wordpress",
     *         in="path",
     *         required=true,
     *         description="WordPress install identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Staging copies",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="staging", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No manageWordPress permission"),
     *     @OA\Response(response=404, description="Site or WordPress install not found")
     * )
     */
    public function index(string $siteId, Wordpress $wordpress): JsonResponse
    {
        $site = $this->findSite($siteId, $wordpress);
        $this->authorize('manageWordPress', $site);

        $staging = $wordpress->stagingCopies()->orderBy('id')->get()->map(fn (Wordpress $copy): array => [
            'id' => $copy->getKey(),
            'domain' => $copy->staging_domain,
            'path' => $copy->path,
        ]);

        return response()->json(['success' => true, 'staging' => $staging]);
    }

    /**
     * Create a staging copy of a WordPress install.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/wordpress/{wordpress}/staging",
     *     summary="Create a WordPress staging copy",
     *     description="Clones the database and copies the files to a new staging domain. Only users with the manageWordPress permission can use this call.",
     *     tags={"Sites"},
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
     *     @OA\Parameter(
     *         name="wordpress",
     *         in="path",
     *         required=true,
     *         description="WordPress install identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"staging_domain"},
     *
     *             @OA\Property(property="staging_domain", type="string", example="staging.example.com")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Staging copy created",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Staging copy created."),
     *             @OA\Property(property="wordpress", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No manageWordPress permission"),
     *     @OA\Response(response=404, description="Site or WordPress install not found"),
     *     @OA\Response(response=422, description="Invalid staging domain or failed copy")
     * )
     */
    public function create(Request $request, string $siteId, Wordpress $wordpress): JsonResponse
    {
        $site = $this->findSite($siteId, $wordpress);
        $this->authorize('manageWordPress', $site);

        $validator = Validator::make($request->all(), [
            'staging_domain' => 'required|string|max:253',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $result = $this->staging->create($site, $wordpress, (string) $request->input('staging_domain'));

        return $this->result($result, isset($result['wordpress']) ? ['wordpress' => $result['wordpress']] : []);
    }

    /**
     * Push selected parts from a staging copy to production.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/wordpress/{wordpress}/staging/{staging}/push",
     *     summary="Push WordPress staging parts",
     *     description="Pushes the chosen database, uploads, plugins or themes from a staging copy to production. Only users with the manageWordPress permission can use this call.",
     *     tags={"Sites"},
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
     *     @OA\Parameter(
     *         name="wordpress",
     *         in="path",
     *         required=true,
     *         description="WordPress install identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="staging",
     *         in="path",
     *         required=true,
     *         description="Staging copy identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"parts"},
     *
     *             @OA\Property(property="parts", type="array", @OA\Items(type="string", enum={"database", "uploads", "plugins", "themes"}), example={"database", "plugins"})
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Parts pushed",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Pushed plugins to production."),
     *             @OA\Property(property="output", type="string", example="plugins pushed")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No manageWordPress permission"),
     *     @OA\Response(response=404, description="Site or staging copy not found"),
     *     @OA\Response(response=422, description="Invalid parts or failed push")
     * )
     */
    public function push(Request $request, string $siteId, Wordpress $wordpress, Wordpress $staging): JsonResponse
    {
        $site = $this->findSite($siteId, $wordpress);
        $this->authorize('manageWordPress', $site);

        if ((string) $staging->staging_of !== (string) $wordpress->getKey()) {
            abort(404, 'Staging copy not found');
        }

        $validator = Validator::make($request->all(), [
            'parts' => 'required|array|min:1',
            'parts.*' => 'string|in:database,uploads,plugins,themes',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        /** @var list<string> $parts */
        $parts = $request->input('parts');
        $result = $this->staging->push($site, $staging, $parts);

        return $this->result($result, ['output' => (string) ($result['output'] ?? '')]);
    }

    /**
     * Delete a staging copy.
     *
     * @OA\Delete(
     *     path="/sites/{site_id}/wordpress/{wordpress}/staging/{staging}",
     *     summary="Delete a WordPress staging copy",
     *     description="Deletes the staging files and the cloned database. Only users with the manageWordPress permission can use this call.",
     *     tags={"Sites"},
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
     *     @OA\Parameter(
     *         name="wordpress",
     *         in="path",
     *         required=true,
     *         description="WordPress install identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="staging",
     *         in="path",
     *         required=true,
     *         description="Staging copy identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Staging copy deleted",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Staging copy deleted."),
     *             @OA\Property(property="output", type="string", example="staging files removed")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No manageWordPress permission"),
     *     @OA\Response(response=404, description="Site or staging copy not found"),
     *     @OA\Response(response=422, description="Could not delete the staging copy")
     * )
     */
    public function destroy(string $siteId, Wordpress $wordpress, Wordpress $staging): JsonResponse
    {
        $site = $this->findSite($siteId, $wordpress);
        $this->authorize('manageWordPress', $site);

        if ((string) $staging->staging_of !== (string) $wordpress->getKey()) {
            abort(404, 'Staging copy not found');
        }

        $result = $this->staging->delete($site, $staging);

        return $this->result($result, ['output' => (string) ($result['output'] ?? '')]);
    }

    private function findSite(string $siteId, Wordpress $wordpress): Site
    {
        $site = Site::where('site_id', $siteId)->firstOrFail();

        if ((string) $wordpress->site_id !== (string) $site->site_id) {
            abort(404, 'WordPress install not found');
        }

        return $site;
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $extra
     */
    private function result(array $result, array $extra): JsonResponse
    {
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => (string) ($result['message'] ?? 'Could not use the staging copy.'),
            ], 422);
        }

        return response()->json(array_merge([
            'success' => true,
            'message' => (string) ($result['message'] ?? ''),
        ], $extra));
    }
}
