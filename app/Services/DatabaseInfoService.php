<?php

namespace App\Services;

use App\Models\Database;
use Illuminate\Support\Facades\DB;

/**
 * Reads charset and size details for the databases of one site.
 *
 * Only validated database names are used, and every name is passed as a
 * bound query value. The details are read from information_schema.
 */
class DatabaseInfoService
{
    /** @param iterable<Database> $databases */
    /**
     * @param  iterable<int, mixed>  $databases
     * @return array<string, mixed>
     */
    public function detailsFor(iterable $databases): array
    {
        $names = [];

        foreach ($databases as $database) {
            $name = (string) $database->database_name;

            if (preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,63}$/', $name)) {
                $names[$name] = $name;
            }
        }

        if ($names === []) {
            return [];
        }

        $values = array_values($names);
        $placeholders = implode(',', array_fill(0, count($values), '?'));

        try {
            $rows = DB::select(
                "SELECT s.TABLE_SCHEMA AS db_name,
                        s.DEFAULT_CHARACTER_SET_NAME AS charset,
                        s.DEFAULT_COLLATION_NAME AS collation,
                        t.size_bytes,
                        t.table_count
                 FROM information_schema.SCHEMATA s
                 LEFT JOIN (
                     SELECT TABLE_SCHEMA,
                            SUM(DATA_LENGTH + INDEX_LENGTH) AS size_bytes,
                            COUNT(TABLE_NAME) AS table_count
                     FROM information_schema.TABLES
                     GROUP BY TABLE_SCHEMA
                 ) t ON t.TABLE_SCHEMA = s.TABLE_SCHEMA
                 WHERE s.TABLE_SCHEMA IN ({$placeholders})",
                $values
            );
        } catch (\Throwable) {
            return [];
        }

        $details = [];

        foreach ($rows as $row) {
            $details[(string) $row->db_name] = [
                'charset' => (string) ($row->charset ?? ''),
                'collation' => (string) ($row->collation ?? ''),
                'size_bytes' => (int) ($row->size_bytes ?? 0),
                'table_count' => (int) ($row->table_count ?? 0),
            ];
        }

        return $details;
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $size = $bytes / 1024;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return number_format($size, $size >= 100 ? 0 : 1).' '.$units[$unit];
    }
}
