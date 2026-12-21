<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\DirectoryListingService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DirectoryListing extends Component
{
    public Site $site;

    public bool $busy = false;

    public ?string $message = null;

    public function toggle(DirectoryListingService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $enabled = ! (bool) $this->site->directory_listing;
            if ($service->set($this->site, $enabled)) {
                $this->message = $enabled
                    ? 'Directory listing is on. Visitors can browse folders without an index file.'
                    : 'Directory listing is off.';
            } else {
                $this->message = 'Could not update directory listing. Check the daemon and nginx config.';
            }
        } catch (\Throwable $e) {
            $this->message = 'Could not update directory listing. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render(): View
    {
        return view('livewire.site.directory-listing');
    }
}
