<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\EmailRateLimitService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Component;

class RateLimitManager extends Component
{
    public Site $site;

    public string $scope = 'mailbox';

    public string $target = '';

    public ?int $hourlyLimit = 100;

    public ?int $dailyLimit = 1000;

    public int $warnPercent = 80;

    public bool $enabled = true;

    /** @var array<int, mixed> */
    public array $rules = [];

    public string $message = '';

    public string $error = '';

    public function mount(Site $site, EmailRateLimitService $limits): void
    {
        $this->site = $site;
        $this->rules = $limits->statusForSite($site);
    }

    public function save(EmailRateLimitService $limits): void
    {
        $this->authorize('manageEmail', $this->site);

        $this->reset('message', 'error');

        $data = $this->validate([
            'scope' => 'required|in:mailbox,domain',
            'target' => 'required|string|max:255',
            'hourlyLimit' => 'nullable|integer|min:1|max:1000000',
            'dailyLimit' => 'nullable|integer|min:1|max:1000000',
            'warnPercent' => 'required|integer|min:1|max:100',
            'enabled' => 'boolean',
        ]);

        try {
            $limits->save($this->site, [
                'scope' => $data['scope'],
                'target' => $data['target'],
                'hourly_limit' => $data['hourlyLimit'],
                'daily_limit' => $data['dailyLimit'],
                'warn_percent' => $data['warnPercent'],
                'enabled' => $data['enabled'],
            ]);
        } catch (InvalidArgumentException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        $this->rules = $limits->statusForSite($this->site);
        $this->message = 'Rate limit saved.';
        $this->reset('target');
    }

    public function remove(int $id, EmailRateLimitService $limits): void
    {
        $this->authorize('manageEmail', $this->site);

        $this->reset('message', 'error');
        $limits->remove($this->site, $id);
        $this->rules = $limits->statusForSite($this->site);
        $this->message = 'Rate limit deleted.';
    }

    public function render(): View
    {
        return view('livewire.email.rate-limit-manager');
    }
}
