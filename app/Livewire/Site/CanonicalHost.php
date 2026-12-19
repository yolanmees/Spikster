<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\CanonicalHostService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CanonicalHost extends Component
{
    public Site $site;

    public ?string $mode = null;

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->mode = $this->site->canonical_mode;
    }

    public function save(CanonicalHostService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->mode = ($this->mode === '') ? null : $this->mode;

        try {
            if ($service->set($this->site, $this->mode)) {
                $this->message = $this->mode === null
                    ? 'Preferred domain reset. No host redirect is active.'
                    : 'Preferred domain saved. The other www form now redirects to this one.';
            } else {
                $this->message = 'Could not update the preferred domain. Check the daemon and nginx config.';
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not update the preferred domain. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.canonical-host');
    }
}
