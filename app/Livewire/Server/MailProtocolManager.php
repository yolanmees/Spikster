<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\MailProtocolService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class MailProtocolManager extends Component
{
    public string $server_id;

    public Server $server;

    public bool $imap = true;

    public bool $pop3 = true;

    public bool $smtp = true;

    public string $message = '';

    public bool $error = false;

    public function mount(string $server_id, MailProtocolService $protocols): void
    {
        $this->server_id = (string) $server_id;
        $this->server = Server::where('server_id', $this->server_id)->firstOrFail();

        $status = $protocols->status($this->server);
        $this->imap = $status['imap'];
        $this->pop3 = $status['pop3'];
        $this->smtp = $status['smtp'];
    }

    public function save(MailProtocolService $protocols): void
    {
        $this->authorize('update', $this->server);

        $this->reset('message', 'error');

        if (! $this->imap && ! $this->pop3 && ! $this->smtp) {
            $this->error = true;
            $this->message = 'At least one mail protocol must stay enabled.';

            return;
        }

        try {
            $protocols->update($this->server, $this->imap, $this->pop3, $this->smtp);
            $this->message = 'Mail protocol changes have been queued.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the mail protocol changes.';
        }
    }

    public function render(): View
    {
        return view('livewire.server.mail-protocol-manager');
    }
}
