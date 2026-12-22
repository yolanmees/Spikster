<?php

namespace App\Jobs\Server;

use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class AllowRdpFirewallSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 2;

    public function __construct(public Site $site) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        Log::info('Opening RDP firewall port via daemon', [
            'site_id' => $this->site->site_id,
            'server_id' => $this->site->server_id,
        ]);

        if (! $this->site->server) {
            throw new RuntimeException('No server linked to site.');
        }
        $result = $daemon->send($this->site->server, 'server.firewall-allow-rdp');

        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Daemon returned failure for RDP firewall');
        }

        Log::info('RDP firewall port opened via daemon', [
            'site_id' => $this->site->site_id,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('RDP firewall action failed', [
            'site_id' => $this->site->site_id,
            'error' => $exception->getMessage(),
        ]);
    }
}
