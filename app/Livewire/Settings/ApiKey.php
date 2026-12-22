<?php

namespace App\Livewire\Settings;

use App\Models\Server;
use App\Models\Site;
use Auth;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ApiKey extends Component
{
    public string $api_endpoint = '';

    public string $api_key = '';

    public string $panel_domain = '';

    public bool $show_api_key = false;

    public function mount(): void
    {
        $server = Server::where('default', 1)->first();
        $site = $server ? Site::where('server_id', $server->id)->where('panel', 1)->first() : null;
        $domain = $site ? $site->domain : '';
        $this->panel_domain = $domain;
        $this->api_endpoint = $this->panel_domain.'api';
    }

    public function render(): View
    {
        return view('livewire.settings.api-key');
    }

    public function generateApiKey(): void
    {
        abort_unless(Auth::user()?->can('api.access') ?? false, 403);

        // Delete existing dashboard token before creating new one
        Auth::user()->tokens()->where('name', 'API Token')->delete();

        $this->api_key = Auth::user()->createToken('API Token')->plainTextToken;
        $this->show_api_key = true;
    }
}
