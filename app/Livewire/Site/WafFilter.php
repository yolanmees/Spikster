<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\SiteWafService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Component;
use Throwable;

class WafFilter extends Component
{
    public Site $site;

    public string $entries = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->entries = implode("\n", $this->site->waf_blocked_ips ?? []);
    }

    public function save(SiteWafService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;
        $lines = preg_split('/\R/u', $this->entries) ?: [];

        try {
            if ($service->set($this->site, $lines)) {
                $this->message = $lines === [] || trim($this->entries) === ''
                    ? 'Request filter cleared.'
                    : 'Request filter saved. Listed addresses are denied by nginx.';
            } else {
                $this->message = 'Could not update the request filter. Check the daemon and nginx config.';
            }
        } catch (InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (Throwable $e) {
            $this->message = 'Could not update the request filter. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->entries = implode("\n", $this->site->waf_blocked_ips ?? []);
        }
    }

    public function render(): View
    {
        return view('livewire.site.waf-filter');
    }
}
