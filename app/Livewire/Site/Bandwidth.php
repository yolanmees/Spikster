<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Bandwidth extends Component
{
    public Site $site;

    public int $days = 30;

    /** @var array<string, mixed> */
    public array $stats = [
        'bytes_sent' => 0,
        'requests' => 0,
        'days' => 30,
        'available' => false,
    ];

    public string $total = '0 B';

    public ?string $error = null;

    public bool $busy = false;

    public function mount(DaemonService $daemon): void
    {
        $this->load($daemon);
    }

    public function updatedDays(): void
    {
        $this->load(app(DaemonService::class));
    }

    public function reload(): void
    {
        $this->load(app(DaemonService::class));
    }

    protected function load(DaemonService $daemon): void
    {
        $this->busy = true;
        $this->error = null;

        try {
            $this->stats = $daemon->siteBandwidth($this->site->username, $this->days);
            $this->total = $this->formatBytes($this->stats['bytes_sent']);
        } catch (\Throwable) {
            $this->stats = [
                'bytes_sent' => 0,
                'requests' => 0,
                'days' => $this->days,
                'available' => false,
            ];
            $this->total = '0 B';
            $this->error = 'Could not read the site access log. Check the daemon and try again.';
        } finally {
            $this->busy = false;
        }
    }

    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return $unit === 0
            ? $bytes.' B'
            : number_format($value, 1).' '.$units[$unit];
    }

    public function render(): View
    {
        return view('livewire.site.bandwidth');
    }
}
