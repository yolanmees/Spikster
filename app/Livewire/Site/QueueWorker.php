<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\QueueWorkerService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class QueueWorker extends Component
{
    public string $siteId;

    public string $queue = 'default';

    public int $processes = 1;

    public bool $busy = false;

    public ?string $message = null;

    public string $output = '';

    public function mount(): void
    {
        $this->queue = $this->site()->queue_name ?? 'default';
        $this->processes = $this->site()->queue_processes ?? 1;
    }

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function start(QueueWorkerService $service): void
    {
        $this->runAction($service, 'start');
    }

    public function stop(QueueWorkerService $service): void
    {
        $this->runAction($service, 'stop');
    }

    public function render(): View
    {
        return view('livewire.site.queue-worker', [
            'site' => $this->site(),
        ]);
    }

    private function runAction(QueueWorkerService $service, string $action): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->output = '';

        try {
            $result = $service->run($this->site(), $action, $this->queue, $this->processes);
            $this->output = $result['output'];
            $this->message = $result['success']
                ? ($action === 'start' ? 'Queue worker started.' : 'Queue worker stopped.')
                : 'Queue worker '.$action.' failed.';
        } catch (Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot run the queue worker.';
        } finally {
            $this->busy = false;
        }
    }
}
