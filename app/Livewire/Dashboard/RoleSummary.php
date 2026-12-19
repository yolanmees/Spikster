<?php

namespace App\Livewire\Dashboard;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class RoleSummary extends Component
{
    /** @return array{label: string, sites: int, servers: int, clients: int, links: list<array{label: string, url: string}>} */
    public function summary(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return ['label' => 'Guest', 'sites' => 0, 'servers' => 0, 'clients' => 0, 'links' => []];
        }

        $role = $user->getRoleNames()->first() ?: 'Customer';
        $label = match ($role) {
            'Super Admin' => 'Super admin',
            'Admin' => 'Admin',
            'Reseller' => 'Reseller',
            'Customer' => 'Customer',
            default => ucfirst(str_replace('-', ' ', $role)),
        };

        $siteQuery = Site::query();
        $serverQuery = Server::query();

        if (! $user->hasRole(['Super Admin', 'Admin'])) {
            $siteIds = $user->accessibleSites()->pluck('sites.id');
            $siteQuery->whereIn('id', $siteIds);
            $serverQuery->where('user_id', $user->id);
        }

        $links = [];

        if (Gate::forUser($user)->allows('server.view')) {
            $links[] = ['label' => 'Servers', 'url' => route('server.list')];
        }
        if (Gate::forUser($user)->allows('site.view')) {
            $links[] = ['label' => 'Sites', 'url' => route('site.list')];
        }
        if (Gate::forUser($user)->allows('dns.view')) {
            $links[] = ['label' => 'Domains', 'url' => route('domain.list')];
        }
        if ($user->hasRole(['Super Admin', 'Admin', 'Reseller'])) {
            $links[] = ['label' => 'Customers', 'url' => route('settings.general')];
        }

        return [
            'label' => $label,
            'sites' => $siteQuery->count(),
            'servers' => $serverQuery->count(),
            'clients' => $user->hasRole(['Super Admin', 'Admin', 'Reseller'])
                ? User::role('Customer')->count()
                : 0,
            'links' => $links,
        ];
    }

    public function render(): View
    {
        return view('livewire.dashboard.role-summary', [
            'summary' => $this->summary(),
        ]);
    }
}
