<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\BulkBackupService;
use App\Services\BulkCertificateRenewalService;
use App\Services\DaemonService;
use App\Services\HttpsRedirectService;
use App\Services\MaintenanceModeService;
use App\Services\OpcacheService;
use App\Services\PageCacheService;
use App\Services\PhpFpmReloadService;
use App\Services\PhpSettingsService;
use App\Services\QueueWorkerService;
use App\Services\SiteCloneService;
use App\Services\SiteService;
use App\Services\SiteWafService;
use App\Services\SuspensionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class SiteTable extends Component
{
    use WithPagination;

    public string $search = '';

    public string $sortField = 'created_at';

    public string $sortDirection = 'desc';

    public string $filterPhp = '';

    public string $filterServer = '';

    public bool $confirmingDeletion = false;

    public ?string $siteToDelete = null;

    public bool $showCloneModal = false;

    public ?string $cloneSiteId = null;

    public string $cloneDomain = '';

    public string $clonePhp = '';

    /** @var array<int, string> */
    public array $selectedSites = [];

    public string $bulkMemoryLimit = '';

    public string $bulkExecutionTime = '';

    public string $bulkUploadMaxFileSize = '';

    public string $bulkPostMaxSize = '';

    public string $bulkMaxInputVars = '';

    public string $bulkPhpVersion = '';

    public string $bulkOpcache = '';

    public string $bulkPageCacheTtl = '';

    public string $bulkQueueWorker = '';

    public string $bulkMaintenance = '';

    public string $bulkHttpsRedirect = '';

    public string $bulkWafIps = '';

    public bool $polling = false;

    /**
     * Render the component.
     */
    public function render(SiteService $siteService): View
    {
        $sites = $this->sitesQuery($siteService)
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(10);

        return view('livewire.site.site-table', [
            'sites' => $sites,
        ]);
    }

    /**
     * Shared query for the table and the page wide selection toggle.
     */
    /** @return Builder<Site> */
    private function sitesQuery(SiteService $siteService): Builder
    {
        return $siteService->getAllSitesQuery()
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('domain', 'like', '%'.$this->search.'%')
                        ->orWhere('username', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->filterPhp, function ($query) {
                $query->where('php', $this->filterPhp);
            })
            ->when($this->filterServer, function ($query) {
                $query->where('server_id', $this->filterServer);
            });
    }

    /**
     * Select or clear every site on the current page.
     */
    public function toggleSelectAll(SiteService $siteService): void
    {
        $ids = $this->sitesQuery($siteService)
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(10)
            ->getCollection()
            ->filter(fn (Site $site): bool => ! $site->isPanel())
            ->pluck('site_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $selected = array_map('strval', $this->selectedSites);
        $allSelected = $ids !== [] && count(array_intersect($ids, $selected)) === count($ids);

        $this->selectedSites = $allSelected ? [] : $ids;
    }

    public function clearSelection(): void
    {
        $this->selectedSites = [];
    }

    /**
     * Suspend all selected sites in one action.
     */
    public function bulkSuspend(SuspensionService $service): void
    {
        $this->bulkSetSuspended(true, $service);
    }

    /**
     * Reactivate all selected sites in one action.
     */
    public function bulkReactivate(SuspensionService $service): void
    {
        $this->bulkSetSuspended(false, $service);
    }

    /**
     * Queue a full backup for every selected site the user may manage.
     */
    public function bulkBackup(BulkBackupService $service): void
    {
        $outcome = $service->backup($this->selectedSites, auth()->user());

        $this->selectedSites = [];

        $message = "Queued backups for {$outcome['queued']} sites.";

        if ($outcome['skipped'] > 0) {
            $message .= " Skipped {$outcome['skipped']}.";
        }

        if ($outcome['failed'] > 0) {
            $message .= " Failed {$outcome['failed']}.";
        }

        $cancelled = (int) $outcome['cancelled'];

        if ($cancelled > 0) {
            $message .= " Cancelled {$cancelled}.";
        }

        session()->flash($outcome['failed'] > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-backups');
    }

    /**
     * Renew the certificate for every selected site the user may manage.
     */
    public function bulkRenewSsl(BulkCertificateRenewalService $service): void
    {
        $outcome = $service->renew($this->selectedSites, auth()->user());

        $this->selectedSites = [];

        $message = "Renewed certificates for {$outcome['renewed']} sites.";

        if ($outcome['skipped'] > 0) {
            $message .= " Skipped {$outcome['skipped']}.";
        }

        if ($outcome['failed'] > 0) {
            $message .= " Failed {$outcome['failed']}.";
        }

        $cancelled = (int) $outcome['cancelled'];

        if ($cancelled > 0) {
            $message .= " Cancelled {$cancelled}.";
        }

        session()->flash($outcome['failed'] > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-ssl-renewed');
    }

    /**
     * Apply one PHP memory limit to the selected sites. The same validation and
     * daemon write as the single site form are used. Panel sites, sites already
     * at the value and sites without update rights are skipped.
     */
    public function bulkApplyPhpSettings(PhpSettingsService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        try {
            $value = PhpSettingsService::normalize('php_memory_limit', $this->bulkMemoryLimit);
        } catch (\InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('sites-bulk-php-settings');

            return;
        }

        if ($value === '') {
            session()->flash('error', 'Enter a memory limit first.');
            $this->dispatch('sites-bulk-php-settings');

            return;
        }

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || $site->php_memory_limit === $value) {
                $skipped++;

                continue;
            }

            if (! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->save($site, ['php_memory_limit' => $value])) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $message = "Updated PHP memory limit for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Apply one PHP execution time to the selected sites. The same validation
     * and daemon write as the single site form are used. Panel sites, sites
     * already at the value and sites without update rights are skipped.
     */
    public function bulkApplyExecutionTime(PhpSettingsService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        try {
            $value = PhpSettingsService::normalize('php_max_execution_time', $this->bulkExecutionTime);
        } catch (\InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('sites-bulk-php-settings');

            return;
        }

        if ($value === '') {
            session()->flash('error', 'Enter an execution time first.');
            $this->dispatch('sites-bulk-php-settings');

            return;
        }

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || $site->php_max_execution_time === $value) {
                $skipped++;

                continue;
            }

            if (! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->save($site, ['php_max_execution_time' => $value])) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $message = "Updated PHP execution time for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Apply one PHP upload size to the selected sites. The same validation and
     * daemon write as the single site form are used.
     */
    public function bulkApplyUploadMaxFileSize(PhpSettingsService $service): void
    {
        $this->bulkApplySizedPhpSetting(
            $service,
            'php_upload_max_filesize',
            $this->bulkUploadMaxFileSize,
            'upload size',
            'PHP upload size'
        );
    }

    /**
     * Apply one PHP post size to the selected sites. The same validation and
     * daemon write as the single site form are used.
     */
    public function bulkApplyPostMaxSize(PhpSettingsService $service): void
    {
        $this->bulkApplySizedPhpSetting(
            $service,
            'php_post_max_size',
            $this->bulkPostMaxSize,
            'post size',
            'PHP post size'
        );
    }

    /**
     * Apply one PHP input var limit to the selected sites. The same validation
     * and daemon write as the single site form are used.
     */
    public function bulkApplyMaxInputVars(PhpSettingsService $service): void
    {
        $this->bulkApplySizedPhpSetting(
            $service,
            'php_max_input_vars',
            $this->bulkMaxInputVars,
            'input var limit',
            'PHP input var limit'
        );
    }

    /**
     * Apply one PHP version to the selected sites. The daemon rewrites the site
     * vhost first, so the database keeps the old version when that write fails.
     * Panel sites, sites already on the version and sites without update rights
     * are skipped.
     */
    public function bulkApplyPhpVersion(DaemonService $daemon): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        $version = $this->bulkPhpVersion;
        $allowed = config('spikster.phpvers', ['8.4', '8.3', '8.2', '8.1', '8.0', '7.4']);

        if ($version === '') {
            session()->flash('error', 'Choose a PHP version first.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        if (! in_array($version, $allowed, true)) {
            session()->flash('error', 'PHP version is not allowed.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || $site->php === $version) {
                $skipped++;

                continue;
            }

            if (! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            $oldVersion = $site->php;

            try {
                if (! $daemon->updateSitePHP($site->username, $oldVersion, $version)) {
                    $failed++;

                    continue;
                }
            } catch (\Throwable $e) {
                $failed++;

                continue;
            }

            $site->update(['php' => $version]);
            $changed++;
        }

        $message = "Updated PHP version for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Restart the PHP FPM pool for every selected site the user may update.
     * The daemon checks the pool file before it reloads. Panel sites and sites
     * without update rights are skipped. One failure does not stop the rest.
     */
    public function bulkRestartPhpFpm(PhpFpmReloadService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        $restarted = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->reload($site)) {
                    $restarted++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $message = "Restarted PHP FPM for {$restarted} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Turn OPcache on or off for the selected sites. The service writes the
     * daemon change first and the database only after the daemon accepted it.
     * Panel sites, sites already in the requested state and sites without
     * update rights are skipped. One failure does not stop the rest.
     */
    public function bulkApplyOpcache(OpcacheService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        if (! in_array($this->bulkOpcache, ['1', '0'], true)) {
            session()->flash('error', 'Choose an OPcache state first.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        $enabled = $this->bulkOpcache === '1';
        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || (bool) $site->opcache_enabled === $enabled || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->set($site, $enabled)) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $state = $enabled ? 'on' : 'off';
        $message = "Set OPcache {$state} for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Apply one page cache TTL to the selected sites. The service writes the
     * daemon change first and the database only after the daemon accepted it.
     * Panel sites, sites already at the chosen TTL and sites without update
     * rights are skipped. One failure does not stop the rest.
     */
    public function bulkApplyPageCache(PageCacheService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        $options = array_map('strval', PageCacheService::TTL_OPTIONS);

        if (! in_array($this->bulkPageCacheTtl, $options, true)) {
            session()->flash('error', 'Choose a page cache TTL first.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        $ttl = (int) $this->bulkPageCacheTtl;
        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || (int) $site->page_cache_ttl === $ttl || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->set($site, $ttl)) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $message = $ttl === 0
            ? "Turned page cache off for {$changed} sites."
            : "Set page cache to {$ttl} seconds for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Turn the maintenance page on or off for the selected sites. The service
     * writes the daemon change first and the database only after the daemon
     * accepted it. Panel sites, sites already in the requested state and sites
     * without update rights are skipped. One failure does not stop the rest.
     */
    public function bulkApplyMaintenance(MaintenanceModeService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        if (! in_array($this->bulkMaintenance, ['on', 'off'], true)) {
            session()->flash('error', 'Choose a maintenance state first.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        $enabled = $this->bulkMaintenance === 'on';
        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || (bool) $site->maintenance_mode === $enabled || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->set($site, $enabled)) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $action = $enabled ? 'Enabled' : 'Disabled';
        $message = "{$action} maintenance for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Turn the HTTP to HTTPS redirect on or off for the selected sites.
     * Panel sites, sites already in the requested state and sites without
     * update rights are skipped. One failure does not stop the rest.
     */
    public function bulkApplyHttpsRedirect(HttpsRedirectService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        if (! in_array($this->bulkHttpsRedirect, ['on', 'off'], true)) {
            session()->flash('error', 'Choose an HTTPS redirect state first.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        $enabled = $this->bulkHttpsRedirect === 'on';
        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || (bool) $site->https_redirect === $enabled || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->set($site, $enabled)) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $action = $enabled ? 'Enabled' : 'Disabled';
        $message = "{$action} HTTPS redirect for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Apply one request filter to the selected sites. The same validation as
     * the single site form runs before any daemon call. Panel sites and sites
     * without update rights are skipped. One failure does not stop the rest.
     */
    public function bulkApplyWafFilter(SiteWafService $service): void
    {
        try {
            $ips = SiteWafService::normalize(preg_split('/\R+/', $this->bulkWafIps) ?: []);
        } catch (\InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        $this->bulkRunWafFilter($service, $ips, 'Updated');
    }

    /**
     * Clear the request filter for the selected sites.
     */
    public function bulkClearWafFilter(SiteWafService $service): void
    {
        $this->bulkRunWafFilter($service, [], 'Cleared');
    }

    /**
     * Shared request filter action for the selected sites. The service writes
     * the daemon change first and the database only after the daemon accepts
     * it, so a failed nginx test never leaves the panel out of step.
     *
     * @param  array<int, string>  $ips
     */
    private function bulkRunWafFilter(SiteWafService $service, array $ips, string $action): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];
        $this->bulkWafIps = '';

        if ($ids === []) {
            return;
        }

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            if (($site->waf_blocked_ips ?? []) === $ips) {
                $skipped++;

                continue;
            }

            try {
                if ($service->set($site, $ips)) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $message = "{$action} the request filter for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Start or stop one queue worker per selected site with the site's own
     * queue name and process count. Panel sites, sites already in the chosen
     * state and sites without update rights are skipped. One failure does not
     * stop the rest.
     */
    public function bulkApplyQueueWorkers(QueueWorkerService $service): void
    {
        if (! in_array($this->bulkQueueWorker, ['start', 'stop'], true)) {
            session()->flash('error', 'Choose a queue worker state first.');
            $this->dispatch('sites-bulk-updated');

            return;
        }

        $this->bulkRunQueueWorkers($service, $this->bulkQueueWorker);
    }

    /**
     * Shared queue worker action for the selected sites. The service checks
     * the queue name and process count again before it calls the daemon and
     * only saves the site after the daemon accepted the change.
     */
    private function bulkRunQueueWorkers(QueueWorkerService $service, string $action): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        $running = $action === 'start';

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || (bool) $site->queue_status === $running || ! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                $result = $service->run(
                    $site,
                    $action,
                    $site->queue_name ?: 'default',
                    $site->queue_processes ?: 1
                );

                if ($result['success']) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $state = $running ? 'Started' : 'Stopped';
        $message = "{$state} queue workers for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Apply one size or count PHP setting to the selected sites. Panel sites,
     * sites already at the value and sites without update rights are skipped.
     */
    private function bulkApplySizedPhpSetting(
        PhpSettingsService $service,
        string $field,
        string $input,
        string $label,
        string $messageLabel
    ): void {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        try {
            $value = PhpSettingsService::normalize($field, $input);
        } catch (\InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
            $this->dispatch('sites-bulk-php-settings');

            return;
        }

        if ($value === '') {
            session()->flash('error', "Enter a {$label} first.");
            $this->dispatch('sites-bulk-php-settings');

            return;
        }

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || $site->{$field} === $value) {
                $skipped++;

                continue;
            }

            if (! Gate::allows('update', $site)) {
                $skipped++;

                continue;
            }

            try {
                if ($service->save($site, [$field => $value])) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $message = "Updated {$messageLabel} for {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Apply one suspension state to the selected sites. Panel sites and sites
     * already in the requested state are left alone. Failing sites do not stop
     * the other sites from being updated.
     */
    private function bulkSetSuspended(bool $suspended, SuspensionService $service): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedSites),
            static fn (string $id): bool => $id !== ''
        )));

        $this->selectedSites = [];

        if ($ids === []) {
            return;
        }

        $changed = 0;
        $failed = 0;
        $skipped = 0;

        foreach (Site::whereIn('site_id', $ids)->get() as $site) {
            if ($site->isPanel() || (bool) $site->suspended === $suspended) {
                $skipped++;

                continue;
            }

            try {
                Gate::authorize('update', $site);

                if ($service->set($site, $suspended)) {
                    $changed++;
                } else {
                    $failed++;
                }
            } catch (AuthorizationException $e) {
                $skipped++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $action = $suspended ? 'Suspended' : 'Reactivated';
        $message = "{$action} {$changed} sites.";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped}.";
        }

        if ($failed > 0) {
            $message .= " Failed {$failed}.";
        }

        session()->flash($failed > 0 ? 'error' : 'success', $message);
        $this->dispatch('sites-bulk-updated');
    }

    /**
     * Update search query.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Update PHP filter.
     */
    public function updatedFilterPhp(): void
    {
        $this->resetPage();
    }

    /**
     * Update server filter.
     */
    public function updatedFilterServer(): void
    {
        $this->resetPage();
    }

    /**
     * Sort by field.
     */
    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    /**
     * Confirm site deletion.
     */
    public function confirmDelete(string $siteId): void
    {
        $this->confirmingDeletion = true;
        $this->siteToDelete = $siteId;
    }

    /**
     * Cancel deletion.
     */
    public function cancelDelete(): void
    {
        $this->confirmingDeletion = false;
        $this->siteToDelete = null;
    }

    /**
     * Open the clone form for a site.
     */
    public function startClone(string $siteId, SiteService $siteService): void
    {
        $site = $siteService->getSiteById($siteId);

        if (! $site) {
            session()->flash('error', 'Site not found.');

            return;
        }

        Gate::authorize('view', $site);
        Gate::authorize('create', Site::class);

        $this->cloneSiteId = $siteId;
        $this->cloneDomain = '';
        $this->clonePhp = $site->php;
        $this->showCloneModal = true;
    }

    /**
     * Close the clone form.
     */
    public function cancelClone(): void
    {
        $this->showCloneModal = false;
        $this->cloneSiteId = null;
        $this->cloneDomain = '';
        $this->clonePhp = '';
    }

    /**
     * Clone the selected site with a new domain.
     */
    public function cloneSite(SiteService $siteService): void
    {
        if (! $this->cloneSiteId) {
            return;
        }

        $source = $siteService->getSiteById($this->cloneSiteId);

        if (! $source) {
            session()->flash('error', 'Site not found.');
            $this->cancelClone();

            return;
        }

        Gate::authorize('view', $source);
        Gate::authorize('create', Site::class);

        $this->validate([
            'cloneDomain' => 'required|string|max:255',
            'clonePhp' => 'required|string',
        ]);

        $domain = strtolower(trim($this->cloneDomain));
        if (filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            session()->flash('error', 'Please enter a valid domain.');

            return;
        }

        try {
            $site = app(SiteCloneService::class)->clone($source, [
                'domain' => $domain,
                'php' => $this->clonePhp,
            ]);

            session()->flash('success', "Site cloned to {$site->domain}.");
            $this->dispatch('site-cloned');
            $this->cancelClone();
            $this->resetPage();
        } catch (\Throwable $e) {
            session()->flash('error', 'Could not clone site: '.$e->getMessage());
        }
    }

    /**
     * Delete a site.
     */
    public function delete(SiteService $siteService): void
    {
        if (! $this->siteToDelete) {
            return;
        }

        try {
            $site = $siteService->getSiteById($this->siteToDelete);

            if (! $site) {
                session()->flash('error', 'Site not found.');
                $this->cancelDelete();

                return;
            }

            // Check if it's a panel site
            if ($site->isPanel()) {
                session()->flash('error', 'Panel sites cannot be deleted.');
                $this->cancelDelete();

                return;
            }

            $siteService->deleteSite($site);

            session()->flash('success', 'Site deleted successfully.');

            $this->dispatch('site-deleted');
        } catch (\Exception $e) {
            session()->flash('error', 'Error deleting site: '.$e->getMessage());
        } finally {
            $this->cancelDelete();
        }
    }

    /**
     * Triggered when the NewSite form is submitted (before the job finishes).
     * Resets pagination so the user ends up on page 1 while waiting.
     */
    #[On('site-created')]
    public function onSiteSubmitted(): void
    {
        $this->resetPage();
        $this->polling = false;
    }

    /**
     * Triggered when the NewSite form is submitted via queue job.
     * Enables polling until the site appears or the Echo event fires.
     */
    #[On('site-create-queued')]
    public function onSiteCreateQueued(): void
    {
        $this->polling = true;
        $this->resetPage();
    }

    /**
     * Triggered by Laravel Echo when the queue job has actually finished
     * creating the site. The event is broadcast on channel sites.{userId}.
     */
    #[On('echo:sites.{userId},site.created')]
    public function onSiteCreatedByJob(): void
    {
        $this->polling = false;
        $this->resetPage();
    }

    public function getUserIdProperty(): int
    {
        return (int) (auth()->id() ?? 0);
    }
}
