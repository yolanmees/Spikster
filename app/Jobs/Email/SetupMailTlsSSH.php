<?php

namespace App\Jobs\Email;

use App\Models\Server;
use App\Services\RemoteDaemonService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SetupMailTlsSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public string $domain
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->setupMailTls($this->server, $this->domain)) {
            Log::error('Failed to apply mail TLS certificate on server '.$this->server->id);
            throw new \RuntimeException('Daemon returned failure for email.mail-tls-setup');
        }
    }
}
