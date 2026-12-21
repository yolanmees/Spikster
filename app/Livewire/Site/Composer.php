<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\ComposerService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class Composer extends Component
{
    public string $siteId;

    public string $action = 'install';

    public bool $busy = false;

    public ?string $message = null;

    public string $output = '';

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function run(ComposerService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->output = '';

        try {
            $result = $service->run($this->site(), $this->action);
            $this->output = $result['output'];
            $this->message = $result['success']
                ? 'Composer '.$this->action.' finished.'
                : 'Composer '.$this->action.' failed.';
        } catch (Throwable $e) {
            $this->message = $e->getMessage() ?: 'Cannot run Composer for this site.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.composer', [
            'site' => $this->site(),
        ]);
    }
}
