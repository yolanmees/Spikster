<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\CompressionService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Compression extends Component
{
    public Site $site;

    public string $mode = 'gzip';

    public bool $browserCache = false;

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->mode = $this->site->compression_mode ?? 'gzip';
        $this->browserCache = (bool) $this->site->browser_cache;
    }

    public function save(CompressionService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $ok = $service->set($this->site, $this->mode, $this->browserCache);
            $this->message = $ok
                ? 'Compression and browser cache saved.'
                : 'Could not save. Check the daemon and nginx config.';
        } catch (\Throwable $e) {
            $this->message = 'Could not save. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.compression');
    }
}
