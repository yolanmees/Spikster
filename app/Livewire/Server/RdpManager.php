<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\RdpService;
use Livewire\Component;
use Throwable;

class RdpManager extends Component
{
    public string $server_id;

    public Server $server;

    public string $message = '';

    public bool $error = false;

    public bool $isInstalling = false;

    public function mount($server_id): void
    {
        $this->server_id = (string) $server_id;
        $this->server = Server::where('server_id', $this->server_id)->firstOrFail();
    }

    public function installRdp(RdpService $rdpService): void
    {
        $this->authorize('update', $this->server);

        $this->reset('message', 'error');
        $this->isInstalling = true;

        try {
            $rdpService->install($this->server);
            $this->message = 'RDP install has been queued.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the RDP install.';
        } finally {
            $this->isInstalling = false;
        }
    }

    public function render()
    {
        return view('livewire.server.rdp-manager');
    }
}
