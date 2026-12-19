<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\MailTlsService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class MailTlsManager extends Component
{
    public Site $site;

    /** @var array<string, mixed> */
    public array $status = [];

    public string $message = '';

    public bool $error = false;

    public bool $isApplying = false;

    public function mount(Site $site, MailTlsService $tls): void
    {
        $this->site = $site;
        $this->status = $tls->status($site);
    }

    public function applyCertificate(MailTlsService $tls): void
    {
        $this->authorize('installRoundcube', $this->site);

        $this->reset('message', 'error');
        $this->isApplying = true;

        try {
            $tls->apply($this->site);
            $this->message = 'The site certificate has been queued for mail, webmail and DAV.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the mail certificate.';
        } finally {
            $this->isApplying = false;
        }
    }

    public function render(): View
    {
        return view('livewire.email.mail-tls-manager');
    }
}
