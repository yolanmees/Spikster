<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\ServerDiagnosticsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DiagnosticsExportController extends Controller
{
    public function __construct(private readonly ServerDiagnosticsService $diagnostics) {}

    /**
     * Download a server diagnostics report as CSV.
     */
    public function __invoke(Request $request): Response
    {
        $server = Server::where('server_id', $request->route('server_id'))->firstOrFail();
        $this->authorize('view', $server);

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open temp stream.');
        }
        fputcsv($handle, ['Section', 'Item', 'Value', 'Measured at']);

        foreach ($this->diagnostics->rows($server) as $row) {
            fputcsv($handle, [
                $row['section'],
                $row['item'],
                $this->cell($row['value']),
                $row['measured_at'],
            ]);
        }

        rewind($handle);
        $contents = (string) stream_get_contents($handle);
        fclose($handle);

        $safeId = preg_replace('/[^A-Za-z0-9_-]/', '_', $server->server_id) ?: 'server';
        $filename = 'diagnostics-'.$safeId.'-'.now()->format('Y-m-d').'.csv';

        return response($contents, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Stop spreadsheet software from running text as a formula.
     */
    private function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
