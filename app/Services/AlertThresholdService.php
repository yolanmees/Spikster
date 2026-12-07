<?php

namespace App\Services;

use App\Models\MonitoringAlertThreshold;

class AlertThresholdService
{
    /**
     * @return array<string, int>
     */
    public function values(): array
    {
        $threshold = MonitoringAlertThreshold::current();

        return [
            'cpu_warning' => (int) $threshold->cpu_warning,
            'cpu_critical' => (int) $threshold->cpu_critical,
            'memory_warning' => (int) $threshold->memory_warning,
            'memory_critical' => (int) $threshold->memory_critical,
            'disk_warning' => (int) $threshold->disk_warning,
            'disk_critical' => (int) $threshold->disk_critical,
        ];
    }

    /**
     * @return array<string, array{warning: int, critical: int}>
     */
    public function thresholds(): array
    {
        $values = $this->values();

        return [
            'cpu' => ['warning' => $values['cpu_warning'], 'critical' => $values['cpu_critical']],
            'memory' => ['warning' => $values['memory_warning'], 'critical' => $values['memory_critical']],
            'disk' => ['warning' => $values['disk_warning'], 'critical' => $values['disk_critical']],
        ];
    }

    /**
     * @param  array<string, int>  $values
     */
    public function save(array $values): void
    {
        MonitoringAlertThreshold::updateOrCreate(['id' => 1], $values);
    }
}
