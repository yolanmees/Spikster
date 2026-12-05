<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitoringAlertThreshold extends Model
{
    protected $fillable = [
        'cpu_warning',
        'cpu_critical',
        'memory_warning',
        'memory_critical',
        'disk_warning',
        'disk_critical',
    ];

    protected $casts = [
        'cpu_warning' => 'integer',
        'cpu_critical' => 'integer',
        'memory_warning' => 'integer',
        'memory_critical' => 'integer',
        'disk_warning' => 'integer',
        'disk_critical' => 'integer',
    ];

    /**
     * @return array<string, int>
     */
    public static function defaults(): array
    {
        return [
            'cpu_warning' => (int) config('monitoring.thresholds.cpu.warning', 70),
            'cpu_critical' => (int) config('monitoring.thresholds.cpu.critical', 90),
            'memory_warning' => (int) config('monitoring.thresholds.memory.warning', 80),
            'memory_critical' => (int) config('monitoring.thresholds.memory.critical', 95),
            'disk_warning' => (int) config('monitoring.thresholds.disk.warning', 80),
            'disk_critical' => (int) config('monitoring.thresholds.disk.critical', 90),
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate(['id' => 1], static::defaults());
    }
}
