<?php

namespace App\Services;

use App\Jobs\Server\InstallRdpSSH;
use App\Models\Server;

class RdpService
{
    /** Queue the xrdp package install on a managed server. */
    public function install(Server $server): void
    {
        InstallRdpSSH::dispatch($server);
    }
}
