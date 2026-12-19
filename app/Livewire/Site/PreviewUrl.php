<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\PreviewUrlService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PreviewUrl extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public ?string $url = null;

    public function mount(): void
    {
        $this->url = PreviewUrlService::urlFor($this->site);
    }

    public function toggle(PreviewUrlService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            if ($this->site->preview_port === null) {
                $ok = $service->enable($this->site);
                $this->message = $ok
                    ? 'Preview URL enabled. The site is now visible on the server IP.'
                    : 'Could not enable the preview URL. Check the daemon and nginx config.';
            } else {
                $ok = $service->disable($this->site);
                $this->message = $ok
                    ? 'Preview URL disabled. The temporary vhost is removed.'
                    : 'Could not disable the preview URL. Check the daemon and nginx config.';
            }
        } catch (\RuntimeException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not update the preview URL. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->url = PreviewUrlService::urlFor($this->site);
        }
    }

    public function render(): View
    {
        return view('livewire.site.preview-url');
    }
}
