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
use RuntimeException;

class ApplyMailProtocolsSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public bool $imap,
        public bool $pop3,
        public bool $smtp,
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->setMailProtocols($this->server, $this->imap, $this->pop3, $this->smtp)) {
            Log::error('Failed to set mail protocols on server '.$this->server->id);

            throw new RuntimeException('Daemon returned failure for email.protocol-set');
        }
    }
}
