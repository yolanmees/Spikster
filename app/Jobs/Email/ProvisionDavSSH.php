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

class ProvisionDavSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    /**
     * @param  list<string>  $usernames
     */
    public function __construct(
        public Server $server,
        public string $domain,
        public array $usernames
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->provisionDav($this->server, $this->domain, $this->usernames)) {
            Log::error('Failed to provision CalDAV folders on server '.$this->server->id);
            throw new \RuntimeException('Daemon returned failure for email.dav-provision');
        }
    }
}
