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

class SetupDavSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public ?string $domain = null
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->setupDav($this->server, $this->domain)) {
            Log::error('Failed to set up CalDAV and CardDAV on server '.$this->server->id);
            throw new \RuntimeException('Daemon returned failure for email.dav-setup');
        }
    }
}
