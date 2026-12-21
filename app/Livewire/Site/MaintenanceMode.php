<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\MaintenanceModeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MaintenanceMode extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function toggle(MaintenanceModeService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->maintenance_mode;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'Maintenance mode enabled. Visitors see a 503 page.'
                    : 'Maintenance mode disabled.';
            } else {
                $this->message = 'Could not update maintenance mode. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update maintenance mode. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.maintenance-mode');
    }
}
