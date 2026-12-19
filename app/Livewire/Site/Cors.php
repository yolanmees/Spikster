<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\CorsService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Cors extends Component
{
    public Site $site;

    /** @var array<int, string> */
    public array $origins = [];

    /** @var array<int, string> */
    public array $methods = [];

    public string $newOrigin = '';

    public string $newMethod = 'GET';

    public bool $busy = false;

    public bool $error = false;

    public ?string $message = null;

    public function mount(): void
    {
        $rule = CorsService::rules($this->site);
        $this->origins = $rule['origins'];
        $this->methods = $rule['methods'];
    }

    public function addOrigin(): void
    {
        if ($this->busy) {
            return;
        }

        $this->message = null;
        $this->error = false;

        try {
            $clean = CorsService::normalize([$this->newOrigin], $this->methods)['origins'][0];
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();

            return;
        }

        if ($this->origins !== [] && (in_array($clean, $this->origins, true) || in_array('*', $this->origins, true) || $clean === '*')) {
            $this->error = true;
            $this->message = 'This origin is already set.';

            return;
        }

        if ($clean === '*') {
            $this->origins = ['*'];
        } else {
            $this->origins[] = $clean;
        }
        $this->newOrigin = '';
        $this->message = 'Origin added. Click Save CORS to apply it.';
    }

    public function removeOrigin(int $index): void
    {
        if ($this->busy || ! isset($this->origins[$index])) {
            return;
        }

        unset($this->origins[$index]);
        $this->origins = array_values($this->origins);
        $this->message = 'Origin removed. Click Save CORS to apply it.';
        $this->error = false;
    }

    public function addMethod(): void
    {
        if ($this->busy) {
            return;
        }

        $this->message = null;
        $this->error = false;

        try {
            $clean = CorsService::normalize($this->origins, [$this->newMethod])['methods'][0];
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();

            return;
        }

        if (in_array($clean, $this->methods, true)) {
            $this->error = true;
            $this->message = 'This method is already set.';

            return;
        }

        $this->methods[] = $clean;
        $this->newMethod = 'GET';
        $this->message = 'Method added. Click Save CORS to apply it.';
    }

    public function removeMethod(int $index): void
    {
        if ($this->busy || ! isset($this->methods[$index])) {
            return;
        }

        unset($this->methods[$index]);
        $this->methods = array_values($this->methods);
        $this->message = 'Method removed. Click Save CORS to apply it.';
        $this->error = false;
    }

    public function clear(): void
    {
        if ($this->busy) {
            return;
        }

        $this->origins = [];
        $this->methods = [];
        $this->message = 'No CORS headers will be sent. Click Save CORS to apply it.';
        $this->error = false;
    }

    public function save(CorsService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if (! $service->save($this->site, $this->origins, $this->methods)) {
                $this->error = true;
                $this->message = 'Could not save CORS. Check the daemon and nginx config.';

                return;
            }

            $this->site->refresh();
            $rule = CorsService::rules($this->site);
            $this->origins = $rule['origins'];
            $this->methods = $rule['methods'];
            $this->message = 'CORS saved.';
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->error = true;
            $this->message = 'Could not save CORS. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.cors');
    }
}
