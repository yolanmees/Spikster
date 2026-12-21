<?php

namespace App\Livewire\WordPress;

use App\Models\Site;
use App\Models\Wordpress;
use App\Services\WpDomainReplaceService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class WpDomainReplace extends Component
{
    public Site $site;

    public Wordpress $wordpress;

    public string $from = '';

    public string $to = '';

    public string $output = '';

    public string $backup = '';

    public string $message = '';

    public bool $applied = false;

    public function mount(Site $site, Wordpress $wordpress): void
    {
        $this->site = $site;
        $this->wordpress = $wordpress;
        $this->from = (string) $site->domain;
    }

    public function preview(WpDomainReplaceService $service): void
    {
        $this->authorize('manageWordPress', $this->site);

        $result = $service->run($this->site, $this->wordpress, $this->from, $this->to, false);
        $this->output = $result['success'] ? (string) ($result['output'] ?? '') : '';
        $this->backup = '';
        $this->message = $result['success'] ? '' : (string) ($result['message'] ?? '');
        $this->applied = false;
    }

    public function apply(WpDomainReplaceService $service): void
    {
        $this->authorize('manageWordPress', $this->site);

        $result = $service->run($this->site, $this->wordpress, $this->from, $this->to, true);
        $this->output = $result['success'] ? (string) ($result['output'] ?? '') : '';
        $this->backup = $result['success'] ? (string) ($result['backup'] ?? '') : '';
        $this->message = $result['success'] ? '' : (string) ($result['message'] ?? '');
        $this->applied = $result['success'];
    }

    public function render(): View
    {
        return view('livewire.wordpress.wp-domain-replace');
    }
}
