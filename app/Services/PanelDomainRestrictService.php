<?php

namespace App\Services;

use App\Models\PanelSetting;
use Illuminate\Support\Facades\Http;

class PanelDomainRestrictService
{
    public const KEY = 'allowed_panel_domain';

    public function current(): ?string
    {
        $v = PanelSetting::get(self::KEY);

        return $v === null || $v === '' ? null : $v;
    }

    public function isOpen(): bool
    {
        return $this->current() === null;
    }

    public function verifyDomain(string $domain): bool
    {
        try {
            $response = Http::timeout(5)->get('http://'.$domain.'/');

            return $response->successful() || $response->status() < 500;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function enable(string $domain): array
    {
        if (! $this->verifyDomain($domain)) {
            return ['ok' => false, 'error' => 'Domain does not resolve or return the panel.'];
        }
        PanelSetting::set(self::KEY, $domain);
        app(DaemonService::class)->applyPanelDomainRestrict($domain);

        return ['ok' => true];
    }

    public function disable(): void
    {
        PanelSetting::set(self::KEY, null);
        app(DaemonService::class)->applyPanelDomainRestrict(null);
    }
}
