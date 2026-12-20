<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PhpVersionManager extends Component
{
    public string $serverId;

    /** @var list<string> */
    public array $versions = ['8.1', '8.2', '8.3', '8.4'];

    /** @var list<string> */
    public array $installed = [];

    /** @var array<string, bool> */
    public array $busy = [];

    public ?string $message = null;

    public function mount(string $serverId): void
    {
        $this->serverId = $serverId;
        $this->installed = $this->versions;
    }

    public function server(): Server
    {
        return Server::where('server_id', $this->serverId)->firstOrFail();
    }

    public function sitesUsing(string $version): int
    {
        return Site::where('server_id', $this->serverId)->where('php', $version)->count();
    }

    /** @return array<int, string> */
    public function sitesUsingList(string $version): array
    {
        return Site::where('server_id', $this->serverId)->where('php', $version)->pluck('domain')->map(fn ($d) => (string) $d)->values()->all();
    }

    public function install(string $version, DaemonService $daemon): void
    {
        if (in_array($version, $this->installed, true)) {
            $this->message = 'PHP '.$version.' is already installed.';

            return;
        }

        $this->busy[$version] = true;
        try {
            if ($daemon->installPhpVersion($version)) {
                $this->installed[] = $version;
                sort($this->installed);
                $this->message = 'PHP '.$version.' installed.';
            } else {
                $this->message = 'Could not install PHP '.$version.'.';
            }
        } finally {
            unset($this->busy[$version]);
        }
    }

    public function remove(string $version, DaemonService $daemon): void
    {
        $users = $this->sitesUsingList($version);
        if (count($users) > 0) {
            $this->message = 'Cannot remove PHP '.$version.'. Sites still use it: '.implode(', ', $users).'.';

            return;
        }

        $this->busy[$version] = true;
        try {
            if ($daemon->removePhpVersion($version)) {
                $this->installed = array_values(array_diff($this->installed, [$version]));
                $this->message = 'PHP '.$version.' removed.';
            } else {
                $this->message = 'Could not remove PHP '.$version.'.';
            }
        } finally {
            unset($this->busy[$version]);
        }
    }

    public function render(): View
    {
        return view('livewire.server.php-version-manager');
    }
}
