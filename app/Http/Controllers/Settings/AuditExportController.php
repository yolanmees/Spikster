<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogQueryService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuditExportController extends Controller
{
    private const MAX_ROWS = 5000;

    public function __construct(private readonly AuditLogQueryService $logs) {}

    /**
     * Download the filtered audit trail as a CSV file.
     */
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user()?->can('audit.export') ?? false, 403);

        $filters = $request->validate([
            'search' => 'nullable|string|max:200',
            'eventType' => 'nullable|string|max:100',
            'severity' => 'nullable|in:info,warning,critical',
            'userId' => 'nullable|integer',
            'dateFrom' => 'nullable|date_format:Y-m-d',
            'dateTo' => 'nullable|date_format:Y-m-d',
        ]);

        $rows = $this->logs->query($filters)->limit(self::MAX_ROWS)->get();

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open temp stream.');
        }
        fputcsv($handle, ['Time', 'Event', 'Severity', 'Actor', 'Description', 'IP', 'Target']);

        foreach ($rows as $log) {
            $actor = $log->getRelation('user');
            $actorName = $actor instanceof User ? (string) $actor->getAttribute('name') : 'System';

            fputcsv($handle, [
                $log->created_at?->format('Y-m-d H:i:s') ?? '',
                $this->cell($log->event_type),
                $this->cell($log->severity),
                $this->cell($actorName),
                $this->cell($log->description),
                $this->cell($log->ip_address),
                $log->auditable_type ? class_basename($log->auditable_type).'#'.$log->auditable_id : '',
            ]);
        }

        rewind($handle);
        $contents = (string) stream_get_contents($handle);
        fclose($handle);

        $filename = 'audit-trail-'.now()->format('Y-m-d').'.csv';

        return response($contents, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Stop spreadsheet software from running text as a formula.
     */
    private function cell(?string $value): string
    {
        $value = $value ?? '';

        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
