<?php

namespace App\Jobs\Database;

use App\Models\Server;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class InstallPhpMyAdminSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 2;

    public function __construct(
        public Site $site
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        $server = $this->site->server;

        if (! $server instanceof Server) {
            throw new RuntimeException('Server not found for site');
        }

        Log::info('Installing phpMyAdmin via daemon', [
            'site_id' => $this->site->site_id,
            'domain' => $this->site->domain,
        ]);

        $result = $daemon->send($server, 'server.package-install', ['package' => 'phpmyadmin']);

        if (! ($result['success'] ?? false)) {
            throw new RuntimeException('Daemon returned failure for phpMyAdmin install');
        }

        Log::info('phpMyAdmin installation queued via daemon', [
            'site_id' => $this->site->site_id,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('phpMyAdmin installation failed', [
            'site_id' => $this->site->site_id,
            'error' => $exception->getMessage(),
        ]);
    }
}
