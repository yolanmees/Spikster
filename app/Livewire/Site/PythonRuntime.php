<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\PythonRuntimeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class PythonRuntime extends Component
{
    public string $siteId;

    public string $script = '';

    public int $port = 8000;

    public bool $busy = false;

    public ?string $message = null;

    public string $output = '';

    public function mount(): void
    {
        $this->script = $this->site()->python_script ?? '';
        $this->port = $this->site()->python_port ?? 8000;
    }

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function start(PythonRuntimeService $service): void
    {
        $this->runAction($service, 'start');
    }

    public function stop(PythonRuntimeService $service): void
    {
        $this->runAction($service, 'stop');
    }

    public function render(): View
    {
        return view('livewire.site.python-runtime', [
            'site' => $this->site(),
        ]);
    }

    private function runAction(PythonRuntimeService $service, string $action): void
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
                ? ($action === 'start' ? 'Python app started.' : 'Python app stopped.')
                : 'Python app '.$action.' failed.';
        } catch (Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot run the Python app.';
        } finally {
            $this->busy = false;
        }
    }
}
