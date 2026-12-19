<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\RewriteRulesService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class RewriteRules extends Component
{
    public Site $site;

    /** @var array<int, array{source: string, target: string}> */
    public array $rules = [];

    public string $source = '';

    public string $target = '';

    public bool $busy = false;

    public ?string $message = null;

    public function mount(): void
    {
        $this->rules = RewriteRulesService::rules($this->site);
    }

    public function addRule(): void
    {
        if (count($this->rules) >= RewriteRulesService::MAX_RULES) {
            $this->message = 'Too many rewrite rules. Maximum is '.RewriteRulesService::MAX_RULES.'.';

            return;
        }

        try {
            $rule = RewriteRulesService::normalize([[
                'source' => $this->source,
                'target' => $this->target,
            ]])[0];
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();

            return;
        }

        foreach ($this->rules as $existing) {
            if (strtolower($existing['source']) === strtolower($rule['source'])) {
                $this->message = 'A rewrite rule for this source already exists.';

                return;
            }
        }

        $this->rules[] = $rule;
        $this->source = '';
        $this->target = '';
        $this->message = 'Rule added. Click Save rewrite rules to apply it.';
    }

    public function removeRule(int $index): void
    {
        if (! isset($this->rules[$index])) {
            return;
        }

        unset($this->rules[$index]);
        $this->rules = array_values($this->rules);
        $this->message = 'Rule removed. Click Save rewrite rules to apply it.';
    }

    public function save(RewriteRulesService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $this->message = null;

        try {
            if ($service->save($this->site, $this->rules)) {
                $this->message = 'Rewrite rules saved.';
            } else {
                $this->message = 'Could not save rewrite rules. Check the daemon and nginx config.';
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not save rewrite rules. Check the daemon and nginx config.';
        } finally {
            $this->busy = false;
            $this->site->refresh();
            $this->rules = RewriteRulesService::rules($this->site);
        }
    }

    public function render(): View
    {
        return view('livewire.site.rewrite-rules');
    }
}
