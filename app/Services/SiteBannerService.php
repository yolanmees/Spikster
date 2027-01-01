<?php

namespace App\Services;

use App\Models\PanelSetting;

class SiteBannerService
{
    public const TEXT_KEY = 'site_banner_text';

    public const ACTIVE_KEY = 'site_banner_active';

    public function text(): ?string
    {
        $v = PanelSetting::get(self::TEXT_KEY);

        return $v === null || trim((string) $v) === '' ? null : (string) $v;
    }

    public function isActive(): bool
    {
        return PanelSetting::get(self::ACTIVE_KEY) === '1';
    }

    public function current(): ?string
    {
        if (! $this->isActive()) {
            return null;
        }

        return $this->text();
    }

    public function save(?string $text, bool $active): void
    {
        $text = $text === null ? '' : trim($text);

        PanelSetting::set(self::TEXT_KEY, $text);
        PanelSetting::set(self::ACTIVE_KEY, $active && $text !== '' ? '1' : '0');
    }
}
