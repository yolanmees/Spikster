<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\DotNetRuntimeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class DotnetRuntime extends Component
{
    public string $siteId;

    public string $script = '';

    public int $port = 5080;

    public bool $busy = false;

    public ?string $message = null;

    public string $output = '';

    public function mount(): void
    {
        $this->script = $this->site()->dotnet_script ?? '';
        $this->port = $this->site()->dotnet_port ?? 5080;
    }

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function start(DotNetRuntimeService $service): void
    {
        $this->runAction($service, 'start');
    }

    public function stop(DotNetRuntimeService $service): void
    {
        $this->runAction($service, 'stop');
    }

    public function render(): View
    {
        return view('livewire.site.dotnet-runtime', [
            'site' => $this->site(),
        ]);
    }

    private function runAction(DotNetRuntimeService $service, string $action): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->output = '';

        try {
            $result = $service->run($this->site(), $action, $this->script, $this->port);
            $this->output = $result['output'];
            $this->message = $result['success']
                ? ($action === 'start' ? '.NET app started.' : '.NET app stopped.')
                : '.NET app '.$action.' failed.';
        } catch (Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot run the .NET app.';
        } finally {
            $this->busy = false;
        }
    }
}
