<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\TlsVersionService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class TlsVersion extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function set(string $version, TlsVersionService $service): void
    {
        if ($this->busy) {
            return;
        }

        if ($version !== '' && ! in_array($version, TlsVersionService::VERSIONS, true)) {
            $this->message = 'Unsupported TLS version.';

            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $requested = $version === '' ? null : $version;
            if ($service->set($this->site, $requested)) {
                $this->message = $requested === null
                    ? 'TLS version is back to the nginx default.'
                    : 'Minimum TLS version is now '.$requested.'.';
            } else {
                $this->message = 'Could not update TLS version. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update TLS version. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.tls-version');
    }
}
