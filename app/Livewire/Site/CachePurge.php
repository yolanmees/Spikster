<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\CachePurgeService;
use App\Services\CloudflareService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CachePurge extends Component
{
    public Site $site;

    public bool $configured = false;

    public bool $busy = false;

    public ?string $message = null;

    public function mount(CloudflareService $cloudflare): void
    {
        $this->configured = $cloudflare->isConfigured();
    }

    public function purge(CachePurgeService $service): void
    {
        if ($this->busy || ! $this->configured) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $this->message = $service->purge($this->site)
                ? 'Cache purged for this site.'
                : 'Could not purge the cache. Check the Cloudflare zone and token.';
        } catch (\Throwable $e) {
            $this->message = 'Could not purge the cache. Check the Cloudflare zone and token.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.cache-purge');
    }
}
