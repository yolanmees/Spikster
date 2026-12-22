<?php

namespace App\Livewire\Server\Fail2ban;

use App\Models\Server;
use App\Services\Fail2banService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class Jails extends Component
{
    public string $server_id = '';

    public ?Server $server = null;

    /** @var array<int, mixed> */
    public $jails = [];

    /** @var array<string, mixed> */
    public $statistics = [];

    public bool $isLoading = true;

    public function mount(string $server_id): void
    {
        $this->server_id = $server_id;
        $this->server = Server::where('server_id', $server_id)->first();
        $this->loadJails();
        $this->loadStatistics();
    }

    public function loadJails(): void
    {
        try {
            if (! $this->server) {
                return;
            }
            $service = app(Fail2banService::class);
            $this->jails = $service->getJails($this->server);
        } catch (\Throwable $e) {
            session()->flash('error', 'Failed to load jails: '.$e->getMessage());
        } finally {
            $this->isLoading = false;
        }
    }

    public function loadStatistics(): void
    {
        try {
            if (! $this->server) {
                return;
            }
            $service = app(Fail2banService::class);
            $this->statistics = $service->getStatistics($this->server);
        } catch (\Throwable) {
            // silently fail
        }
    }

    #[On('refreshJails')]
    public function refresh(): void
    {
        $this->isLoading = true;
        $this->loadJails();
        $this->loadStatistics();
    }

    public function viewJailDetails(string $jailName): void
    {
        $this->dispatch('showJailDetails', jailName: $jailName);
    }

    public function render(): View
    {
        return view('livewire.server.fail2ban.jails');
    }
}
