<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\MaintenanceModeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MaintenanceBypass extends Component
{
    public Site $site;

    /** @var list<string> */
    public array $ips = [];

    public string $newIp = '';

    public ?string $message = null;

    public bool $error = false;

    public bool $busy = false;

    public function mount(MaintenanceModeService $service): void
    {
        $this->ips = $service->bypassIps($this->site);
    }

    public function addIp(MaintenanceModeService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->newIp = trim($this->newIp);
        $this->validate([
            'newIp' => ['required', 'ip'],
        ], [
            'newIp.ip' => 'Enter a valid IP address.',
        ]);

        $ip = MaintenanceModeService::normalizeIps([$this->newIp])[0] ?? $this->newIp;

        if (in_array($ip, $this->ips, true)) {
            $this->error = true;
            $this->message = 'This IP is already in the list.';

            return;
        }

        $this->applyIps($service, [...$this->ips, $ip], 'IP added to the bypass list.');
    }

    public function removeIp(string $ip, MaintenanceModeService $service): void
    {
        $ips = array_values(array_filter(
            $this->ips,
            fn (string $item): bool => $item !== $ip,
        ));

        $this->applyIps($service, $ips, 'IP removed from the bypass list.');
    }

    public function render(): View
    {
        return view('livewire.site.maintenance-bypass');
    }

    /**
     * @param  list<string>  $ips
     */
    private function applyIps(MaintenanceModeService $service, array $ips, string $success): void
    {
        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if (! $service->setBypassIps($this->site, $ips)) {
                $this->error = true;
                $this->message = 'Could not update the bypass list. Check the daemon and nginx config.';

                return;
            }

            $this->site->refresh();
            $this->ips = $service->bypassIps($this->site);
            $this->newIp = '';
            $this->message = $success;
        } catch (\Throwable $e) {
            $this->error = true;
            $this->message = 'Could not update the bypass list. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
        }
    }
}
