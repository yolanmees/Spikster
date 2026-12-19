<?php

namespace App\Livewire\Dashboard;

use App\Models\Site;
use App\Models\UserSiteAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

class TopSites extends Component
{
    /** @var Collection<int, Site> */
    public $sites;

    public function mount(): void
    {
        $this->sites = Site::query()->with('server')
            ->orderByDesc('created_at')
            ->take(5)
            ->get();
    }

    /**
     * Access levels the current user has for these sites.
     *
     * @return array<string, string>
     */
    public function accessLevels(): array
    {
        $user = auth()->user();

        if (! $user) {
            return [];
        }

        return UserSiteAccess::query()
            ->where('user_id', $user->id)
            ->whereIn('site_id', $this->sites->pluck('id'))
            ->active()
            ->pluck('access_level', 'site_id')
            ->all();
    }

    public function render(): View
    {
        return view('livewire.dashboard.top-sites', [
            'accessLevels' => $this->accessLevels(),
        ]);
    }
}
