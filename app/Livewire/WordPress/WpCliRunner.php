<?php

namespace App\Livewire\WordPress;

use App\Models\Site;
use App\Models\Wordpress;
use App\Services\WpCliService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class WpCliRunner extends Component
{
    public Site $site;

    public Wordpress $wordpress;

    public string $command = 'plugin list';

    public string $output = '';

    public string $message = '';

    public function mount(Site $site, Wordpress $wordpress): void
    {
        $this->site = $site;
        $this->wordpress = $wordpress;
    }

    public function run(WpCliService $cli): void
    {
        $this->authorize('manageWordPress', $this->site);

        $result = $cli->run($this->site, $this->wordpress, $this->command);
        $this->output = $result['success'] ? (string) ($result['output'] ?? '') : '';
        $this->message = $result['success'] ? '' : (string) ($result['message'] ?? '');
    }

    public function render(): View
    {
        return view('livewire.wordpress.wp-cli-runner');
    }
}
