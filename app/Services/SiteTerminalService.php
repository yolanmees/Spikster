<?php

namespace App\Services;

use App\Models\Site;
use InvalidArgumentException;

/**
 * Small command runner for the site tools page.
 *
 * Only a fixed set of read only and common Laravel commands is accepted.
 * Every command runs as the site user inside the site folder through the
 * daemon. This is not an interactive shell, so shell features and arbitrary
 * paths stay out of reach.
 */
class SiteTerminalService
{
    public const MAX_COMMAND_LENGTH = 200;

    public const MAX_OUTPUT_LENGTH = 12000;

    public const QUICK_COMMANDS = [
        'pwd',
        'ls -la',
        'php -v',
        'php artisan --version',
        'php artisan list',
        'php artisan cache:clear',
        'php artisan optimize:clear',
        'php artisan queue:restart',
    ];

    private const COMMAND_PATTERN = '/^(?:pwd|ls(?: -[alh]{1,3})?|php -v|php artisan (?:--version|list|cache:clear|config:clear|route:clear|view:clear|optimize:clear|optimize|migrate --force|queue:restart|schedule:run))$/';

    private const DIRECTORY_PATTERN = '/^[A-Za-z0-9._-]+(?:\/[A-Za-z0-9._-]+)*$/';

    private const SEGMENT_PATTERN = '/^[A-Za-z0-9._-]+$/';

    public function __construct(protected DaemonService $daemon) {}

    /**
     * Run an allowed command in the site folder and return its output.
     * With pty enabled the daemon runs the command in a real pseudo terminal.
     *
     * @return array{output: string, success: bool}
     */
    public function run(Site $site, string $command, string $directory = '', bool $pty = false): array
    {
        $command = trim($command);

        if ($command === '' || strlen($command) > self::MAX_COMMAND_LENGTH) {
            throw new InvalidArgumentException('Enter a short command first.');
        }

        if (preg_match(self::COMMAND_PATTERN, $command) !== 1) {
            throw new InvalidArgumentException('This command is not allowed in the site terminal.');
        }

        $directory = $this->normalizeDirectory($directory);
        $target = $directory === '' ? $site->rootpath : $site->rootpath.'/'.$directory;

        if ($pty) {
            $result = $this->daemon->send('site.exec-pty', [
                'username' => $site->username,
                'path' => $target,
                'command' => $command,
            ]);
        } else {
            $fullCommand = 'cd '.escapeshellarg($target).' && '.$command.' 2>&1';

            $result = $this->daemon->send('site.exec', [
                'username' => $site->username,
                'command' => $fullCommand,
            ]);
        }

        $output = (string) ($result['output'] ?? '');

        if (strlen($output) > self::MAX_OUTPUT_LENGTH) {
            $output = substr($output, 0, self::MAX_OUTPUT_LENGTH)."\n... output truncated";
        }

        return [
            'output' => $output,
            'success' => (bool) ($result['success'] ?? false),
        ];
    }

    /**
     * Return a safe folder path below the site root. An empty path means the
     * site root. Paths with parent segments or shell characters are refused.
     */
    public function normalizeDirectory(string $directory): string
    {
        $directory = trim($directory, " \t\n\r\0\x0B/");

        if ($directory === '') {
            return '';
        }

        if (strlen($directory) > self::MAX_COMMAND_LENGTH
            || str_contains($directory, '\\')
            || str_contains($directory, '..')
            || preg_match(self::DIRECTORY_PATTERN, $directory) !== 1) {
            throw new InvalidArgumentException('Use a folder name inside the site folder.');
        }

        foreach (explode('/', $directory) as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Use a folder name inside the site folder.');
            }
        }

        return $directory;
    }

    /**
     * Resolve a cd target against the current folder. An empty target goes
     * back to the site root. Parent segments move up inside the site folder
     * but can never cross its root.
     */
    public function resolveDirectory(string $current, string $target): string
    {
        $current = $this->normalizeDirectory($current);

        if (str_starts_with(ltrim($target), '/') || str_starts_with(ltrim($target), '\\')) {
            throw new InvalidArgumentException('Use a folder name inside the site folder.');
        }

        $target = trim($target, " \t\n\r\0\x0B/");

        if ($target === '') {
            return '';
        }

        if (strlen($target) > self::MAX_COMMAND_LENGTH || str_contains($target, '\\')) {
            throw new InvalidArgumentException('Use a folder name inside the site folder.');
        }

        $segments = $current === '' ? [] : explode('/', $current);

        foreach (explode('/', $target) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments === []) {
                    throw new InvalidArgumentException('The site folder is the jail root.');
                }

                array_pop($segments);

                continue;
            }

            if (preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
                throw new InvalidArgumentException('Use a folder name inside the site folder.');
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}
