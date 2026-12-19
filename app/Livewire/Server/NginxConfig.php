<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class NginxConfig extends Component
{
    public string $serverId;

    public ?string $output = null;

    public ?string $error = null;

    public ?string $message = null;

    public string $messageType = 'success';

    public bool $busy = false;

    public function mount(string $server_id): void
    {
        $this->serverId = $server_id;
    }

    public function test(DaemonService $daemon): void
    {
        $this->output = null;
        $this->error = null;
        $this->message = null;

        if (! Server::where('server_id', $this->serverId)->exists()) {
            $this->error = 'Server not found.';

            return;
        }

        $this->busy = true;

        try {
            $result = $daemon->send('server.nginx.test');

            if ($result['success'] ?? false) {
                $this->output = trim((string) ($result['output'] ?? '')) ?: 'Nginx config is valid.';
            } else {
                $this->error = 'Nginx config test failed. Fix the config before you reload.';
                Log::warning('Nginx config test failed from the panel', [
                    'server_id' => $this->serverId,
                    'error' => $result['error'] ?? '',
                ]);
            }
        } catch (\Throwable $exception) {
            $this->error = 'Could not test the nginx config. Check the daemon and try again.';
        } finally {
            $this->busy = false;
        }
    }

    public function reload(DaemonService $daemon): void
    {
        $this->test($daemon);

        if ($this->error !== null) {
            $this->message = 'Fix the nginx config before you reload.';
            $this->messageType = 'error';

            return;
        }

        try {
            $result = $daemon->send('reload', ['service' => 'nginx']);

            if ($result['success'] ?? false) {
                $this->message = 'Nginx config reloaded.';
                $this->messageType = 'success';
                Log::info('Nginx config reloaded from the panel', ['server_id' => $this->serverId]);
            } else {
                $this->message = 'Could not reload nginx. Check the daemon and try again.';
                $this->messageType = 'error';
            }
        } catch (\Throwable $exception) {
            $this->message = 'Could not reload nginx. Check the daemon and try again.';
            $this->messageType = 'error';
        }
    }

    public function render(): View
    {
        return view('livewire.server.nginx-config');
    }
}
