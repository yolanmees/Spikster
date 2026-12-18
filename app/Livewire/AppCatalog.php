<?php

namespace App\Livewire;

use App\Jobs\InstallCatalogAppJob;
use App\Services\AppCatalogService;
use App\Services\ServerService;
use App\Services\StoreCatalogService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AppCatalog extends Component
{
    /** @var list<array<string, string>> */
    public array $apps = [];

    /** @var array<string, string> */
    public array $selected = [];

    public string $appKey = '';

    public string $source = '';

    public string $serverId = '';

    public string $domain = '';

    public string $adminUser = '';

    public string $adminEmail = '';

    public string $adminPassword = '';

    public bool $isSubmitting = false;

    public function mount(ServerService $servers, AppCatalogService $catalog): void
    {
        $this->apps = $catalog->apps();
        $this->servers = $servers->getAllServers();

        $default = $servers->getDefaultServer();
        if ($default) {
            $this->serverId = (string) $default->id;
        }
    }

    /** @var mixed */
    public $servers = [];

    public function selectApp(string $key): void
    {
        foreach ($this->apps as $app) {
            if ($app['key'] === $key) {
                $this->appKey = $key;
                $this->selected = $app;
                $this->resetErrorBag();
                $this->resolveSource($key);

                return;
            }
        }

        $this->appKey = '';
        $this->selected = [];
        $this->resolveSource($key);
    }

    public function resolveSource(string $key, ?StoreCatalogService $catalog = null): string
    {
        $catalog = $catalog ?: app(StoreCatalogService::class);

        try {
            $result = $catalog->verifiedSnapshot();
            if (! ($result['offline'] ?? false)) {
                foreach ($result['packages'] as $package) {
                    if (($package['key'] ?? '') === $key) {
                        $this->source = 'store';

                        return 'store';
                    }
                }
            }
        } catch (\Throwable $e) {
            // fall through
        }

        foreach ($this->apps as $app) {
            if ($app['key'] === $key) {
                $this->source = 'bundled';

                return 'bundled';
            }
        }

        $this->source = 'unknown';

        return 'unknown';
    }

    public function installSource(string $key, ?StoreCatalogService $catalog = null): string
    {
        return $this->resolveSource($key, $catalog);
    }

    public function checkSource(string $key, ?StoreCatalogService $catalog = null): string
    {
        return $this->resolveSource($key, $catalog);
    }

    public function submit(): void
    {
        if ($this->isSubmitting) {
            return;
        }

        $rules = [
            'appKey' => ['required', 'string'],
            'serverId' => ['required', 'string'],
            'domain' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+([\-.][a-z0-9]+)*\.[a-z]{2,}$/',
                'unique:sites,domain',
            ],
        ];

        if (($this->selected['installer'] ?? '') === 'wordpress') {
            $rules['adminUser'] = ['required', 'string', 'alpha_dash', 'max:60'];
            $rules['adminPassword'] = ['required', 'string', 'min:8'];
            $rules['adminEmail'] = ['required', 'email', 'max:255'];
        }

        $data = $this->validate($rules);

        $this->isSubmitting = true;

        InstallCatalogAppJob::dispatch($data['appKey'], [
            'server_id' => $data['serverId'],
            'domain' => strtolower($data['domain']),
            'admin_user' => $this->adminUser,
            'admin_password' => $this->adminPassword,
            'admin_email' => $this->adminEmail,
        ], (int) auth()->id());

        session()->flash('success', 'Install has been queued.');
        $this->dispatch('app-install-queued');

        $this->isSubmitting = false;
    }

    public function render(): View
    {
        return view('livewire.app-catalog');
    }
}
