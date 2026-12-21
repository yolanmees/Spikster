<?php

namespace App\Livewire\Settings;

use App\Services\AlertThresholdService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AlertThresholds extends Component
{
    public int $cpuWarning = 70;

    public int $cpuCritical = 90;

    public int $memoryWarning = 80;

    public int $memoryCritical = 95;

    public int $diskWarning = 80;

    public int $diskCritical = 90;

    public function mount(AlertThresholdService $service): void
    {
        $values = $service->values();

        $this->cpuWarning = $values['cpu_warning'];
        $this->cpuCritical = $values['cpu_critical'];
        $this->memoryWarning = $values['memory_warning'];
        $this->memoryCritical = $values['memory_critical'];
        $this->diskWarning = $values['disk_warning'];
        $this->diskCritical = $values['disk_critical'];
    }

    public function save(AlertThresholdService $service): void
    {
        $this->authorize('settings.edit');

        $this->validate([
            'cpuWarning' => 'required|integer|min:1|max:99',
            'cpuCritical' => 'required|integer|min:2|max:100',
            'memoryWarning' => 'required|integer|min:1|max:99',
            'memoryCritical' => 'required|integer|min:2|max:100',
            'diskWarning' => 'required|integer|min:1|max:99',
            'diskCritical' => 'required|integer|min:2|max:100',
        ]);

        if ($this->cpuWarning >= $this->cpuCritical) {
            $this->addError('cpuWarning', 'CPU warning must be below critical.');
        }

        if ($this->memoryWarning >= $this->memoryCritical) {
            $this->addError('memoryWarning', 'Memory warning must be below critical.');
        }

        if ($this->diskWarning >= $this->diskCritical) {
            $this->addError('diskWarning', 'Disk warning must be below critical.');
        }

        if ($this->getErrorBag()->any()) {
            return;
        }

        $service->save([
            'cpu_warning' => $this->cpuWarning,
            'cpu_critical' => $this->cpuCritical,
            'memory_warning' => $this->memoryWarning,
            'memory_critical' => $this->memoryCritical,
            'disk_warning' => $this->diskWarning,
            'disk_critical' => $this->diskCritical,
        ]);

        session()->flash('message', 'Alert thresholds saved.');
    }

    public function render(): View
    {
        return view('livewire.settings.alert-thresholds');
    }
}
