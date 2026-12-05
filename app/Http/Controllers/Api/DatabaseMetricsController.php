<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Database;
use App\Models\Site;
use App\Services\DatabaseInfoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DatabaseMetricsController extends Controller
{
    public function __construct(protected DatabaseInfoService $infoService) {}

    /**
     * Return charset, size and active connection count for all databases of a site.
     */
    public function metrics(string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();
        $this->authorize('view', $site);

        $databases = Database::where('site_id', $site_id)->get();

        if ($databases->isEmpty()) {
            return response()->json([]);
        }

        $info = $this->infoService->detailsFor($databases);

        // Active connections per database from SHOW PROCESSLIST
        $connMap = collect(DB::select('SHOW PROCESSLIST'))
            ->groupBy('db')
            ->map(fn ($rows) => $rows->count());

        $result = $databases->map(function (Database $database) use ($info, $connMap) {
            $name = (string) $database->database_name;
            $details = $info[$name] ?? null;

            return [
                'database' => $name,
                'charset' => $details['charset'] ?? '',
                'collation' => $details['collation'] ?? '',
                'size_bytes' => $details['size_bytes'] ?? 0,
                'size_mb' => round(($details['size_bytes'] ?? 0) / 1048576, 2),
                'table_count' => $details['table_count'] ?? 0,
                'connections' => (int) ($connMap->get($name) ?? 0),
            ];
        });

        return response()->json($result->values());
    }
}
