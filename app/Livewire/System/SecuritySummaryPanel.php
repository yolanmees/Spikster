<?php

namespace App\Livewire\System;

use App\Services\ModuleManifestValidator;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SecuritySummaryPanel extends Component
{
    public int $preflightMissing = 0;

    public int $manifestTotal = 0;

    public int $manifestInvalid = 0;

    public int $integrityModules = 0;

    public int $outdatedCount = 0;

    public int $verifyIssues = 0;

    public int $checksums = 0;

    public function mount(): void
    {
        $preflight = new ConfigPreflightPanel;
        $preflight->mount();
        $this->preflightMissing = $preflight->missing;

        $manifests = new ManifestValidationPanel;
        $manifests->mount(app(ModuleManifestValidator::class));
        $this->manifestTotal = $manifests->total;
        $this->manifestInvalid = $manifests->invalid;

        $integrity = new IntegrityHashesPanel;
        $integrity->mount();
        $this->integrityModules = count($integrity->modules);

        $outdated = new OutdatedModulesPanel;
        $outdated->mount();
        $this->outdatedCount = count(array_filter($outdated->modules, fn (array $m): bool => $m['status'] === 'outdated'));

        $verify = new ModuleVerifyPanel;
        $verify->mount();
        $this->verifyIssues = count(array_filter($verify->modules, fn (array $m): bool => $m['status'] !== 'valid'));

        $checksums = new ModuleChecksumPanel;
        $checksums->mount();
        $this->checksums = count($checksums->modules);
    }

    public function render(): View
    {
        return view('livewire.system.security-summary-panel');
    }
}
