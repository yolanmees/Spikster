<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\PageCacheService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PageCache extends Component
{
    public Site $site;

    public int $ttl = 0;

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->ttl = (int) $this->site->page_cache_ttl;
    }

    public function save(PageCacheService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $ok = $service->set($this->site, $this->ttl);
            $this->message = $ok
                ? 'Page cache saved.'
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
        return view('livewire.site.page-cache');
    }
}
