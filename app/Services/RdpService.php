<?php

namespace App\Services;

use App\Jobs\Server\AllowRdpFirewallSSH;
use App\Jobs\Server\InstallRdpSSH;
use App\Models\Server;
use App\Models\Site;

class RdpService
{
    /** Queue the xrdp package install on a managed server. */
    public function install(Server $server): void
    {
        InstallRdpSSH::dispatch($server);
    }

    /** Queue the fixed RDP firewall port on the server that hosts a site. */
    public function allowFirewall(Site $site): void
    {
        AllowRdpFirewallSSH::dispatch($site);
    }
}
