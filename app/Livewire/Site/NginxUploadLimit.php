<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\NginxUploadLimitService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NginxUploadLimit extends Component
{
    public Site $site;

    public string $limit = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->limit = $this->site->nginx_upload_limit ?? '';
    }

    public function usePreset(string $preset): void
    {
        if (! array_key_exists($preset, NginxUploadLimitService::PRESETS)) {
            return;
        }

        $this->limit = NginxUploadLimitService::PRESETS[$preset];
        $this->message = null;
    }

    public function save(NginxUploadLimitService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $normalized = NginxUploadLimitService::normalize($this->limit);

            if ($service->set($this->site, $this->limit)) {
                $this->message = $normalized === null
                    ? 'Upload limit reset to the nginx default.'
                    : 'Upload limit saved.';
            } else {
                $this->message = 'Could not update upload limit. Check the daemon and nginx config.';
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not update upload limit. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->limit = $this->site->nginx_upload_limit ?? '';
        }
    }

    public function render(): View
    {
        return view('livewire.site.nginx-upload-limit');
    }
}
