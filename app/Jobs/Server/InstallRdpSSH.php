<?php

namespace App\Jobs\Server;

use App\Models\Server;
use App\Services\RemoteDaemonService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class InstallRdpSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(public Server $server) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        Log::info('Installing RDP via daemon', [
            'server_id' => $this->server->server_id,
        ]);

        $result = $daemon->send($this->server, 'server.package-install', ['package' => 'xrdp']);

        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Daemon returned failure for RDP install');
        }

        Log::info('RDP install queued via daemon', [
            'server_id' => $this->server->server_id,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('RDP install failed', [
            'server_id' => $this->server->server_id,
            'error' => $exception->getMessage(),
        ]);
    }
}
