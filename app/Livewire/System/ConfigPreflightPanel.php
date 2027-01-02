<?php

namespace App\Livewire\System;

use Illuminate\Contracts\View\View;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConfigPreflightPanel extends Component
{
    /** @var array<int, array{name: string, status: string}> */
    public array $env = [];

    public string $format = 'json';

    /** @var array<int, array{name: string, status: string}> */
    public array $extensions = [];

    /** @var array<int, array{name: string, status: string}> */
    public array $directories = [];

    public int $missing = 0;

    protected array $requiredEnv = [
        'APP_KEY',
        'DB_HOST',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
    ];

    protected array $requiredExtensions = [
        'pdo',
        'mbstring',
        'openssl',
        'tokenizer',
        'xml',
        'ctype',
        'json',
        'bcmath',
    ];

    protected array $requiredDirs = [
        'storage',
        'bootstrap/cache',
    ];

    public function mount(): void
    {
        foreach ($this->requiredEnv as $key) {
            $present = getenv($key) !== false && getenv($key) !== '';

            if (! $present) {
                $this->missing++;
            }

            $this->env[] = ['name' => $key, 'status' => $present ? 'present' : 'missing'];
        }

        foreach ($this->requiredExtensions as $ext) {
            $loaded = extension_loaded($ext);

            if (! $loaded) {
                $this->missing++;
            }

            $this->extensions[] = ['name' => $ext, 'status' => $loaded ? 'loaded' : 'missing'];
        }

        foreach ($this->requiredDirs as $dir) {
            $path = base_path($dir);
            $writable = is_dir($path) && is_writable($path);

            if (! $writable) {
                $this->missing++;
            }

            $this->directories[] = ['name' => $dir, 'status' => $writable ? 'writable' : 'not writable'];
        }
    }

    public function export(): StreamedResponse
    {
        $data = [
            'env' => $this->env,
            'extensions' => $this->extensions,
            'directories' => $this->directories,
            'missing' => $this->missing,
        ];

        if ($this->format === 'csv') {
            return response()->streamDownload(function () use ($data): void {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['name', 'status', 'category']);

                foreach ($data['env'] as $row) {
                    fputcsv($handle, [$row['name'], $row['status'], 'env']);
                }

                foreach ($data['extensions'] as $row) {
                    fputcsv($handle, [$row['name'], $row['status'], 'extension']);
                }

                foreach ($data['directories'] as $row) {
                    fputcsv($handle, [$row['name'], $row['status'], 'directory']);
                }

                fclose($handle);
            }, 'config-preflight.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT);
        }, 'config-preflight.json', ['Content-Type' => 'application/json']);
    }

    public function render(): View
    {
        return view('livewire.system.config-preflight-panel');
    }
}
