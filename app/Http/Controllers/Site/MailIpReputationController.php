<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Http\JsonResponse;
use Throwable;

class MailIpReputationController extends Controller
{
    public function __construct(private RemoteDaemonService $daemon) {}

    /**
     * Check this site's mail server IP against public blocklists.
     *
     * GET /sites/{site_id}/email/ip-reputation
     *
     * @OA\Get(
     *     path="/sites/{site_id}/email/ip-reputation",
     *     tags={"Email"},
     *     summary="Check mail IP reputation",
     *
     *     @OA\Parameter(name="site_id", in="path", required=true),
     *
     *     @OA\Response(response=200, description="Blocklist results for the mail server IP")
     * )
     */
    public function index(string $site_id): JsonResponse
    {
        $site = Site::where('site_id', $site_id)->with('server')->firstOrFail();
        $this->authorize('manageEmail', $site);

        if (! $site->server) {
            return response()->json(['message' => 'No server is linked to this site.'], 422);
        }

        $ip = (string) ($site->server->ip ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return response()->json(['message' => 'No IPv4 address is set for this server.'], 422);
        }

        try {
            $result = $this->daemon->send($site->server, 'email.ip-reputation', ['ip' => $ip]);
        } catch (Throwable) {
            return response()->json(['message' => 'Could not check this mail IP.'], 502);
        }

        if (! ($result['success'] ?? false)) {
            return response()->json(['message' => 'Could not check this mail IP.'], 502);
        }

        $report = json_decode((string) ($result['output'] ?? ''), true);
        if (! is_array($report)) {
            $report = [];
        }
        $results = is_array($report['results'] ?? null) ? $report['results'] : [];

        return response()->json([
            'site_id' => $site_id,
            'ip' => $ip,
            'listed' => (bool) ($report['listed'] ?? false),
            'results' => $results,
        ]);
    }
}
