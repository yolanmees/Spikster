<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\RequestTimeoutService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class RequestTimeout extends Component
{
    public Site $site;

    public string $timeout = '';

    public bool $busy = false;

    public ?string $message = null;

    public bool $error = false;

    public function mount(): void
    {
        $this->timeout = $this->site->request_timeout !== null ? (string) $this->site->request_timeout : '';
    }

    public function usePreset(string $preset): void
    {
        if (! array_key_exists($preset, RequestTimeoutService::PRESETS)) {
            return;
        }

        $seconds = RequestTimeoutService::PRESETS[$preset];
        $this->timeout = $seconds === 0 ? '' : (string) $seconds;
        $this->message = null;
        $this->error = false;
    }

    public function save(RequestTimeoutService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            $normalized = RequestTimeoutService::normalize($this->timeout);

            if ($service->set($this->site, $this->timeout)) {
                $this->message = $normalized === 0
                    ? 'Request timeout reset to the nginx default.'
                    : 'Request timeout saved.';
            } else {
                $this->message = 'Could not update request timeout. Check the daemon and nginx config.';
                $this->error = true;
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
            $this->error = true;
        } catch (\Throwable $e) {
            $this->message = 'Could not update request timeout. Check the daemon and nginx config.';
            $this->error = true;
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->timeout = $this->site->request_timeout !== null ? (string) $this->site->request_timeout : '';
        }
    }

    public function render(): View
    {
        return view('livewire.site.request-timeout');
    }
}
