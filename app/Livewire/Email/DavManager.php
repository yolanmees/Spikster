<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\EmailService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class DavManager extends Component
{
    public Site $site;

    public string $message = '';

    public bool $error = false;

    public bool $isInstalling = false;

    public bool $isProvisioning = false;

    /** @var array<string, string> */
    public array $discovery = [];

    public function mount(Site $site): void
    {
        $this->site = $site;
        $this->discovery = EmailService::davDiscoveryUrls($site->domain);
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

    public function provisionDav(EmailService $emailService): void
    {
        $this->authorize('installRoundcube', $this->site);

        $this->reset('message', 'error');
        $this->isProvisioning = true;

        try {
            $emailService->provisionDav($this->site);
            $this->message = 'Calendar and contacts folders have been queued for your mailboxes.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the calendar and contacts folders.';
        } finally {
            $this->isProvisioning = false;
        }
    }

    public function render(): View
    {
        return view('livewire.email.dav-manager');
    }
}
