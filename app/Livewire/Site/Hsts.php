<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\HstsService;
use Livewire\Component;

class Hsts extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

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

    public function render()
    {
        return view('livewire.site.hsts');
    }
}
