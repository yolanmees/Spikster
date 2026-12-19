<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\EnvVariablesService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class EnvVariables extends Component
{
    public string $siteId;

    public string $variableKey = '';

    public string $variableValue = '';

    public bool $secret = true;

    public bool $busy = false;

    public ?string $message = null;

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function add(EnvVariablesService $service): void
    {
        $site = $this->site();
        $variables = $this->currentVariables($site);
        $variables[] = [
            'key' => $this->variableKey,
            'value' => $this->variableValue,
            'secret' => $this->secret,
        ];

        if ($this->saveVariables($service, $site, $variables)) {
            $this->variableKey = '';
            $this->variableValue = '';
            $this->secret = true;
        }
    }

    public function remove(string $variableKey, EnvVariablesService $service): void
    {
        $site = $this->site();
        $current = $this->currentVariables($site);
        $variables = array_values(array_filter(
            $current,
            static fn (array $variable): bool => $variable['key'] !== $variableKey
        ));

        if (count($variables) === count($current)) {
            $this->message = 'Variable not found.';

            return;
        }

        $this->saveVariables($service, $site, $variables);
    }

    public function render(): View
    {
        return view('livewire.site.env-variables', [
            'variables' => $this->site()->envVariables()->orderBy('key')->get(),
        ]);
    }

    /**
     * @return array<int, array{key: string, value: string, secret: bool}>
     */
    private function currentVariables(Site $site): array
    {
        return $site->envVariables()->orderBy('key')->get()->map(
            static fn ($variable): array => [
                'key' => $variable->key,
                'value' => $variable->value,
                'secret' => (bool) $variable->secret,
            ]
        )->all();
    }

    /**
     * @param  array<int, array{key: string, value: string, secret: bool}>  $variables
     */
    private function saveVariables(EnvVariablesService $service, Site $site, array $variables): bool
    {
        if ($this->busy) {
            return false;
        }

        $this->busy = true;
        $this->message = null;

        try {
            if ($service->sync($site, $variables)) {
                $this->message = 'Environment variables saved.';

                return true;
            }

            $this->message = 'Could not save. Check the daemon and the site folder.';
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
        } catch (\Throwable $e) {
            $this->message = 'Could not save. Check the daemon and the site folder.';
        } finally {
            $this->busy = false;
        }

        return false;
    }
}
