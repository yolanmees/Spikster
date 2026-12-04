<?php

namespace App\Services;

use App\Models\Server;
use Carbon\CarbonInterface;

/**
 * Builds the rows for a downloadable server diagnostics report.
 */
class ServerDiagnosticsService
{
    /**
     * @return list<array{section: string, item: string, value: string, measured_at: string}>
     */
    public function rows(Server $server): array
    {
        $rows = [
            $this->row('Server', 'Name', $server->name),
            $this->row('Server', 'IP Address', $server->ip),
            $this->row('Server', 'Provider', $server->provider ?: 'Manual'),
            $this->row('Server', 'Location', $server->location ?: 'Unknown'),
            $this->row('Server', 'PHP CLI', $server->php ?: 'Unknown'),
            $this->row('Server', 'Status', $server->status === 1 ? 'Active' : 'Installing'),
            $this->row('Server', 'Sites', (string) $server->sites()->count()),
            $this->row('Server', 'Created', $server->created_at->format('Y-m-d H:i:s')),
        ];

        $latest = $server->latestMetric();

        if ($latest === null) {
            $rows[] = $this->row('Health', 'Daemon', 'No data');

            return $rows;
        }

        $rows[] = $this->row('Health', 'Daemon', 'Online');
        $rows[] = $this->row('Metrics', 'CPU', number_format((float) $latest->cpu_percent, 2).' %', $latest->measured_at);
        $rows[] = $this->row('Metrics', 'Memory', number_format((float) $latest->memory_percent, 2).' %', $latest->measured_at);
        $rows[] = $this->row('Metrics', 'Disk', number_format((float) $latest->disk_percent, 2).' %', $latest->measured_at);
        $rows[] = $this->row('Metrics', 'Load', implode(' / ', [
            number_format((float) $latest->load_1, 2),
            number_format((float) $latest->load_5, 2),
            number_format((float) $latest->load_15, 2),
        ]), $latest->measured_at);
        $rows[] = $this->row('Metrics', 'Uptime', $latest->formatted_uptime, $latest->measured_at);
        $rows[] = $this->row('Metrics', 'Measured at', $latest->measured_at->format('Y-m-d H:i:s'), $latest->measured_at);

        return $rows;
    }

    /**
     * @return array{section: string, item: string, value: string, measured_at: string}
     */
    private function row(string $section, string $item, string $value, ?CarbonInterface $measuredAt = null): array
    {
        return [
            'section' => $section,
            'item' => $item,
            'value' => $value,
            'measured_at' => $measuredAt?->format('Y-m-d H:i:s') ?? '',
        ];
    }
}
