<?php

namespace App\Http\Controllers;

use App\Models\DnsRecord;
use App\Models\DnsZoneTemplate;
use App\Models\Domain;
use App\Models\Server;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\DnsConflictService;
use App\Services\DnsService;
use App\Services\DomainService;
use App\Services\ZoneTemplateService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DomainController extends Controller
{
    protected $domainService;

    protected $dnsService;

    protected $daemonService;

    protected $dnsConflictService;

    protected $zoneTemplates;

    public function __construct(
        DomainService $domainService,
        DnsService $dnsService,
        DaemonService $daemonService,
        DnsConflictService $dnsConflictService,
        ZoneTemplateService $zoneTemplates
    ) {
        $this->domainService = $domainService;
        $this->dnsService = $dnsService;
        $this->daemonService = $daemonService;
        $this->dnsConflictService = $dnsConflictService;
        $this->zoneTemplates = $zoneTemplates;
    }

    public function index()
    {
        $stats = [
            'total' => Domain::count(),
            'primary' => Domain::where('is_primary', true)->count(),
            'aliases' => Domain::where('is_primary', false)->count(),
            'total_dns_records' => DnsRecord::count(),
        ];

        return view('domain.list', compact('stats'));
    }

    public function create()
    {
        $servers = Server::all();
        $sites = Site::all();

        return view('domain.create', compact('servers', 'sites'));
    }

    public function store(Request $request)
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

    public function show($domain_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $dnsRecords = $this->domainService->getDnsRecords($domain_id);
        $stats = $this->domainService->getDomainStats($domain);
        $dsRecords = $this->dnsService->getDsRecords($domain->domain);

        return view('domain.edit', [
            'domain' => $domain,
            'dnsRecords' => $dnsRecords,
            'stats' => $stats,
            'expiry' => $this->domainService->getExpiryStatus($domain),
            'soa' => $this->domainService->soaSettings($domain),
            'propagation' => session('propagation'),
            'dsRecords' => $dsRecords,
            'templates' => DnsZoneTemplate::query()->orderBy('name')->get(),
        ]);
    }

    /**
     * Store the registrar expiry date for a domain.
     */
    public function updateExpiry(Request $request, $domain_id)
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
    public function updateDefaultTtl(Request $request, $domain_id)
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
    public function updateSoa(Request $request, $domain_id)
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
    public function checkPropagation(Request $request, $domain_id)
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
    public function importZoneForm($domain_id)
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
    public function previewZoneImport(Request $request, $domain_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'zone_text' => 'required|string|max:65536',
        ]);

        try {
            $parsed = $this->dnsService->parseZoneFile($validated['zone_text']);
        } catch (\Exception $e) {
            return redirect()->route('domain.dns.import', $domain_id)
                ->withInput(['zone_text' => $validated['zone_text']])
                ->withErrors(['zone_text' => $e->getMessage()]);
        }

        $conflicts = [];
        foreach ($parsed['records'] as $record) {
            $conflict = $this->findRecordConflict(
                $domain,
                $record['name'],
                $record['type'],
                $record['value']
            );
            if ($conflict) {
                $conflicts[] = $record['type'].' '.$record['name'].': '.$conflict;
            }
        }

        $preview = [
            'default_ttl' => $parsed['default_ttl'],
            'soa' => $parsed['soa'],
            'records' => $parsed['records'],
            'conflicts' => $conflicts,
        ];

        return redirect()->route('domain.dns.import', $domain_id)
            ->withInput(['zone_text' => $validated['zone_text']])
            ->with('zone_import', $preview);
    }

    /**
     * Import a previewed BIND zone into the database and the local zone file.
     */
    public function importZone(Request $request, $domain_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $validated = $request->validate([
            'zone_text' => 'required|string|max:65536',
        ]);

        try {
            $parsed = $this->dnsService->parseZoneFile($validated['zone_text']);
        } catch (\Exception $e) {
            return redirect()->route('domain.dns.import', $domain_id)
                ->withInput(['zone_text' => $validated['zone_text']])
                ->withErrors(['zone_text' => $e->getMessage()]);
        }

        $imported = 0;
        $createdRecords = [];

        try {
            foreach ($parsed['records'] as $record) {
                $conflict = $this->findRecordConflict(
                    $domain,
                    $record['name'],
                    $record['type'],
                    $record['value']
                );
                if ($conflict) {
                    throw new \Exception("Record {$record['type']} {$record['name']} conflicts: {$conflict}");
                }

                $dnsRecord = new DnsRecord;
                $dnsRecord->domain_id = $domain_id;
                $dnsRecord->site_id = $domain->site_id;
                $dnsRecord->ttl = $this->domainService->recordTtl(
                    $record['ttl'],
                    $parsed['default_ttl'] ?? $domain->default_ttl
                );
                $dnsRecord->zone = $record['name'];
                $dnsRecord->type = $record['type'];
                $dnsRecord->value = $record['value'];
                $dnsRecord->priority = $record['priority'];
                $dnsRecord->save();
                $createdRecords[] = $dnsRecord;

                $this->dnsService->addRecord(
                    $domain->domain,
                    $record['name'],
                    $record['type'],
                    $record['value'],
                    $dnsRecord->ttl
                );
                $imported++;
            }

            if ($parsed['soa']) {
                $settings = [
                    'primary_ns' => (string) $parsed['soa']['primary_ns'],
                    'hostmaster' => (string) $parsed['soa']['hostmaster'],
                    'refresh' => (int) $parsed['soa']['refresh'],
                    'retry' => (int) $parsed['soa']['retry'],
                    'expire' => (int) $parsed['soa']['expire'],
                    'minimum' => (int) $parsed['soa']['minimum'],
                ];
                $this->domainService->updateSoaSettings($domain, $settings);
                $this->dnsService->updateSoa($domain->domain, $this->domainService->soaSettings($domain->fresh()));
            }

            if ($parsed['default_ttl'] !== null) {
                $this->domainService->updateDefaultTtl($domain, $parsed['default_ttl']);
            }
        } catch (\Exception $e) {
            foreach ($createdRecords as $created) {
                try {
                    $this->dnsService->deleteRecord($domain->domain, $created->zone, $created->type, $created->value);
                } catch (\Exception) {
                    // Keep the database consistent even when the zone file has no copy yet.
                }
                $created->delete();
            }

            return redirect()->route('domain.dns.import', $domain_id)
                ->withInput(['zone_text' => $validated['zone_text']])
                ->withErrors(['zone_text' => 'Import failed: '.$e->getMessage()]);
        }

        session()->flash('success', "Imported {$imported} DNS records from the zone file.");

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Save the current records of a zone as a reusable template.
     */
    public function storeZoneTemplate(Request $request, $domain_id)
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
    public function applyZoneTemplate(Request $request, $domain_id)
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

        $existing = $domain->dnsRecords()->get(['id', 'zone', 'type', 'value'])->toArray();
        $conflicts = [];

        foreach ($records as $record) {
            $conflict = $this->dnsConflictService->findConflict(
                $existing,
                $record['name'],
                $record['type'],
                $record['value'],
                $domain->domain
            );
            if ($conflict) {
                $conflicts[] = $record['type'].' '.$record['name'].': '.$conflict;
            }
        }

        if ($conflicts !== []) {
            session()->flash('error', 'DNS record conflict: '.implode(', ', $conflicts));

            return redirect()->route('domain.show', $domain_id);
        }

        $createdRecords = [];

        try {
            foreach ($records as $record) {
                $dnsRecord = new DnsRecord;
                $dnsRecord->domain_id = $domain_id;
                $dnsRecord->site_id = $domain->site_id;
                $dnsRecord->ttl = $this->domainService->recordTtl($record['ttl'], $template->default_ttl);
                $dnsRecord->zone = $record['name'];
                $dnsRecord->type = $record['type'];
                $dnsRecord->value = $record['value'];
                $dnsRecord->priority = $record['priority'];
                $dnsRecord->save();
                $createdRecords[] = $dnsRecord;

                $this->dnsService->addRecord(
                    $domain->domain,
                    $record['name'],
                    $record['type'],
                    $record['value'],
                    $dnsRecord->ttl
                );
            }
        } catch (\Exception $e) {
            foreach ($createdRecords as $created) {
                try {
                    $this->dnsService->deleteRecord($domain->domain, $created->zone, $created->type, $created->value);
                } catch (\Exception) {
                    // Keep the database consistent even when the zone file has no copy yet.
                }
                $created->delete();
            }

            session()->flash('error', 'Failed to apply template: '.$e->getMessage());

            return redirect()->route('domain.show', $domain_id);
        }

        session()->flash('success', 'Applied '.count($records).' DNS records from template '.$template->name.'.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Remove a saved zone template.
     */
    public function deleteZoneTemplate($domain_id, $template_id)
    {
        $template = DnsZoneTemplate::findOrFail($template_id);
        $template->delete();

        session()->flash('success', 'Deleted zone template '.$template->name.'.');

        return redirect()->route('domain.show', $domain_id);
    }

    /**
     * Download the current DNS records as a BIND zone file.
     */
    public function exportZone($domain_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $records = $this->domainService->getDnsRecords($domain_id)
            ->map(fn ($record): array => [
                'name' => (string) $record->zone,
                'ttl' => $record->ttl === null ? null : (int) $record->ttl,
                'type' => strtoupper((string) $record->type),
                'value' => (string) $record->value,
                'priority' => $record->priority === null ? null : (int) $record->priority,
            ])->all();

        $zoneFile = $this->dnsService->exportZone(
            $domain->domain,
            $records,
            $this->domainService->getDefaultTtl($domain),
            $this->domainService->soaSettings($domain)
        );

        return response($zoneFile, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$domain->domain.'.zone"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Sign a zone with DNSSEC and show the DS records for the registrar.
     */
    public function enableDnssec($domain_id)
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

    public function update(Request $request, $domain_id)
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

    public function destroy($domain_id)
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

    public function newDnsRecord($domain_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        return view('domain.dns.new', compact('domain'));
    }

    public function createDnsRecord(Request $request, $domain_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        $request->validate([
            'zone' => 'required|string',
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

    public function editDnsRecord($domain_id, $dns_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);
        $dnsRecord = DnsRecord::where('domain_id', $domain_id)->where('id', $dns_id)->first();

        if (! $domain || ! $dnsRecord) {
            abort(404, 'Domain or DNS record not found');
        }

        return view('domain.dns.edit', compact('domain', 'dnsRecord'));
    }

    public function updateDnsRecord(Request $request, $domain_id, $dns_id)
    {
        $domain = $this->domainService->getDomainById($domain_id);
        $dnsRecord = DnsRecord::where('domain_id', $domain_id)->where('id', $dns_id)->first();

        if (! $domain || ! $dnsRecord) {
            abort(404, 'Domain or DNS record not found');
        }

        $request->validate([
            'zone' => 'required|string',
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

            session()->flash('success', 'DNS record updated.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to update DNS record: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
    }

    public function deleteDnsRecord($domain_id, $dns_id)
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

            session()->flash('success', 'DNS record deleted.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to delete DNS record: '.$e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id);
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
