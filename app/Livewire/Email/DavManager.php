<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\EmailService;
use Livewire\Component;
use Throwable;

class DavManager extends Component
{
    public Site $site;

    public string $message = '';

    public bool $error = false;

    public bool $isInstalling = false;

    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    public function installDav(EmailService $emailService): void
    {
        $this->authorize('installRoundcube', $this->site);

        $this->reset('message', 'error');
        $this->isInstalling = true;

        try {
            $emailService->setupDav($this->site);
            $this->message = 'Calendar and contacts setup has been queued.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the calendar and contacts setup.';
        } finally {
            $this->isInstalling = false;
        }
    }

    public function render()
    {
        return view('livewire.email.dav-manager');
    }
}
