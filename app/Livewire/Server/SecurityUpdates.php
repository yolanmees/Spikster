<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SecurityUpdates extends Component
{
    public string $serverId;

    /** @var array<int, mixed> */
    public array $updates = [];

    public int $securityCount = 0;

    public bool $loading = true;

    public ?string $error = null;

    public function mount(string $server_id): void
    {
        $this->serverId = $server_id;
        $this->refresh();
    }

    public function refresh(): void
    {
        $this->loading = true;
        $this->error = null;

        $server = Server::where('server_id', $this->serverId)->first();

        if (! $server) {
            $this->updates = [];
            $this->securityCount = 0;
            $this->error = 'Server not found.';
            $this->loading = false;

            return;
        }

        try {
            $result = app(DaemonService::class)->send('server.security-updates');
            $decoded = json_decode((string) ($result['output'] ?? ''), true);

            if (! ($result['success'] ?? false) || ! is_array($decoded) || ! is_array($decoded['updates'] ?? null)) {
                $this->updates = [];
                $this->securityCount = 0;
                $this->error = 'Could not read the security updates. Check the daemon and try again.';
            } else {
                $this->updates = array_values($decoded['updates']);
                $this->securityCount = (int) ($decoded['security_count'] ?? 0);
            }
        } catch (\Throwable $exception) {
            $this->updates = [];
            $this->securityCount = 0;
            $this->error = 'Could not read the security updates. Check the daemon and try again.';
        }

        $this->loading = false;
    }

    public function render(): View
    {
        return view('livewire.server.security-updates');
    }
}
