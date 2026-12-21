<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\SuspensionService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Suspension extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function toggle(SuspensionService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $suspended = ! (bool) $this->site->suspended;
            if ($service->set($this->site, $suspended)) {
                $this->message = $suspended
                    ? 'Site suspended. Visitors see a suspended page.'
                    : 'Site reactivated.';
            } else {
                $this->message = 'Could not update site suspension. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update site suspension. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.suspension');
    }
}
