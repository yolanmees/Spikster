<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\ReverseProxyService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ReverseProxy extends Component
{
    public Site $site;

    public string $target = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->target = $this->site->proxy_target ?? '';
    }

    public function save(ReverseProxyService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $ok = $service->set($this->site, $this->target);
            $this->message = $ok
                ? ($this->target === '' ? 'Reverse proxy cleared.' : 'Reverse proxy saved. Requests now go to your app.')
                : 'Could not save. Check the daemon and nginx config.';
        } catch (\Throwable $e) {
            $this->message = 'Could not save. Use a local target like http://127.0.0.1:3000.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->target = $this->site->proxy_target ?? '';
        }
    }

    public function clear(ReverseProxyService $service): void
    {
        $this->target = '';
        $this->save($service);
    }

    public function render(): View
    {
        return view('livewire.site.reverse-proxy');
    }
}
