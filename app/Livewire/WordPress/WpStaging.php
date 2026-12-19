<?php

namespace App\Livewire\WordPress;

use App\Models\Site;
use App\Models\Wordpress;
use App\Services\WpStagingService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class WpStaging extends Component
{
    public Site $site;

    public Wordpress $wordpress;

    public string $stagingDomain = '';

    /** @var list<string> */
    public array $parts = [];

    public ?int $stagingId = null;

    public string $message = '';

    public string $output = '';

    public function mount(Site $site, Wordpress $wordpress): void
    {
        $this->site = $site;
        $this->wordpress = $wordpress;
        $this->stagingDomain = 'staging.'.$site->domain;
    }

    public function create(WpStagingService $service): void
    {
        $this->authorize('manageWordPress', $this->site);

        $result = $service->create($this->site, $this->wordpress, $this->stagingDomain);
        $this->message = (string) ($result['message'] ?? '');
        $this->output = '';
        $this->stagingId = $result['success'] && isset($result['wordpress'])
            ? $result['wordpress']->getKey()
            : null;
    }

    public function push(WpStagingService $service): void
    {
        $this->authorize('manageWordPress', $this->site);

        $staging = Wordpress::where('site_id', $this->site->site_id)
            ->where('staging_of', $this->wordpress->getKey())
            ->find($this->stagingId);

        if (! $staging instanceof Wordpress) {
            $this->message = 'Choose a staging copy first.';
            $this->output = '';

            return;
        }

        $result = $service->push($this->site, $staging, array_values($this->parts));
        $this->message = (string) ($result['message'] ?? '');
        $this->output = $result['success'] ? (string) ($result['output'] ?? '') : '';
    }

    public function render(): View
    {
        $stagingCopies = Wordpress::where('site_id', $this->site->site_id)
            ->where('staging_of', $this->wordpress->getKey())
            ->orderBy('id')
            ->get();

        return view('livewire.wordpress.wp-staging', compact('stagingCopies'));
    }

    public function delete(WpStagingService $service): void
    {
        $this->authorize('manageWordPress', $this->site);

        $staging = Wordpress::where('site_id', $this->site->site_id)
            ->where('staging_of', $this->wordpress->getKey())
            ->find($this->stagingId);

        if (! $staging instanceof Wordpress) {
            $this->message = 'Choose a staging copy first.';
            $this->output = '';

            return;
        }

        $result = $service->delete($this->site, $staging);
        $this->message = (string) ($result['message'] ?? '');
        $this->output = $result['success'] ? (string) ($result['output'] ?? '') : '';
        if ($result['success']) {
            $this->stagingId = null;
            $this->parts = [];
        }
    }
}
