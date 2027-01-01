<?php

namespace App\Services;

use App\Models\PanelSetting;

class EmergencyBlockService
{
    public const KEY = 'emergency_block';

    public function isActive(): bool
    {
        return PanelSetting::get(self::KEY) === '1';
    }

    public function enable(): void
    {
        PanelSetting::set(self::KEY, '1');
    }

    public function disable(): void
    {
        PanelSetting::set(self::KEY, '0');
    }
}
