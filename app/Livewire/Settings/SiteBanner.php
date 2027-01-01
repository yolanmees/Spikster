<?php

namespace App\Livewire\Settings;

use App\Services\SiteBannerService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SiteBanner extends Component
{
    public string $text = '';

    public bool $active = false;

    public function mount(): void
    {
        $service = app(SiteBannerService::class);
        $this->text = (string) ($service->text() ?? '');
        $this->active = $service->isActive();
    }

    public function save(): void
    {
        $this->validate([
            'text' => ['nullable', 'string', 'max:500'],
        ]);

        app(SiteBannerService::class)->save($this->text, $this->active);

        session()->flash('message', 'Banner saved.');
    }

    public function render(): View
    {
        return view('livewire.settings.site-banner', [
            'service' => app(SiteBannerService::class),
        ]);
    }
}
