<?php

namespace App\Livewire\Email;

use App\Models\Server;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use Livewire\Component;

class MailProtocols extends Component
{
    public Site $site;

    public bool $pop3 = false;

    public bool $smtp = true;

    public bool $smtps = true;

    public ?string $message = null;

    public bool $ok = false;

    public function mount(): void
    {
        $this->authorize('manageEmail', $this->site);
    }

    public function save(RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        $server = $this->site->server;

        if (! $server instanceof Server) {
            $this->ok = false;
            $this->message = 'This site has no managed server.';

            return;
        }

        try {
            $this->ok = $daemon->setMailProtocols($server, $this->pop3, $this->smtp, $this->smtps);
            $this->message = $this->ok
                ? 'Mail protocols updated. IMAP stays on for mail clients.'
                : 'The daemon could not update the mail protocols.';
        } catch (\Throwable $e) {
            $this->ok = false;
            $this->message = 'The daemon could not update the mail protocols.';
        }
    }

    public function render()
    {
        return view('livewire.email.mail-protocols');
    }
}
