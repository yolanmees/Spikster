<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\FileIntegrityService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class FileIntegrity extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public bool $ok = false;

    public ?int $filesCount = null;

    public ?int $changeCount = null;

    /** @var array<int, mixed> */
    public array $changes = [];

    public function generate(FileIntegrityService $integrity): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->filesCount = null;
        $this->changeCount = null;
        $this->changes = [];

        try {
            $result = $integrity->generateBaseline($this->site);

            if (! empty($result['generated'])) {
                $this->ok = true;
                $this->filesCount = (int) ($result['files_count'] ?? 0);
                $this->message = 'Baseline saved for '.$this->filesCount.' files.';
            } else {
                $this->ok = false;
                $this->message = 'Could not save the baseline. '.($result['error'] ?? 'Check the site folder.');
            }
        } catch (\Throwable $e) {
            $this->ok = false;
            $this->message = 'Could not save the baseline. Check the site folder.';
        } finally {
            $this->busy = false;
        }
    }

    public function verify(FileIntegrityService $integrity): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->filesCount = null;
        $this->changeCount = null;
        $this->changes = [];

        try {
            $result = $integrity->verify($this->site);

            if (! empty($result['error'])) {
                $this->ok = false;
                $this->message = 'Could not check files. '.$result['error'];
            } elseif (! array_key_exists('verified', $result)) {
                $this->ok = false;
                $this->message = 'Could not check files. Generate a baseline first.';
            } else {
                $this->ok = (bool) $result['verified'];
                $this->changeCount = (int) ($result['total_changes'] ?? 0);
                $this->changes = $result['changes'] ?? [];
                $this->message = $this->ok
                    ? 'No file changes found.'
                    : $this->changeCount.' file changes found.';
            }
        } catch (\Throwable $e) {
            $this->ok = false;
            $this->message = 'Could not check files. Generate a baseline first.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.file-integrity');
    }
}
