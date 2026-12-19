<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\RubyRuntimeService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class RubyRuntime extends Component
{
    public string $siteId;

    public string $script = '';

    public int $port = 9292;

    public bool $busy = false;

    public ?string $message = null;

    public string $output = '';

    public function mount(): void
    {
        $this->script = $this->site()->ruby_script ?? '';
        $this->port = $this->site()->ruby_port ?? 9292;
    }

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function start(RubyRuntimeService $service): void
    {
        $this->runAction($service, 'start');
    }

    public function stop(RubyRuntimeService $service): void
    {
        $this->runAction($service, 'stop');
    }

    public function render(): View
    {
        return view('livewire.site.ruby-runtime', [
            'site' => $this->site(),
        ]);
    }

    private function runAction(RubyRuntimeService $service, string $action): void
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
                ? ($action === 'start' ? 'Ruby app started.' : 'Ruby app stopped.')
                : 'Ruby app '.$action.' failed.';
        } catch (Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot run the Ruby app.';
        } finally {
            $this->busy = false;
        }
    }
}
