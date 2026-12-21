<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\MimeTypesService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MimeTypes extends Component
{
    public Site $site;

    /** @var array<int, array{extension: string, type: string}> */
    public array $types = [];

    public string $newExtension = '';

    public string $newType = '';

    public bool $busy = false;

    public bool $error = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->types = MimeTypesService::rules($this->site);
    }

    public function addType(): void
    {
        if ($this->busy) {
            return;
        }

        $this->message = null;
        $this->error = false;

        try {
            $rule = MimeTypesService::normalize([[
                'extension' => trim($this->newExtension),
                'type' => trim($this->newType),
            ]])[0];
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();

            return;
        }

        foreach ($this->types as $existing) {
            if (strtolower($existing['extension']) === strtolower($rule['extension'])) {
                $this->error = true;
                $this->message = 'A MIME type for this extension already exists.';

                return;
            }
        }

        if (count($this->types) >= MimeTypesService::MAX_TYPES) {
            $this->error = true;
            $this->message = 'Too many MIME types. Maximum is '.MimeTypesService::MAX_TYPES.'.';

            return;
        }

        $this->types[] = $rule;
        $this->newExtension = '';
        $this->newType = '';
        $this->message = 'MIME type added. Click Save MIME types to apply it.';
    }

    public function removeType(int $index): void
    {
        if ($this->busy || ! isset($this->types[$index])) {
            return;
        }

        unset($this->types[$index]);
        $this->types = array_values($this->types);
        $this->message = 'MIME type removed. Click Save MIME types to apply it.';
        $this->error = false;
    }

    public function save(MimeTypesService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if (! $service->save($this->site, $this->types)) {
                $this->error = true;
                $this->message = 'Could not save MIME types. Check the daemon and nginx config.';

                return;
            }

            $this->site->refresh();
            $this->types = MimeTypesService::rules($this->site);
            $this->message = 'MIME types saved.';
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->error = true;
            $this->message = 'Could not save MIME types. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
        }
    }

    public function render(): View
    {
        return view('livewire.site.mime-types');
    }
}
