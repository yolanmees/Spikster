<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Models\User;
use App\Services\SiteFileTransferService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class FileTransfer extends Component
{
    public Site $site;

    public string $targetSiteId = '';

    public string $sourcePath = '';

    public string $targetPath = '';

    public ?string $message = null;

    public bool $error = false;

    public function mount(): void
    {
        $this->authorize('manageFiles', $this->site);
    }

    public function transfer(string $action, SiteFileTransferService $transfer): void
    {
        $this->authorize('manageFiles', $this->site);

        if (! in_array($action, ['copy', 'move'], true)) {
            $this->fail('Pick copy or move.');

            return;
        }

        if ($this->targetSiteId === '' || $this->sourcePath === '' || $this->targetPath === '') {
            $this->fail('Pick a target site and fill in both file paths.');

            return;
        }

        $target = Site::where('site_id', $this->targetSiteId)->first();

        if (! $target || ! Gate::forUser(auth()->user())->allows('manageFiles', $target)) {
            $this->fail('Pick a target site you can manage.');

            return;
        }

        try {
            $path = $action === 'move'
                ? $transfer->move($this->site, $target, $this->sourcePath, $this->targetPath)
                : $transfer->copy($this->site, $target, $this->sourcePath, $this->targetPath);
        } catch (\Throwable $exception) {
            $this->fail($exception->getMessage() ?: 'Could not transfer the file.');

            return;
        }

        $this->error = false;
        $this->message = $action === 'move'
            ? 'File moved to '.$target->domain.': '.basename($path)
            : 'File copied to '.$target->domain.': '.basename($path);
    }

    public function render(): View
    {
        return view('livewire.site.file-transfer', [
            'targets' => $this->targets(),
        ]);
    }

    /** @return list<array<string, string>> */
    private function targets(): array
    {
        $user = auth()->user();
        $rows = [];

        foreach (Site::query()->orderBy('domain')->get() as $site) {
            if ($site->isPanel() || $site->getKey() === $this->site->getKey()) {
                continue;
            }

            if (! $user instanceof User || ! Gate::forUser($user)->allows('manageFiles', $site)) {
                continue;
            }

            $rows[] = [
                'site_id' => (string) $site->site_id,
                'label' => $site->domain.' ('.$site->username.')',
            ];
        }

        return $rows;
    }

    private function fail(string $message): void
    {
        $this->error = true;
        $this->message = $message;
    }
}
