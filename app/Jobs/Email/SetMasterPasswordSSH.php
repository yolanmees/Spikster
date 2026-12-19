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

class SetMasterPasswordSSH implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(
        public Server $server,
        public string $email,
        public string $passwordHash
    ) {}

    public function handle(RemoteDaemonService $daemon): void
    {
        if (! $daemon->setMasterPassword($this->server, $this->email, $this->passwordHash)) {
            Log::error("Failed to set Dovecot master password: {$this->email}");
            throw new \RuntimeException("Daemon returned failure for email.master-password-set: {$this->email}");
        }
    }
}
