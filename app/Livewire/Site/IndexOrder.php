<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\IndexOrderService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class IndexOrder extends Component
{
    public Site $site;

    public string $order = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->order = $this->site->index_order ?? '';
    }

    public function usePreset(string $preset): void
    {
        if (! array_key_exists($preset, IndexOrderService::PRESETS)) {
            return;
        }

        $this->order = IndexOrderService::PRESETS[$preset];
        $this->message = null;
    }

    public function save(IndexOrderService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            $normalized = IndexOrderService::normalize($this->order);

            if ($service->set($this->site, $this->order)) {
                $this->message = $normalized === null
                    ? 'Index order reset to the nginx default.'
                    : 'Index order saved.';
            } else {
                $this->message = 'Could not update index order. Check the daemon and nginx config.';
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not update index order. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->order = $this->site->index_order ?? '';
        }
    }

    public function render(): View
    {
        return view('livewire.site.index-order');
    }
}
