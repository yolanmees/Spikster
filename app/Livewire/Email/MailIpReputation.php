<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class MailIpReputation extends Component
{
    public Site $site;

    /** @var array<int, mixed> */
    public array $results = [];

    public bool $listed = false;

    public string $message = '';

    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    public function check(RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        $ip = (string) ($this->site->server->ip ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            $this->results = [];
            $this->listed = false;
            $this->message = 'No IPv4 address is set for this server.';

            return;
        }

        if (! $this->site->server) {
            $this->message = 'No server linked.';

            return;
        }
        try {
            $result = $daemon->send($this->site->server, 'email.ip-reputation', ['ip' => $ip]);
        } catch (Throwable) {
            $this->results = [];
            $this->listed = false;
            $this->message = 'Could not check this mail IP.';

            return;
        }

        if (! ($result['success'] ?? false)) {
            $this->results = [];
            $this->listed = false;
            $this->message = 'Could not check this mail IP.';

            return;
        }

        $report = json_decode((string) ($result['output'] ?? ''), true);
        $this->results = is_array($report) && is_array($report['results'] ?? null) ? $report['results'] : [];
        $this->listed = is_array($report) && (bool) ($report['listed'] ?? false);
        $this->message = $this->listed ? 'This IP is listed on a blocklist.' : 'This IP is not listed.';
    }

    public function render(): View
    {
        return view('livewire.email.mail-ip-reputation');
    }
}
