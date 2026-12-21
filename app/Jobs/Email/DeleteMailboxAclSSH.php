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

class DeleteMailboxAclSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public string $owner,
        public string $delegate
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->deleteMailboxAcl($this->server, $this->owner, $this->delegate)) {
            Log::error("Failed to delete mailbox ACL: {$this->owner} for {$this->delegate}");
            throw new \RuntimeException("Daemon returned failure for email.acl-delete: {$this->owner}");
        }
    }
}
