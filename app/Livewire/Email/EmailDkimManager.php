<?php

namespace App\Livewire\Email;

use App\Models\EmailDkimKey;
use App\Models\Site;
use App\Services\EmailService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class EmailDkimManager extends Component
{
    public Site $site;

    public ?EmailDkimKey $dkimKey = null;

    public ?string $spfRecord = null;

    public ?string $dmarcRecord = null;

    public bool $showSetupModal = false;

    public bool $isSettingUpDkim = false;

    /**
     * Mount the component.
     */
    public function mount(Site $site, EmailService $emailService): void
    {
        $this->site = $site;
        $this->loadDnsRecords($emailService);
    }

    /**
     * Load DNS records.
     */
    public function loadDnsRecords(EmailService $emailService): void
    {
        // Get DKIM key if exists
        $key = $this->site->emailDkimKeys()->first();
        $this->dkimKey = $key instanceof EmailDkimKey ? $key : null;

        // Generate SPF record
        $this->spfRecord = $emailService->generateSPFRecord($this->site);

        // Generate DMARC record
        $this->dmarcRecord = $emailService->generateDMARCRecord($this->site);
    }

    /**
     * Render the component.
     */
    public function render(): View
    {
        return view('livewire.email.email-dkim-manager');
    }

    /**
     * Setup DKIM.
     */
    public function setupDkim(EmailService $emailService): void
    {
        $this->isSettingUpDkim = true;

        try {
            $emailService->setupDKIM($this->site);

            session()->flash('success', 'DKIM setup initiated. The DNS record will be available shortly.');

            $this->loadDnsRecords($emailService);
            $this->closeModals();

            $this->dispatch('dkim-setup');
        } catch (\Exception $e) {
            session()->flash('error', 'Error setting up DKIM: '.$e->getMessage());
        } finally {
            $this->isSettingUpDkim = false;
        }
    }

    /**
     * Show setup modal.
     */
    public function showSetup(): void
    {
        $this->showSetupModal = true;
    }

    /**
     * Close modals.
     */
    public function closeModals(): void
    {
        $this->showSetupModal = false;
    }

    /**
     * Refresh DNS records.
     */
    public function refresh(EmailService $emailService): void
    {
        $this->loadDnsRecords($emailService);
    }

    /**
     * Copy text to clipboard helper.
     */
    public function copyToClipboard(string $text): void
    {
        $this->dispatch('copy-to-clipboard', text: $text);
    }
}
