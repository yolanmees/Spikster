<?php

namespace App\Livewire;

use App\Services\GlobalSearchService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class GlobalSearch extends Component
{
    public string $query = '';

    /** @var array{sites: list<array{label: string, detail: string, url: string}>, domains: list<array{label: string, detail: string, url: string}>, mailboxes: list<array{label: string, detail: string, url: string}>, servers: list<array{label: string, detail: string, url: string}>} */
    /** @var array<string, mixed> */
    public array $results = [
        'sites' => [],
        'domains' => [],
        'mailboxes' => [],
        'servers' => [],
    ];

    public bool $searched = false;

    public function updatedQuery(): void
    {
        if (mb_strlen(trim($this->query)) < GlobalSearchService::MIN_QUERY_LENGTH) {
            $this->clear();

            return;
        }

        $this->searched = true;
        $this->results = app(GlobalSearchService::class)->search($this->query);
    }

    public function clear(): void
    {
        $this->query = '';
        $this->results = [
            'sites' => [],
            'domains' => [],
            'mailboxes' => [],
            'servers' => [],
        ];
        $this->searched = false;
    }

    public function render(): View
    {
        return view('livewire.global-search');
    }
}
