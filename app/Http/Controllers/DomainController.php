<?php

namespace App\Http\Controllers;

use App\Models\DnsChange;
use App\Models\DnsRecord;
use App\Models\DnsZoneTemplate;
use App\Models\Domain;
use App\Models\Server;
use App\Models\Site;
use App\Services\AuditService;
use App\Services\CloudflareDetectionService;
use App\Services\CloudflareService;
use App\Services\DaemonService;
use App\Services\DnsChangeService;
use App\Services\DnsConflictService;
use App\Services\DnsSecondaryService;
use App\Services\DnsService;
use App\Services\DomainAvailabilityService;
use App\Services\DomainRegistrarService;
use App\Services\DomainService;
use App\Services\ZoneCloneService;
use App\Services\ZoneExportService;
use App\Services\ZoneImportService;
use App\Services\ZoneTemplateApplyService;
use App\Services\ZoneTemplateService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class DomainController extends Controller
{
    /**
     * A host may be the apex, a label, a wildcard, or a delegation below a label.
     */
    private const DNS_HOST_PATTERN = '/^(@|\*|(?:(?:[a-zA-Z0-9_](?:[a-zA-Z0-9_\-]{0,61}[a-zA-Z0-9_])?|\*)\.)*[a-zA-Z0-9_](?:[a-zA-Z0-9_\-]{0,61}[a-zA-Z0-9_])?\.?)$/';

    protected mixed $domainService;

    protected mixed $dnsService;

    protected mixed $daemonService;

    protected mixed $dnsConflictService;

    protected mixed $dnsChanges;

    protected mixed $zoneTemplates;

    protected mixed $zoneImports;

    protected mixed $templateApplies;

    protected mixed $zoneClones;

    protected mixed $availability;

    protected mixed $registrars;

    protected mixed $dnsSecondary;

    public function __construct(
        DomainService $domainService,
        DnsService $dnsService,
        DaemonService $daemonService,
        DnsConflictService $dnsConflictService,
        DnsChangeService $dnsChanges,
        ZoneTemplateService $zoneTemplates,
        ZoneImportService $zoneImports,
        ZoneTemplateApplyService $templateApplies,
        ZoneCloneService $zoneClones,
        DomainAvailabilityService $availability,
        DomainRegistrarService $registrars,
        DnsSecondaryService $dnsSecondary
    ) {
        $this->domainService = $domainService;
        $this->dnsService = $dnsService;
        $this->daemonService = $daemonService;
        $this->dnsConflictService = $dnsConflictService;
        $this->dnsChanges = $dnsChanges;
        $this->zoneTemplates = $zoneTemplates;
        $this->zoneImports = $zoneImports;
        $this->templateApplies = $templateApplies;
        $this->zoneClones = $zoneClones;
        $this->availability = $availability;
        $this->registrars = $registrars;
        $this->dnsSecondary = $dnsSecondary;
    }

    /**
     * Check whether a name is free before the user adds it to the panel.
     */
    public function checkAvailability(Request $request): mixed
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
        ]);

        try {
            $result = $this->availability->check($validated['domain']);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('domain.list')
                ->withInput()
                ->withErrors(['domain' => $e->getMessage()]);
        }

        return redirect()->route('domain.list')
            ->withInput(['domain' => $result['domain']])
            ->with('availability', $result);
    }

    /**
     * Place a register order from the domain page. A real order is only sent
     * after the confirm box is checked.
     */
    public function registerDomain(Request $request): mixed
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'provider' => ['nullable', 'string', 'max:50'],
            'nameservers' => ['nullable', 'string', 'max:500'],
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $result = $this->registrars->register(
                $validated['domain'],
                $validated['provider'] ?? null,
                $this->parseNameservers($validated['nameservers'] ?? ''),
                true
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('domain.list')
                ->withInput()
                ->withErrors(['registrar' => $e->getMessage()]);
        }

        return redirect()->route('domain.list')->with('registrar_result', $result);
    }

    /**
     * Start a transfer order from the domain page.
     */
    public function transferDomain(Request $request): mixed
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'auth_code' => ['required', 'string', 'max:255'],
            'provider' => ['nullable', 'string', 'max:50'],
            'nameservers' => ['nullable', 'string', 'max:500'],
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $result = $this->registrars->transfer(
                $validated['domain'],
                $validated['auth_code'],
                $validated['provider'] ?? null,
                $this->parseNameservers($validated['nameservers'] ?? ''),
                true
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('domain.list')
                ->withInput()
                ->withErrors(['registrar' => $e->getMessage()]);
        }

        return redirect()->route('domain.list')->with('registrar_result', $result);
    }

    /**
     * @return array<int, string>
     */
    private function parseNameservers(string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /**
     * Replace nameservers at the registrar from the domain page.
     */
    public function updateRegistrarNameservers(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'provider' => ['nullable', 'string', 'max:50'],
            'nameservers' => ['required', 'string', 'max:500'],
            'confirm' => ['required', 'accepted'],
        ]);

        try {
            $result = $this->registrars->setNameservers(
                $domain->domain,
                $validated['provider'] ?? null,
                $this->parseNameservers($validated['nameservers']),
                true
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->withInput()
                ->withErrors(['registrar' => $e->getMessage()]);
        }

        return redirect()->route('domain.show', $domain_id)->with('registrar_result', $result);
    }

    /**
     * Replace glue records at the registrar from the domain page. Each line is
     * one host and address, separated by a space or an equals sign.
     */
    public function updateRegistrarGlueRecords(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'provider' => ['nullable', 'string', 'max:50'],
            'records' => ['required', 'string', 'max:1000'],
            'confirm' => ['required', 'accepted'],
        ]);

        $records = [];
        foreach (preg_split('/\R/', $validated['records']) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s*=\s*|\s+/', $line, 2);
            if (! is_array($parts) || count($parts) !== 2) {
                return redirect()->route('domain.show', $domain_id)
                    ->withInput()
                    ->withErrors(['registrar' => 'Write one glue host and address per line.']);
            }

            $records[$parts[0]] = $parts[1];
        }

        if ($records === []) {
            return redirect()->route('domain.show', $domain_id)
                ->withInput()
                ->withErrors(['registrar' => 'Enter at least one glue record, or use the API to clear them.']);
        }

        try {
            $result = $this->registrars->setGlueRecords(
                $domain->domain,
                $validated['provider'] ?? null,
                $records,
                true
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->withInput()
                ->withErrors(['registrar' => $e->getMessage()]);
        }

        return redirect()->route('domain.show', $domain_id)->with('registrar_result', $result);
    }

    public function index(): mixed
    {
        $stats = [
            'total' => Domain::count(),
            'primary' => Domain::where('is_primary', true)->count(),
            'aliases' => Domain::where('is_primary', false)->count(),
            'total_dns_records' => DnsRecord::count(),
        ];

        return view('domain.list', [
            'stats' => $stats,
            'registrars' => $this->registrars->providers(),
        ]);
    }

    public function create(): mixed
    {
        $servers = Server::all();
        $sites = Site::all();

        return view('domain.create', compact('servers', 'sites'));
    }

    public function store(Request $request): mixed
    {
        $validated = $request->validate([
            'domain' => 'required|string|max:255',
            'server_id' => 'required|string|exists:servers,server_id',
            'site_id' => 'nullable|string|exists:sites,site_id',
            'is_primary' => 'nullable|boolean',
        ]);

        try {
            $data = [
                'domain' => $validated['domain'],
                'server_id' => $validated['server_id'],
                'site_id' => $validated['site_id'] ?? null,
                'is_primary' => $validated['is_primary'] ?? false,
            ];
            $domain = $this->domainService->createDomain($data);

            // Sync with daemon for alias domains (non-primary)
            if (! $domain->is_primary && $domain->site) {
                $this->daemonService->createAlias(
                    $domain->domain,
                    $domain->site->username,
                    $domain->site->php,
                    $domain->site->basepath ?? ''
                );
            }

            session()->flash('success', 'Domain successfully created.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to create domain: '.$e->getMessage());
        }

        return redirect()->route('domain.list');
    }

    public function show(mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $dnsRecords = $this->domainService->getDnsRecords($domain_id);
        $stats = $this->domainService->getDomainStats($domain);
        $dsRecords = $this->dnsService->getDsRecords($domain->domain);
        $cloudflareDetection = app(CloudflareDetectionService::class)->detect($domain->domain);
        $cloudflareConfigured = app(CloudflareService::class)->isConfigured();

        return view('domain.edit', [
            'domain' => $domain,
            'dnsRecords' => $dnsRecords,
            'stats' => $stats,
            'expiry' => $this->domainService->getExpiryStatus($domain),
            'soa' => $this->domainService->soaSettings($domain),
            'purposeOptions' => DomainService::purposeOptions(),
            'propagation' => session('propagation'),
            'dsRecords' => $dsRecords,
            'cloudflareDetection' => $cloudflareDetection,
            'cloudflareConfigured' => $cloudflareConfigured,
            'registrars' => $this->registrars->providers(),
            'secondaryDns' => $this->dnsSecondary->status($domain->domain),
            'recentDnsChanges' => $this->dnsChanges->recentChanges($domain),
            'templates' => DnsZoneTemplate::query()->orderBy('name')->get(),
            'cloneTargets' => Domain::query()
                ->where('domain_id', '!=', $domain->domain_id)
                ->orderBy('domain')
                ->get(['domain_id', 'domain']),
        ]);
    }

    /**
     * Copy the current zone records and default TTL to another domain.
     */
    public function cloneZone(Request $request, mixed $domain_id): mixed
    {
        $source = $this->domainService->getDomainById($domain_id);

        if (! $source) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'target_domain_id' => 'required|string|max:255|exists:domains,domain_id',
        ]);

        $target = $this->domainService->getDomainById($validated['target_domain_id']);

        if (! $target) {
            return redirect()->route('domain.show', $domain_id)
                ->withErrors(['target_domain_id' => 'Target domain not found.']);
        }

        try {
            $result = $this->zoneClones->clone($source, $target);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->withErrors(['target_domain_id' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->with('error', $e->getMessage());
        }

        session()->flash('success', "Cloned {$result['cloned']} DNS records to {$target->domain}.");

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Set what the domain is used for. Email and DNS only domains lose the
     * link to a website so they never serve one by accident.
     */
    public function updatePurpose(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'purpose' => 'required|string|in:'.implode(',', DomainService::PURPOSES),
        ]);

        $purpose = $validated['purpose'];
        $wasParked = $domain->purpose === DomainService::PURPOSE_PARKED;
        $willPark = $purpose === DomainService::PURPOSE_PARKED;

        try {
            if ($willPark && ! $wasParked) {
                if ($domain->is_primary
                    || str_starts_with(strtolower($domain->domain), '*.')
                    || Site::where('domain', $domain->domain)->exists()) {
                    throw new InvalidArgumentException('A site domain or wildcard cannot be parked.');
                }

                if (! $this->daemonService->parkDomain($domain->domain)) {
                    throw new RuntimeException('Could not create the parking page.');
                }
            } elseif ($wasParked && ! $willPark) {
                if (! $this->daemonService->unparkDomain($domain->domain)) {
                    throw new RuntimeException('Could not remove the parking page.');
                }
            }

            $this->domainService->setPurpose($domain, $purpose);
            session()->flash('success', 'Domain purpose updated.');
        } catch (InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Issue a certificate for an alias domain that serves a website.
     */
    public function secureAlias(mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        if ($domain->is_primary || ! $domain->site || $domain->purpose !== DomainService::PURPOSE_WEB) {
            session()->flash('error', 'Only a web alias can be secured.');

            return redirect()->route('domain.show', $domain_id);
        }

        if (str_starts_with(strtolower($domain->domain), '*.')) {
            session()->flash('error', 'A wildcard alias needs DNS validation and cannot be secured here.');

            return redirect()->route('domain.show', $domain_id);
        }

        $site = $domain->site;

        if ($site->isPanel()) {
            session()->flash('error', 'The panel alias cannot be secured here.');

            return redirect()->route('domain.show', $domain_id);
        }

        try {
            $secured = $this->daemonService->enableAliasSSL($domain->domain);
        } catch (\Throwable $e) {
            report($e);
            $secured = false;
        }

        if (! $secured) {
            AuditService::log('update', $domain, 'Alias SSL failed for '.$domain->domain, severity: 'error');
            session()->flash('error', 'Could not secure the alias. Check the daemon and try again.');

            return redirect()->route('domain.show', $domain_id);
        }

        AuditService::log('update', $domain, 'Alias SSL enabled for '.$domain->domain);
        session()->flash('success', 'Certificate issued for alias '.$domain->domain.'.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Store the registrar expiry date for a domain.
     */
    public function updateExpiry(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'expires_at' => 'nullable|date_format:Y-m-d',
        ]);

        $domain->update([
            'expires_at' => $validated['expires_at'] ?: null,
        ]);

        session()->flash('success', 'Domain expiry date updated.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Store the default TTL used for records in this zone.
     */
    public function updateDefaultTtl(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'default_ttl' => 'nullable|integer|min:60|max:86400',
        ]);

        $this->domainService->updateDefaultTtl(
            $domain,
            $validated['default_ttl'] ?? null
        );

        session()->flash('success', 'Zone default TTL updated.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Store the SOA settings for this zone and sync the local zone file.
     */
    public function updateSoa(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'soa_primary_ns' => 'nullable|string|max:255|regex:/^[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?)*\.?$/',
            'soa_hostmaster' => 'nullable|string|max:255|regex:/^[a-zA-Z0-9@.-]+$/',
            'soa_refresh' => 'nullable|integer|min:60|max:2147483647',
            'soa_retry' => 'nullable|integer|min:60|max:2147483647',
            'soa_expire' => 'nullable|integer|min:60|max:2147483647',
            'soa_minimum' => 'nullable|integer|min:60|max:2147483647',
        ]);

        $domain = $this->domainService->updateSoaSettings($domain, [
            'primary_ns' => $validated['soa_primary_ns'] ?? null,
            'hostmaster' => $validated['soa_hostmaster'] ?? null,
            'refresh' => $validated['soa_refresh'] ?? null,
            'retry' => $validated['soa_retry'] ?? null,
            'expire' => $validated['soa_expire'] ?? null,
            'minimum' => $validated['soa_minimum'] ?? null,
        ]);

        try {
            $result = $this->dnsService->updateSoa(
                $domain->domain,
                $this->domainService->soaSettings($domain)
            );
            $decoded = json_decode($result, true);

            if (is_array($decoded) && ($decoded['code'] ?? 1) === 0) {
                session()->flash('success', 'SOA settings saved and zone updated.');
            } else {
                session()->flash('warning', 'SOA settings saved, but the zone file was not updated.');
            }
        } catch (\Exception $e) {
            session()->flash('warning', 'SOA settings saved, but the zone file was not updated.');
        }

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Compare DNS answers from public resolvers for this domain.
     */
    public function checkPropagation(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'type' => 'required|string|in:A,AAAA,MX,TXT,NS,CAA',
            'name' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($domain): void {
                    if ($value !== $domain->domain && ! str_ends_with((string) $value, '.'.$domain->domain)) {
                        $fail('The name must be the domain or a subdomain of it.');
                    }
                },
            ],
        ]);

        $result = $this->dnsService->checkPropagation(
            $validated['name'] ?? $domain->domain,
            $validated['type']
        );

        session()->flash('propagation', $result);

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Show the BIND zone import form.
     */
    public function importZoneForm(mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        return view('domain.dns.import', [
            'domain' => $domain,
            'preview' => session('zone_import'),
            'input' => session('zone_input', ''),
        ]);
    }

    /**
     * Parse uploaded zone text and show what would be imported without writing anything.
     */
    public function previewZoneImport(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'zone_text' => 'required|string|max:65536',
        ]);

        try {
            $preview = $this->zoneImports->preview($domain, $validated['zone_text']);
        } catch (\Exception $e) {
            return redirect()->route('domain.dns.import', $domain_id)
                ->withInput(['zone_text' => $validated['zone_text']])
                ->withErrors(['zone_text' => $e->getMessage()]);
        }

        return redirect()->route('domain.dns.import', $domain_id)
            ->withInput(['zone_text' => $validated['zone_text']])
            ->with('zone_import', $preview);
    }

    /**
     * Import a previewed BIND zone into the database and the local zone file.
     */
    public function importZone(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'zone_text' => 'required|string|max:65536',
        ]);

        try {
            $result = $this->zoneImports->import($domain, $validated['zone_text']);
        } catch (\Exception $e) {
            return redirect()->route('domain.dns.import', $domain_id)
                ->withInput(['zone_text' => $validated['zone_text']])
                ->withErrors(['zone_text' => $e->getMessage()]);
        }

        session()->flash('success', "Imported {$result['imported']} DNS records from the zone file.");

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Save the current records of a zone as a reusable template.
     */
    public function storeZoneTemplate(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'description' => 'nullable|string|max:255',
        ]);

        try {
            $template = $this->zoneTemplates->save(
                $domain,
                $validated['name'],
                $validated['description'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('domain.show', $domain_id)->withErrors(['name' => $e->getMessage()]);
        }

        session()->flash('success', 'Saved zone template '.$template->name.'.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Apply a saved template to this zone after checking for conflicts.
     */
    public function applyZoneTemplate(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'template_id' => 'required|integer|exists:dns_zone_templates,id',
        ]);

        $template = DnsZoneTemplate::findOrFail($validated['template_id']);

        try {
            $records = $this->zoneTemplates->records($template);
        } catch (InvalidArgumentException $e) {
            session()->flash('error', 'Cannot apply template: '.$e->getMessage());

            return redirect()->route('domain.show', $domain_id);
        }

        try {
            $result = $this->templateApplies->apply($domain, $template);
        } catch (InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->route('domain.show', $domain_id);
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->route('domain.show', $domain_id);
        }

        session()->flash('success', 'Applied '.$result['applied'].' DNS records from template '.$result['template'].'.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Remove a saved zone template.
     */
    public function deleteZoneTemplate(mixed $domain_id, int|string $template_id): mixed
    {
        $template = DnsZoneTemplate::findOrFail($template_id);
        $template->delete();

        session()->flash('success', 'Deleted zone template '.$template->name.'.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Download the current DNS records as a BIND zone file.
     */
    public function exportZone(mixed $domain_id, ZoneExportService $export): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        return response($export->zone($domain), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$export->filename($domain).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Sign a zone with DNSSEC and show the DS records for the registrar.
     */
    public function enableDnssec(mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        try {
            $result = json_decode($this->dnsService->enableDnssec($domain->domain), true);

            if (is_array($result) && ($result['code'] ?? 1) === 0) {
                session()->flash('success', 'DNSSEC enabled. Add the DS records below to your registrar.');
            } else {
                session()->flash('error', $result['message'] ?? 'Failed to enable DNSSEC.');
            }
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to enable DNSSEC: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Build the TSIG key and BIND snippets for secondary name servers.
     */
    public function configureSecondaryDns(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'secondaries' => ['required', 'string', 'max:2000'],
            'primary_ip' => ['required', 'string', 'max:45'],
        ]);

        $lines = preg_split('/\R/', $validated['secondaries']) ?: [];

        try {
            $this->dnsSecondary->configure(
                $domain->domain,
                $lines,
                $validated['primary_ip']
            );
            session()->flash('success', 'Secondary DNS config generated. Apply the snippets below on your name servers.');
        } catch (InvalidArgumentException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->withInput()
                ->withErrors(['secondaries' => $e->getMessage()]);
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to generate secondary DNS config: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    public function update(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'domain' => 'required|string|max:255',
            'server_id' => 'required|string|exists:servers,server_id',
            'site_id' => 'nullable|string|exists:sites,site_id',
            'is_primary' => 'nullable|boolean',
        ]);

        try {
            $this->domainService->updateDomain($domain, $validated);
            session()->flash('success', 'Domain updated.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to update domain: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    public function destroy(mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        // Remove daemon alias if non-primary with a site
        if (! $domain->is_primary && $domain->site) {
            try {
                $this->daemonService->deleteAlias($domain->domain);
            } catch (\Exception $e) {
                // Continue with DB deletion even if daemon fails
            }
        }

        $this->domainService->deleteDomain($domain);

        session()->flash('success', 'Domain deleted.');

        return redirect()->route('domain.list');
    }

    public function newDnsRecord(mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        return view('domain.dns.new', compact('domain'));
    }

    public function createDnsRecord(Request $request, mixed $domain_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $request->validate([
            'zone' => ['required', 'string', 'max:255', 'regex:'.self::DNS_HOST_PATTERN],
            'type' => 'required|string|in:'.implode(',', DnsService::ALLOWED_RECORD_TYPES),
            'value' => 'required|string',
            'ttl' => 'nullable|integer|min:60|max:86400',
            'priority' => 'nullable|integer|min:0|max:65535',
        ]);

        $conflict = $this->findRecordConflict($domain, $request->zone, $request->type, $request->value);
        if ($conflict) {
            session()->flash('error', 'DNS record conflict: '.$conflict);

            return redirect()->route('domain.show', $domain_id);
        }

        try {
            $dnsRecord = new DnsRecord;
            $dnsRecord->domain_id = $domain_id;
            $dnsRecord->site_id = $domain->site_id;
            $ttl = $this->domainService->recordTtl(
                $request->ttl === null ? null : (int) $request->ttl,
                $domain->default_ttl
            );
            $dnsRecord->ttl = $ttl;
            $dnsRecord->zone = $request->zone;
            $dnsRecord->type = $request->type;
            $dnsRecord->value = $request->value;
            $dnsRecord->priority = $request->priority;
            $dnsRecord->save();

            $this->dnsService->addRecord(
                $domain->domain,
                $request->zone,
                $request->type,
                $request->value,
                $ttl
            );

            $this->dnsChanges->record($domain, 'create', (int) $dnsRecord->id, null, $this->recordSnapshot($dnsRecord));

            session()->flash('success', 'DNS record created.');
        } catch (\Exception $e) {
            // Rollback DB record if zone sync failed
            if (isset($dnsRecord) && $dnsRecord->exists) {
                $dnsRecord->delete();
            }
            session()->flash('error', 'Failed to create DNS record: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    public function editDnsRecord(mixed $domain_id, mixed $dns_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);
        $dnsRecord = DnsRecord::where('domain_id', $domain_id)->where('id', $dns_id)->first();

        if (! $domain || ! $dnsRecord) {
            abort(404, 'Domain or DNS record not found');
        }

        return view('domain.dns.edit', compact('domain', 'dnsRecord'));
    }

    public function updateDnsRecord(Request $request, mixed $domain_id, mixed $dns_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);
        $dnsRecord = DnsRecord::where('domain_id', $domain_id)->where('id', $dns_id)->first();

        if (! $domain || ! $dnsRecord) {
            abort(404, 'Domain or DNS record not found');
        }

        $request->validate([
            'zone' => ['required', 'string', 'max:255', 'regex:'.self::DNS_HOST_PATTERN],
            'type' => 'required|string|in:'.implode(',', DnsService::ALLOWED_RECORD_TYPES),
            'value' => 'required|string',
            'ttl' => 'nullable|integer|min:60|max:86400',
            'priority' => 'nullable|integer|min:0|max:65535',
        ]);

        $conflict = $this->findRecordConflict($domain, $request->zone, $request->type, $request->value, $dnsRecord->id);
        if ($conflict) {
            session()->flash('error', 'DNS record conflict: '.$conflict);

            return redirect()->route('domain.show', $domain_id);
        }

        try {
            // Store old values for zone rollback
            $oldZone = $dnsRecord->zone;
            $oldType = $dnsRecord->type;
            $oldValue = $dnsRecord->value;
            $oldTtl = (int) $dnsRecord->ttl;
            $oldPriority = $dnsRecord->priority;

            // Update DB first
            $ttl = $this->domainService->recordTtl(
                $request->ttl === null ? null : (int) $request->ttl,
                $domain->default_ttl
            );
            $dnsRecord->ttl = $ttl;
            $dnsRecord->zone = $request->zone;
            $dnsRecord->type = $request->type;
            $dnsRecord->value = $request->value;
            $dnsRecord->priority = $request->priority;
            $dnsRecord->save();

            // Then update zone file
            try {
                $this->dnsService->deleteRecord($domain->domain, $oldZone, $oldType, $oldValue);
                $this->dnsService->addRecord(
                    $domain->domain,
                    $request->zone,
                    $request->type,
                    $request->value,
                    $ttl
                );
            } catch (\Exception $e) {
                // Zone sync failed — rollback DB to old values
                $dnsRecord->zone = $oldZone;
                $dnsRecord->type = $oldType;
                $dnsRecord->value = $oldValue;
                $dnsRecord->save();
                throw $e;
            }

            $this->dnsChanges->record($domain, 'update', (int) $dnsRecord->id, [
                'zone' => $oldZone,
                'type' => $oldType,
                'value' => $oldValue,
                'ttl' => $oldTtl,
                'priority' => $oldPriority,
            ], $this->recordSnapshot($dnsRecord));

            session()->flash('success', 'DNS record updated.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to update DNS record: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    public function deleteDnsRecord(mixed $domain_id, mixed $dns_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);
        $dnsRecord = DnsRecord::where('domain_id', $domain_id)->where('id', $dns_id)->first();

        if (! $domain || ! $dnsRecord) {
            abort(404, 'Domain or DNS record not found');
        }

        try {
            $zone = $dnsRecord->zone;
            $type = $dnsRecord->type;
            $value = $dnsRecord->value;

            // Delete from DB first
            $dnsRecord->delete();

            // Then remove from zone file
            $this->dnsService->deleteRecord($domain->domain, $zone, $type, $value);

            $this->dnsChanges->record($domain, 'delete', (int) $dnsRecord->id, [
                'zone' => $zone,
                'type' => $type,
                'value' => $value,
                'ttl' => (int) $dnsRecord->ttl,
                'priority' => $dnsRecord->priority,
            ], null);

            session()->flash('success', 'DNS record deleted.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to delete DNS record: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Undo the last change made to one DNS record.
     */
    public function rollbackDnsChange(mixed $domain_id, mixed $change_id): mixed
    {
        $domain = $this->domainService->getDomainById($domain_id);
        $change = DnsChange::where('domain_id', $domain_id)->findOrFail($change_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        try {
            $this->dnsChanges->rollback($domain, $change);
            session()->flash('success', 'DNS change rolled back.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to roll back DNS change: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function recordSnapshot(DnsRecord $dnsRecord): array
    {
        return [
            'zone' => (string) $dnsRecord->zone,
            'type' => (string) $dnsRecord->type,
            'value' => (string) $dnsRecord->value,
            'ttl' => (int) $dnsRecord->ttl,
            'priority' => $dnsRecord->priority,
        ];
    }

    /**
     * Check proposed record data against the records already stored for this domain.
     */
    private function findRecordConflict(
        Domain $domain,
        string $name,
        string $type,
        string $value,
        int|string|null $excludeId = null
    ): ?string {
        $existing = $domain->dnsRecords()
            ->get(['id', 'zone', 'type', 'value'])
            ->toArray();

        return $this->dnsConflictService->findConflict(
            $existing,
            $name,
            $type,
            $value,
            $domain->domain,
            $excludeId
        );
    }
}
