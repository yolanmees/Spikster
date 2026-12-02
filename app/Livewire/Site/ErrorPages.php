<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\ErrorPagesService;
use Livewire\Component;

class ErrorPages extends Component
{
    public Site $site;

    public string $page404 = '';

    public string $page500 = '';

    public string $page503 = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $pages = ErrorPagesService::pages($this->site);
        $this->page404 = $pages[404] ?? '';
        $this->page500 = $pages[500] ?? '';
        $this->page503 = $pages[503] ?? '';
    }

    public function save(ErrorPagesService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $pages = [
                404 => $this->page404,
                500 => $this->page500,
                503 => $this->page503,
            ];

            if ($service->save($this->site, $pages)) {
                $this->message = 'Custom error pages saved.';
            } else {
                $this->message = 'Could not save error pages. Check the daemon and nginx config.';
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not save error pages. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
        }
    }

    public function render()
    {
        return view('livewire.site.error-pages');
    }
}
