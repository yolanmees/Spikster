<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\RedirectsService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Redirects extends Component
{
    public Site $site;

    /** @var array<int, array{source: string, target: string, type: int}> */
    public array $redirects = [];

    public string $newSource = '';

    public string $newTarget = '';

    public int $newType = 301;

    public bool $busy = false;

    public bool $error = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->redirects = RedirectsService::rules($this->site);
    }

    public function addRedirect(): void
    {
        if ($this->busy) {
            return;
        }

        $this->message = null;
        $this->error = false;

        try {
            $rule = RedirectsService::normalize([[
                'source' => trim($this->newSource),
                'target' => trim($this->newTarget),
                'type' => $this->newType,
            ]])[0];
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();

            return;
        }

        foreach ($this->redirects as $existing) {
            if ($existing['source'] === $rule['source']) {
                $this->error = true;
                $this->message = 'A rule for this source already exists.';

                return;
            }
        }

        if (count($this->redirects) >= RedirectsService::MAX_RULES) {
            $this->error = true;
            $this->message = 'Too many redirect rules. Maximum is '.RedirectsService::MAX_RULES.'.';

            return;
        }

        $this->redirects[] = $rule;
        $this->newSource = '';
        $this->newTarget = '';
        $this->message = 'Rule added. Click Save redirects to apply it.';
    }

    public function removeRedirect(int $index): void
    {
        if ($this->busy || ! isset($this->redirects[$index])) {
            return;
        }

        unset($this->redirects[$index]);
        $this->redirects = array_values($this->redirects);
        $this->message = 'Rule removed. Click Save redirects to apply it.';
        $this->error = false;
    }

    public function save(RedirectsService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if (! $service->save($this->site, $this->redirects)) {
                $this->error = true;
                $this->message = 'Could not save redirects. Check the daemon and nginx config.';

                return;
            }

            $this->site->refresh();
            $this->redirects = RedirectsService::rules($this->site);
            $this->message = 'Redirects saved.';
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->error = true;
            $this->message = 'Could not save redirects. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.redirects');
    }
}
