<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ProcessManager extends Component
{
    public string $serverId;

    public string $sort = 'cpu';

    public string $direction = 'desc';

    /** @var array<int, mixed> */
    public array $processes = [];

    public bool $loading = true;

    public ?string $error = null;

    public ?int $confirmPid = null;

    private const SORT_FIELDS = ['pid', 'user', 'cpu', 'memory', 'time', 'command'];

    private const SIGNALS = ['TERM', 'KILL'];

    public function mount(string $server_id): void
    {
        $this->serverId = $server_id;
        $this->refresh();
    }

    public function refresh(): void
    {
        $this->loading = true;
        $this->error = null;

        if (! in_array($this->sort, self::SORT_FIELDS, true)) {
            $this->sort = 'cpu';
        }

        if (! in_array($this->direction, ['asc', 'desc'], true)) {
            $this->direction = 'desc';
        }

        $server = Server::where('server_id', $this->serverId)->first();
        if (! $server) {
            $this->processes = [];
            $this->error = 'Server not found.';
            $this->loading = false;

            return;
        }

        try {
            $result = app(DaemonService::class)->send('server.process-list', [
                'sort' => $this->sort,
                'desc' => $this->direction === 'desc' ? 'true' : 'false',
            ]);

            $decoded = json_decode((string) ($result['output'] ?? ''), true);

            if (! ($result['success'] ?? false) || ! is_array($decoded) || ! is_array($decoded['processes'] ?? null)) {
                $this->processes = [];
                $this->error = 'Could not read the process list. Check the daemon and try again.';
            } else {
                $this->processes = array_values($decoded['processes']);
            }
        } catch (\Throwable $exception) {
            $this->processes = [];
            $this->error = 'Could not read the process list. Check the daemon and try again.';
        }

        $this->loading = false;
    }

    public function confirmKill(int $pid): void
    {
        if (! $this->ownsProcess($pid)) {
            return;
        }

        $this->confirmPid = $pid;
    }

    public function cancelKill(): void
    {
        $this->confirmPid = null;
    }

    public function kill(string $signal, DaemonService $daemon): void
    {
        if ($this->confirmPid === null || ! $this->ownsProcess($this->confirmPid) || ! in_array($signal, self::SIGNALS, true)) {
            $this->confirmPid = null;

            return;
        }

        $pid = $this->confirmPid;
        $this->confirmPid = null;

        try {
            $result = $daemon->send('server.process-kill', [
                'pid' => (string) $pid,
                'signal' => $signal,
            ]);
            session()->flash($result['success'] ?? false ? 'success' : 'error',
                $result['success'] ?? false
                    ? "Sent {$signal} to process {$pid}."
                    : "Could not signal process {$pid}. Check the daemon and the process id.");
        } catch (\Throwable $exception) {
            session()->flash('error', "Could not signal process {$pid}. Check the daemon and the process id.");
        }

        $this->refresh();
    }

    public function render(): View
    {
        return view('livewire.server.process-manager');
    }

    private function ownsProcess(int $pid): bool
    {
        foreach ($this->processes as $process) {
            if ((int) ($process['pid'] ?? 0) === $pid) {
                return true;
            }
        }

        return false;
    }
}
