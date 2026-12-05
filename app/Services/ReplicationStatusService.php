<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads replica health from the panel database connection.
 *
 * Only read only status statements are used. MySQL and MariaDB use
 * different names for the same fields, so both are normalized here.
 */
class ReplicationStatusService
{
    /**
     * @return array{available: bool, configured: bool, healthy: bool, io_running: string, sql_running: string, seconds_behind: int|null, last_error: string, source_host: string}
     */
    public function status(): array
    {
        $read = $this->read('SHOW REPLICA STATUS');

        if (! $read['readable']) {
            return $this->unavailable();
        }

        if ($read['rows'] === []) {
            $read = $this->read('SHOW SLAVE STATUS');
        }

        if (! $read['readable']) {
            return $this->unavailable();
        }

        if ($read['rows'] === []) {
            return array_merge($this->unavailable(), [
                'available' => true,
                'configured' => false,
            ]);
        }

        $row = $read['rows'][0];
        $io = $this->firstValue($row, ['Replica_IO_Running', 'Slave_IO_Running']);
        $sql = $this->firstValue($row, ['Replica_SQL_Running', 'Slave_SQL_Running']);
        $error = $this->firstValue($row, ['Last_Error', 'Last_IO_Error', 'Last_SQL_Error']);
        $lag = $this->firstValue($row, ['Seconds_Behind_Source', 'Seconds_Behind_Master']);

        return [
            'available' => true,
            'configured' => true,
            'healthy' => strcasecmp($io, 'Yes') === 0 && strcasecmp($sql, 'Yes') === 0 && $error === '',
            'io_running' => $io,
            'sql_running' => $sql,
            'seconds_behind' => is_numeric($lag) ? (int) $lag : null,
            'last_error' => $error,
            'source_host' => $this->firstValue($row, ['Source_Host', 'Master_Host', 'Host']),
        ];
    }

    /**
     * @return array{readable: bool, rows: list<array<string, mixed>>}
     */
    private function read(string $statement): array
    {
        try {
            $rows = DB::select($statement);
        } catch (Throwable) {
            return ['readable' => false, 'rows' => []];
        }

        return [
            'readable' => true,
            'rows' => array_values(array_map(
                static fn (mixed $row): array => (array) $row,
                $rows
            )),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $names
     */
    private function firstValue(array $row, array $names): string
    {
        foreach ($names as $name) {
            $value = $row[$name] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                return substr(trim((string) $value), 0, 255);
            }
        }

        return '';
    }

    /**
     * @return array{available: bool, configured: bool, healthy: bool, io_running: string, sql_running: string, seconds_behind: int|null, last_error: string, source_host: string}
     */
    private function unavailable(): array
    {
        return [
            'available' => false,
            'configured' => false,
            'healthy' => false,
            'io_running' => '',
            'sql_running' => '',
            'seconds_behind' => null,
            'last_error' => '',
            'source_host' => '',
        ];
    }
}
