<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\HttpsRedirectService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class HttpsRedirect extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function toggle(HttpsRedirectService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->https_redirect;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'HTTP requests now redirect to HTTPS.'
                    : 'HTTP redirect disabled.';
            } else {
                $this->message = 'Could not update the redirect. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update the redirect. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.https-redirect');
    }
}
