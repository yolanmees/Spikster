<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\OpcacheService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Opcache extends Component
{
    public string $siteId;

    public bool $busy = false;

    public ?string $message = null;

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function toggle(OpcacheService $service): void
    {
        if ($this->busy) {
            return;
        }

        $site = $this->site();

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $site->opcache_enabled;
            if ($service->set($site, $enabled)) {
                $this->message = $enabled
                    ? 'OPcache is on for this site.'
                    : 'OPcache is off for this site.';
            } else {
                $this->message = 'Could not update OPcache. Check the daemon and PHP FPM config.';
            }
        } catch (\Throwable $e) {
            $this->message = $e->getMessage() ?: 'Could not update OPcache. Check the daemon and PHP FPM config.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.opcache', [
            'enabled' => (bool) $this->site()->opcache_enabled,
        ]);
    }
}
