<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\InstallCatalogAppJob;
use App\Models\Site;
use App\Services\AppCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AppCatalogController extends Controller
{
    public function __construct(protected AppCatalogService $catalog) {}

    /**
     * List curated one click installs.
     *
     * @OA\Get(
     *     path="/apps",
     *     summary="List apps in the catalog",
     *     description="Returns the curated apps that can be installed on a new site.",
     *     tags={"Apps"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Available apps",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="apps", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $apps = $this->catalog->apps();

        $query = (string) $request->query('search', '');
        $needle = strtolower(trim($query));

        $suggestions = [];

        if ($needle !== '' && mb_strlen($needle) >= 2) {
            foreach ($apps as $app) {
                $name = (string) $app['name'];
                $key = (string) $app['key'];

                if (str_contains(strtolower($name), $needle) || str_contains(strtolower($key), $needle)) {
                    $suggestions[] = $name !== '' ? $name : $key;
                }

                if (count($suggestions) >= 10) {
                    break;
                }
            }
        }

        return response()->json([
            'success' => true,
            'apps' => $apps,
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Queue an install from the app catalog.
     *
     * @OA\Post(
     *     path="/apps/{key}/install",
     *     summary="Install an app from the catalog",
     *     description="Creates a site from the app template and queues the known installer. WordPress needs admin credentials in the payload.",
     *     tags={"Apps"},
     *     security={{"sanctum": {}}},
     *
     *     @OA\Parameter(name="key", in="path", required=true, @OA\Schema(type="string", example="wordpress")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"server_id","domain"},
     *
     *             @OA\Property(property="server_id", type="string", example="abc-123"),
     *             @OA\Property(property="domain", type="string", example="blog.example.com"),
     *             @OA\Property(property="admin_user", type="string", example="admin"),
     *             @OA\Property(property="admin_password", type="string", example="Secret_123"),
     *             @OA\Property(property="admin_email", type="string", example="admin@example.com")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=202,
     *         description="Install queued",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Install queued.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=404, description="Unknown app"),
     *     @OA\Response(response=422, description="Invalid install details")
     * )
     */
    public function install(Request $request, string $key): JsonResponse
    {
        $this->authorize('create', Site::class);

        try {
            $app = $this->catalog->find($key);
        } catch (InvalidArgumentException) {
            return response()->json(['success' => false, 'message' => 'Unknown app.'], 404);
        }

        $rules = [
            'server_id' => ['required', 'string', 'max:64'],
            'domain' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+([\-.][a-z0-9]+)*\.[a-z]{2,}$/',
                'unique:sites,domain',
            ],
        ];

        if ($app['installer'] === 'wordpress') {
            $rules['admin_user'] = ['required', 'string', 'alpha_dash', 'max:60'];
            $rules['admin_password'] = ['required', 'string', 'min:8'];
            $rules['admin_email'] = ['required', 'email', 'max:255'];
        }

        $data = $request->validate($rules);

        $user = $request->user();
        if (! $user) {
            abort(401);
        }
        InstallCatalogAppJob::dispatch($key, $data, (int) $user->id);

        return response()->json([
            'success' => true,
            'message' => 'Install queued.',
            'app' => $key,
        ], 202);
    }
}
