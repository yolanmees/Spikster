<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\NodeRuntimeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class NodeRuntime extends Component
{
    public string $siteId;

    public string $script = '';

    public int $port = 3000;

    public bool $busy = false;

    public ?string $message = null;

    public string $output = '';

    public function mount(): void
    {
        $this->script = $this->site()->node_script ?? '';
        $this->port = $this->site()->node_port ?? 3000;
    }

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function start(NodeRuntimeService $service): void
    {
        $this->runAction($service, 'start');
    }

    public function stop(NodeRuntimeService $service): void
    {
        $this->runAction($service, 'stop');
    }

    public function render(): View
    {
        return view('livewire.site.node-runtime', [
            'site' => $this->site(),
        ]);
    }

    private function runAction(NodeRuntimeService $service, string $action): void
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
                ? ($action === 'start' ? 'Node app started.' : 'Node app stopped.')
                : 'Node app '.$action.' failed.';
        } catch (Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot run the Node app.';
        } finally {
            $this->busy = false;
        }
    }
}
