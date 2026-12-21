<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Models\User;
use App\Services\SiteTransferService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SiteTransfer extends Component
{
    public Site $site;

    public ?int $userId = null;

    public ?string $message = null;

    public bool $error = false;

    public function mount(SiteTransferService $service): void
    {
        $this->userId = $service->ownerOf($this->site)?->id;
    }

    public function transfer(SiteTransferService $service): void
    {
        $newOwner = User::find($this->userId);

        if (! $newOwner) {
            $this->error = true;
            $this->message = 'Pick a customer first.';

            return;
        }

        $actor = auth()->user();

        try {
            $service->transfer($this->site, $newOwner, $actor instanceof User ? $actor : null);
            $this->error = false;
            $this->message = 'Site moved to '.$newOwner->name.'.';
        } catch (\InvalidArgumentException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        } catch (\Throwable) {
            $this->error = true;
            $this->message = 'Could not move the site.';
        }
    }

    public function render(): View
    {
        return view('livewire.site.site-transfer', [
            'customers' => User::role('Customer', 'web')->orderBy('name')->get(),
        ]);
    }
}
