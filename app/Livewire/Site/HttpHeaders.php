<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\HttpHeadersService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class HttpHeaders extends Component
{
    public Site $site;

    /** @var array<int, array{name: string, value: string}> */
    public array $headers = [];

    public string $newName = '';

    public string $newValue = '';

    public bool $busy = false;

    public bool $error = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->headers = HttpHeadersService::rules($this->site);
    }

    public function addHeader(): void
    {
        if ($this->busy) {
            return;
        }

        $this->message = null;
        $this->error = false;

        try {
            $rule = HttpHeadersService::normalize([[
                'name' => trim($this->newName),
                'value' => trim($this->newValue),
            ]])[0];
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();

            return;
        }

        foreach ($this->headers as $existing) {
            if (strtolower($existing['name']) === strtolower($rule['name'])) {
                $this->error = true;
                $this->message = 'A header with this name already exists.';

                return;
            }
        }

        if (count($this->headers) >= HttpHeadersService::MAX_HEADERS) {
            $this->error = true;
            $this->message = 'Too many headers. Maximum is '.HttpHeadersService::MAX_HEADERS.'.';

            return;
        }

        $this->headers[] = $rule;
        $this->newName = '';
        $this->newValue = '';
        $this->message = 'Header added. Click Save headers to apply it.';
    }

    public function removeHeader(int $index): void
    {
        if ($this->busy || ! isset($this->headers[$index])) {
            return;
        }

        unset($this->headers[$index]);
        $this->headers = array_values($this->headers);
        $this->message = 'Header removed. Click Save headers to apply it.';
        $this->error = false;
    }

    public function save(HttpHeadersService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if (! $service->save($this->site, $this->headers)) {
                $this->error = true;
                $this->message = 'Could not save headers. Check the daemon and nginx config.';

                return;
            }

            $this->site->refresh();
            $this->headers = HttpHeadersService::rules($this->site);
            $this->message = 'Headers saved.';
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->error = true;
            $this->message = 'Could not save headers. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.http-headers');
    }
}
