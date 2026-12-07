<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Searches the text of application and server logs on one server.
 *
 * The search runs on the server that owns the logs. Only matching lines are
 * sent back to the panel, so large log files stay on the server.
 */
class LogSearchService
{
    /** Maximum number of matching lines returned by one search. */
    public const MAX_RESULTS = 200;

    /** Long lines are shortened so the response stays small. */
    public const MAX_LINE_LENGTH = 500;

    /** Files bigger than this are skipped to keep the search fast. */
    public const MAX_FILE_BYTES = 10485760;

    private string $basePath;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = rtrim($basePath ?? storage_path(), '/');
    }

    /**
     * @return array{term: string, matches: array<int, array{log: string, line: int, content: string}>, truncated: bool}
     */
    public function search(string $term): array
    {
        $needle = mb_strtolower(trim($term));
        $matches = [];

        if ($needle !== '') {
            foreach ($this->logFiles() as ['name' => $name, 'path' => $path]) {
                if (! is_readable($path) || filesize($path) > self::MAX_FILE_BYTES) {
                    continue;
                }

                $lines = @file($path, FILE_IGNORE_NEW_LINES);
                if ($lines === false) {
                    continue;
                }

                foreach ($lines as $index => $line) {
                    if (! str_contains(mb_strtolower($line), $needle)) {
                        continue;
                    }

                    $matches[] = [
                        'log' => $name,
                        'line' => $index + 1,
                        'content' => mb_substr($line, 0, self::MAX_LINE_LENGTH),
                    ];

                    if (count($matches) >= self::MAX_RESULTS) {
                        return $this->result($term, $matches, true);
                    }
                }
            }
        }

        return $this->result($term, $matches, false);
    }

    /**
     * @param  array<int, array{log: string, line: int, content: string}>  $matches
     * @return array{term: string, matches: array<int, array{log: string, line: int, content: string}>, truncated: bool}
     */
    private function result(string $term, array $matches, bool $truncated): array
    {
        return [
            'term' => trim($term),
            'matches' => $matches,
            'truncated' => $truncated,
        ];
    }

    /**
     * @return array<int, array{name: string, path: string}>
     */
    private function logFiles(): array
    {
        $files = [];
        $patterns = [
            $this->basePath.'/logs/*.log',
            $this->basePath.'/server_logs/*.log',
            $this->basePath.'/server_logs/*/*.log',
        ];

        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $path) {
                if (! is_file($path)) {
                    continue;
                }

                $files[] = [
                    'name' => $this->displayName($path),
                    'path' => $path,
                ];
            }
        }

        usort($files, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $files;
    }

    private function displayName(string $path): string
    {
        $relative = Str::after($path, $this->basePath.'/');

        if (str_starts_with($relative, 'server_logs/')) {
            $relative = Str::after($relative, 'server_logs/');

            if (str_contains($relative, '/')) {
                return str_replace('/', '_', $relative);
            }
        }

        return basename($relative);
    }
}
