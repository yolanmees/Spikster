<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Database;
use App\Models\Site;
use App\Services\DatabaseImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DatabaseImportController extends Controller
{
    public function __construct(protected DatabaseImportService $imports) {}

    /**
     * Check SQL text for one site database without importing it.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/databases/{database_id}/sql/import/preview",
     *     summary="Preview a SQL import",
     *     description="Checks the SQL text and lists its tables and any tables that already exist. Stores the text for 15 minutes and returns a token for the import call. Nothing is imported.",
     *     tags={"Database"},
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
     *         name="database_id",
     *         in="path",
     *         required=true,
     *         description="Database identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"sql_text"},
     *
     *             @OA\Property(property="sql_text", type="string", maxLength=2097152, example="CREATE TABLE `posts` (id int);")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="SQL checked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="database", type="string", example="site_db"),
     *             @OA\Property(property="token", type="string", example="a1b2c3d4e5f60718293a4b5c6d7e8f90"),
     *             @OA\Property(property="filename", type="string", example="import.sql"),
     *             @OA\Property(property="size", type="integer", example=32),
     *             @OA\Property(property="tables", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="conflicts", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="statement_count", type="integer", example=1)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No database permission"),
     *     @OA\Response(response=404, description="Site or database not found"),
     *     @OA\Response(response=422, description="Invalid SQL or invalid input")
     * )
     */
    public function preview(Request $request, string $site_id, string $database_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $database = $this->database($site_id, $database_id);

        $validated = $request->validate([
            'sql_text' => 'required|string|max:'.(int) (DatabaseImportService::MAX_FILE_BYTES / 1024),
        ]);

        $preview = $this->imports->previewText($database, (string) $validated['sql_text']);

        if (! $preview['success']) {
            return $this->error((string) $preview['message'], 422);
        }

        return response()->json(array_merge(
            ['success' => true, 'database' => $database->database_name],
            $preview
        ));
    }

    /**
     * Import the SQL text from a preview token into one site database.
     *
     * @OA\Post(
     *     path="/sites/{site_id}/databases/{database_id}/sql/import",
     *     summary="Import SQL into a database",
     *     description="Uses a token from the preview call. Checks the tables again and refuses the import when a table already exists. The token can be used once.",
     *     tags={"Database"},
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
     *         name="database_id",
     *         in="path",
     *         required=true,
     *         description="Database identifier",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"token"},
     *
     *             @OA\Property(property="token", type="string", minLength=32, maxLength=32, example="a1b2c3d4e5f60718293a4b5c6d7e8f90")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="SQL imported",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="database", type="string", example="site_db"),
     *             @OA\Property(property="message", type="string", example="SQL imported.")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not authenticated"),
     *     @OA\Response(response=403, description="No database permission"),
     *     @OA\Response(response=404, description="Site or database not found"),
     *     @OA\Response(response=422, description="Expired token, conflicting tables or invalid input")
     * )
     */
    public function store(Request $request, string $site_id, string $database_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('manageDatabases', $site);
        $database = $this->database($site_id, $database_id);

        $validated = $request->validate([
            'token' => 'required|string|size:32',
        ]);

        $result = $this->imports->import($database, (string) $validated['token']);

        if (! $result['success']) {
            return $this->error((string) $result['message'], 422);
        }

        return response()->json(array_merge(
            ['success' => true, 'database' => $database->database_name],
            $result
        ));
    }

    private function database(string $siteId, string $databaseId): Database
    {
        return Database::where('id', $databaseId)
            ->where('site_id', $siteId)
            ->firstOrFail();
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
