<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\HstsService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Hsts extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public ?int $maxAge = null;

    public function mount(): void
    {
        $this->maxAge = $this->site->hsts_max_age ?? HstsService::DEFAULT_MAX_AGE;
    }

    public function toggle(HstsService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->hsts;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'HSTS is on for HTTPS visitors.'
                    : 'HSTS is off.';
            } else {
                $this->message = 'Could not update HSTS. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update HSTS. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function saveMaxAge(HstsService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->validate([
            'maxAge' => 'required|integer|min:0|max:'.HstsService::MAX_MAX_AGE,
        ]);

        $this->busy = true;
        $this->message = null;

        try {
            if ($service->setMaxAge($this->site, (int) $this->maxAge)) {
                $this->message = 'HSTS max age is now '.$this->maxAge.' seconds.';
            } else {
                $this->message = 'Could not update HSTS max age. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update HSTS max age. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->maxAge = $this->site->hsts_max_age ?? HstsService::DEFAULT_MAX_AGE;
        }
    }

    public function render(): View
    {
        return view('livewire.site.hsts');
    }
}
