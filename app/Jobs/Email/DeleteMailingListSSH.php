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

class DeleteMailingListSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public string $address
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->deleteEmailMailingList($this->server, $this->address)) {
            throw new \RuntimeException("Daemon returned failure for email.mailing-list-delete: {$this->address}");
        }

        Log::info("Email mailing list deleted via daemon: {$this->address}");
    }
}
