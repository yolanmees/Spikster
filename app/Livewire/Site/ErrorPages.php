<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\ErrorPagesService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ErrorPages extends Component
{
    public Site $site;

    public string $page403 = '';

    public string $page404 = '';

    public string $page500 = '';

    public string $page502 = '';

    public string $page503 = '';

    public string $page504 = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $pages = ErrorPagesService::pages($this->site);
        $this->page403 = $pages[403] ?? '';
        $this->page404 = $pages[404] ?? '';
        $this->page500 = $pages[500] ?? '';
        $this->page502 = $pages[502] ?? '';
        $this->page503 = $pages[503] ?? '';
        $this->page504 = $pages[504] ?? '';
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
                403 => $this->page403,
                404 => $this->page404,
                500 => $this->page500,
                502 => $this->page502,
                503 => $this->page503,
                504 => $this->page504,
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

    public function render(): View
    {
        return view('livewire.site.error-pages');
    }
}
