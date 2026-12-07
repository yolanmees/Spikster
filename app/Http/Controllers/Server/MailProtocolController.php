<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\MailProtocolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MailProtocolController extends Controller
{
    public function __construct(private MailProtocolService $protocols) {}

    /**
     * Show the mail protocol switches of a server.
     *
     * @OA\Get(
     *     path="/servers/{server_id}/mail-protocols",
     *     tags={"Servers"},
     *     summary="Show mail protocol control",
     *
     *     @OA\Response(response=200, description="Current mail protocols")
     * )
     */
    public function show(string $server_id): JsonResponse
    {
        $server = Server::where('server_id', $server_id)->firstOrFail();
        $this->authorize('update', $server);

        return response()->json($this->protocols->status($server));
    }

    /**
     * Save and apply the mail protocol switches of a server.
     *
     * @OA\Put(
     *     path="/servers/{server_id}/mail-protocols",
     *     tags={"Servers"},
     *     summary="Set mail protocol control",
     *
     *     @OA\Response(response=202, description="Mail protocol change queued"),
     *     @OA\Response(response=422, description="All protocols switched off")
     * )
     */
    public function update(Request $request, string $server_id): JsonResponse
    {
        $server = Server::where('server_id', $server_id)->firstOrFail();
        $this->authorize('update', $server);

        $data = $request->validate([
            'imap' => 'required|boolean',
            'pop3' => 'required|boolean',
            'smtp' => 'required|boolean',
        ]);

        $status = $this->protocols->update(
            $server,
            (bool) $data['imap'],
            (bool) $data['pop3'],
            (bool) $data['smtp'],
        );

        if ($status === null) {
            return response()->json(['message' => 'At least one mail protocol must stay enabled.'], 422);
        }

        return response()->json([
            'message' => 'Mail protocol change queued',
            'protocols' => $status,
        ], 202);
    }
}
