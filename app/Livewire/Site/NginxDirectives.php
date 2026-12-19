<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\NginxDirectivesService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NginxDirectives extends Component
{
    public Site $site;

    /** @var array<int, array{directive: string, value: string}> */
    public array $directives = [];

    public string $newDirective = 'client_max_body_size';

    public string $newValue = '';

    public bool $busy = false;

    public bool $error = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->directives = NginxDirectivesService::rules($this->site);
    }

    public function addDirective(): void
    {
        if ($this->busy) {
            return;
        }

        $this->message = null;
        $this->error = false;

        try {
            $rule = NginxDirectivesService::normalize([[
                'directive' => trim($this->newDirective),
                'value' => trim($this->newValue),
            ]])[0];
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();

            return;
        }

        foreach ($this->directives as $existing) {
            if ($existing['directive'] === $rule['directive']) {
                $this->error = true;
                $this->message = 'This directive already exists. Remove it first.';

                return;
            }
        }

        if (count($this->directives) >= NginxDirectivesService::MAX_DIRECTIVES) {
            $this->error = true;
            $this->message = 'Too many directives. Maximum is '.NginxDirectivesService::MAX_DIRECTIVES.'.';

            return;
        }

        $this->directives[] = $rule;
        $this->newValue = '';
        $this->message = 'Directive added. Click Save directives to apply it.';
    }

    public function removeDirective(int $index): void
    {
        if ($this->busy || ! isset($this->directives[$index])) {
            return;
        }

        unset($this->directives[$index]);
        $this->directives = array_values($this->directives);
        $this->message = 'Directive removed. Click Save directives to apply it.';
        $this->error = false;
    }

    public function save(NginxDirectivesService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if (! $service->save($this->site, $this->directives)) {
                $this->error = true;
                $this->message = 'Could not save directives. Check the daemon and nginx config.';

                return;
            }

            $this->site->refresh();
            $this->directives = NginxDirectivesService::rules($this->site);
            $this->message = 'Directives saved.';
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->error = true;
            $this->message = 'Could not save directives. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
        }
    }

    /** @return list<string> */
    public function options(): array
    {
        return NginxDirectivesService::directives();
    }

    public function render(): View
    {
        return view('livewire.site.nginx-directives', [
            'options' => NginxDirectivesService::directives(),
        ]);
    }
}
