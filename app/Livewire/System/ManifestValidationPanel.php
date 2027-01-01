<?php

namespace App\Livewire\System;

use App\Services\ModuleManifestValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Livewire\Component;

class ManifestValidationPanel extends Component
{
    /** @var array<int, array{file: string, status: string, errors: array<int, string>}> */
    public array $results = [];

    public int $total = 0;

    public int $valid = 0;

    public int $invalid = 0;

    public function mount(ModuleManifestValidator $validator): void
    {
        $directory = storage_path('app/module-manifests');

        if (! File::isDirectory($directory)) {
            return;
        }

        $files = File::glob(rtrim($directory, '/').'/*.json');

        foreach ($files as $file) {
            $contents = File::get($file);
            $manifest = json_decode((string) $contents, true);

            if (! is_array($manifest)) {
                $this->invalid++;
                $this->results[] = [
                    'file' => basename($file),
                    'status' => 'invalid',
                    'errors' => ['Manifest must contain a JSON object.'],
                ];

                $this->total++;

                continue;
            }

            $result = $validator->validate($manifest);

            $this->total++;

            if ($result['valid']) {
                $this->valid++;
                $this->results[] = [
                    'file' => basename($file),
                    'status' => 'valid',
                    'errors' => [],
                ];
            } else {
                $this->invalid++;
                $this->results[] = [
                    'file' => basename($file),
                    'status' => 'invalid',
                    'errors' => $result['errors'],
                ];
            }
        }
    }

    public function render(): View
    {
        return view('livewire.system.manifest-validation-panel');
    }
}
