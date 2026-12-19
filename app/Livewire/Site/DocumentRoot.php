<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\DocumentRootService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DocumentRoot extends Component
{
    public Site $site;

    public string $root = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->root = $this->site->basepath ?? '';
    }

    public function usePreset(string $preset): void
    {
        $this->root = match ($preset) {
            'site' => '',
            'public' => '/public',
            'web' => '/web',
            default => $this->root,
        };
        $this->message = null;
    }

    public function save(DocumentRootService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $normalized = DocumentRootService::normalize($this->root);

            if ($service->set($this->site, $normalized)) {
                $this->message = $normalized === ''
                    ? 'Document root set to the site home.'
                    : 'Document root saved.';
            } else {
                $this->message = 'Could not update document root. Check the daemon and nginx config.';
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\RuntimeException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not update document root. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->root = $this->site->basepath ?? '';
        }
    }

    public function render(): View
    {
        return view('livewire.site.document-root');
    }
}
