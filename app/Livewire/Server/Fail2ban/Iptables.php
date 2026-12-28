<?php

namespace App\Livewire\Server\Fail2ban;

use App\Models\Server;
use App\Services\Fail2banService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Iptables extends Component
{
    public string $server_id = '';

    public ?Server $server = null;

    /** @var array<int, mixed> */
    public $iptables = [];

    public string $selectedJail = 'all';

    public string $searchIp = '';

    public function mount(string $server_id): void
    {
        $this->server_id = $server_id;
        $this->server = Server::where('server_id', $server_id)->first();
        $this->iptables = $this->getIptables();
    }

    /** @return array<int, mixed> */
    public function getIptables(): array
    {
        try {
            if (! $this->server) {
                return [];
            }
            $service = app(Fail2banService::class);

            return $service->getBannedIps($this->server);
        } catch (\Throwable) {
            return [];
        }
    }

    #[On('refreshIptables')]
    public function refresh(): void
    {
        $this->iptables = $this->getIptables();
    }

    public function unbanIp(string $ip, ?string $jail = null): void
    {
        try {
            if (! $this->server) {
                return;
            }
            $service = app(Fail2banService::class);
            $result = $service->unbanIp($this->server, $ip, $jail);

            if ($result) {
                session()->flash('success', "IP {$ip} unbanned successfully.");
                $this->refresh();
            } else {
                session()->flash('error', "Failed to unban IP {$ip}.");
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Error: '.$e->getMessage());
        }
    }

    /** @return array<int, mixed> */
    public function getFilteredIptables(): array
    {
        if (empty($this->iptables)) {
            return [];
        }

        $filtered = $this->iptables;

        if ($this->selectedJail !== 'all') {
            $filtered = array_filter($filtered, fn ($ip) => isset($ip[1]) && $ip[1] === $this->selectedJail);
        }

        if (! empty($this->searchIp)) {
            $filtered = array_filter($filtered, fn ($ip) => isset($ip[0]) && str_contains($ip[0], $this->searchIp));
        }

        return $filtered;
    }

    public function render(): View
    {
        return view('livewire.server.fail2ban.iptables');
    }
}
