<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DiskManager extends Component
{
    public string $serverId;

    /** @var array<int, mixed> */
    public array $disks = [];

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
            $this->disks = [];
            $this->error = 'Server not found.';
            $this->loading = false;

            return;
        }

        try {
            $result = app(DaemonService::class)->send('server.disk-list');
            $decoded = json_decode((string) ($result['output'] ?? ''), true);

            if (! ($result['success'] ?? false) || ! is_array($decoded) || ! is_array($decoded['disks'] ?? null)) {
                $this->disks = [];
                $this->error = 'Could not read the disk list. Check the daemon and try again.';
            } else {
                $this->disks = array_values($decoded['disks']);
            }
        } catch (\Throwable $exception) {
            $this->disks = [];
            $this->error = 'Could not read the disk list. Check the daemon and try again.';
        }

        $this->loading = false;
    }

    public function formatBytes(mixed $bytes): string
    {
        $value = (float) $bytes;

        foreach (['B', 'KB', 'MB', 'GB', 'TB', 'PB'] as $unit) {
            if ($value < 1024 || $unit === 'PB') {
                return number_format($value, $value >= 100 || $unit === 'B' ? 0 : 1).' '.$unit;
            }

            $value /= 1024;
        }

        return '0 B';
    }

    public function render(): View
    {
        return view('livewire.server.disk-manager');
    }
}
