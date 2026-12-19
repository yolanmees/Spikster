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

class SetMailboxAclSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public string $owner,
        public string $delegate,
        public string $access
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->setMailboxAcl($this->server, $this->owner, $this->delegate, $this->access)) {
            Log::error("Failed to set mailbox ACL: {$this->owner} for {$this->delegate}");
            throw new \RuntimeException("Daemon returned failure for email.acl-set: {$this->owner}");
        }
    }
}
