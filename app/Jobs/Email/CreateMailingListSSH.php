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

class CreateMailingListSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    /**
     * @param  list<string>  $members
     */
    public function __construct(
        public Server $server,
        public string $address,
        public array $members
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->createEmailMailingList($this->server, $this->address, $this->members)) {
            throw new \RuntimeException("Daemon returned failure for email.mailing-list-create: {$this->address}");
        }

        Log::info("Email mailing list created via daemon: {$this->address}");
    }
}
