<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\PhpFpmReloadService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PhpFpmReload extends Component
{
    public string $siteId;

    public bool $busy = false;

    public ?string $message = null;

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function reload(PhpFpmReloadService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $site = $this->site();
            $this->message = $service->reload($site)
                ? 'PHP FPM reloaded for this site version.'
                : 'Could not reload PHP FPM. Check the daemon and pool config.';
        } catch (\Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot reload PHP FPM for this site.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.php-fpm-reload', [
            'site' => $this->site(),
        ]);
    }
}
