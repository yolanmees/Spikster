<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\EmailService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class WebmailManager extends Component
{
    public Site $site;

    public string $message = '';

    public bool $error = false;

    public bool $isInstalling = false;

    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    public function installWebmail(EmailService $emailService): void
    {
        $this->authorize('installRoundcube', $this->site);

        $this->reset('message', 'error');
        $this->isInstalling = true;

        try {
            $emailService->installRoundcube($this->site);
            $this->message = 'Webmail install has been queued.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the webmail install.';
        } finally {
            $this->isInstalling = false;
        }
    }

    public function render(): View
    {
        return view('livewire.email.webmail-manager');
    }
}
