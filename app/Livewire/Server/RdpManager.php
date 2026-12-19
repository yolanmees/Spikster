<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Models\Site;
use App\Services\RdpService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class RdpManager extends Component
{
    public string $server_id;

    public Server $server;

    public string $message = '';

    public bool $error = false;

    public bool $isInstalling = false;

    public bool $isOpeningFirewall = false;

    public function mount(int $server_id): void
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

    public function openFirewall(string $siteId, RdpService $rdpService): void
    {
        $this->authorize('update', $this->server);

        $site = Site::where('site_id', $siteId)->where('server_id', $this->server->id)->firstOrFail();
        $this->authorize('update', $site);

        $this->reset('message', 'error');
        $this->isOpeningFirewall = true;

        try {
            $rdpService->allowFirewall($site);
            $this->message = 'Port 3389 has been opened on the site server.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not open port 3389.';
        } finally {
            $this->isOpeningFirewall = false;
        }
    }

    public function render(): View
    {
        return view('livewire.server.rdp-manager');
    }
}
