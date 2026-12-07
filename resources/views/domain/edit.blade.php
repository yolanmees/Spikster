@extends('layouts.app')

@section('title', $domain->display_domain . ' — DNS Management')

@section('content')
    <div class="space-y-6">
        <x-page-header :title="$domain->display_domain" subtitle="DNS Records Management">
            <x-slot name="actions">
                <x-back-button :href="route('domain.list')" label="Back to Domains" />
                <x-primary-button tag="a" href="{{ route('domain.dns.import', $domain->domain_id) }}">
                    <x-icon icon="upload" class="-ml-1 mr-1.5 h-4 w-4" />
                    Import BIND Zone
                </x-primary-button>
                <x-primary-button tag="a" href="{{ route('domain.dns.export', $domain->domain_id) }}">
                    <i data-lucide="download" class="-ml-1 mr-1.5 h-4 w-4"></i>
                    Export BIND Zone
                </x-primary-button>
                <x-primary-button tag="a" href="{{ route('domain.dns.new', $domain->domain_id) }}">
                    <x-icon icon="plus" class="-ml-1 mr-1.5 h-4 w-4" />
                    Add DNS Record
                </x-primary-button>
            </x-slot>
        </x-page-header>

        <x-flash-messages />

        {{-- Stats --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">DNS Records</p>
                        <p class="mt-2 text-2xl font-semibold">{{ $stats['dns_records_count'] }}</p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="network" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Type</p>
                        <p class="mt-2 text-2xl font-semibold">
                            @if ($domain->is_primary)
                                <span class="inline-flex items-center rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-medium text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">Primary</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Alias</span>
                            @endif
                        </p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="tag" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Site</p>
                        <p class="mt-2 text-lg font-semibold truncate">
                            @if ($domain->site)
                                <a href="{{ route('site.edit', $domain->site_id) }}" class="text-purple-700 hover:text-purple-800 dark:text-purple-400 dark:hover:text-purple-300">
                                    {{ $domain->site->domain }}
                                </a>
                            @else
                                <span class="text-zinc-400">&mdash;</span>
                            @endif
                        </p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="app-window" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Server</p>
                        <p class="mt-2 text-lg font-semibold truncate">
                            @if ($domain->server)
                                {{ $domain->server->name }}
                            @else
                                <span class="text-zinc-400">&mdash;</span>
                            @endif
                        </p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="server" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
        </div>

        {{-- Domain purpose --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Domain purpose</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Choose how this domain is used. Email only, DNS only and parking page domains are detached from websites.</p>
                </div>
                <span class="inline-flex items-center self-start rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-medium text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                    {{ $purposeOptions[$domain->purpose] ?? 'Web hosting' }}
                </span>
            </div>

            <form method="POST" action="{{ route('domain.purpose.update', $domain->domain_id) }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                @csrf
                @method('PUT')
                <div class="flex-1 sm:max-w-xs">
                    <label for="purpose" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Purpose</label>
                    <select id="purpose" name="purpose"
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @foreach ($purposeOptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('purpose', $domain->purpose) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('purpose')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-primary-button type="submit">Save purpose</x-primary-button>
            </form>
        </div>

        {{-- Parking page --}}
        @if ($domain->purpose === \App\Services\DomainService::PURPOSE_PARKED)
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Parking page</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">This domain serves a simple parking page over HTTP. Point its A record to this server to show it.</p>
                </div>
                <div class="p-5">
                    <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $domain->display_domain }}</p>
                </div>
            </div>
        @endif

        {{-- Alias SSL --}}
        @if (! $domain->is_primary && $domain->site && $domain->purpose === \App\Services\DomainService::PURPOSE_WEB && ! str_starts_with(strtolower($domain->domain), '*.'))
            <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Alias SSL</h2>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Issue a certificate for this alias so it serves HTTPS on the same site.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('domain.alias.secure', $domain->domain_id) }}" class="p-5">
                    @csrf
                    <x-primary-button type="submit">Secure alias</x-primary-button>
                </form>
            </div>
        @endif

        {{-- Zone default TTL --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Default TTL</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">New records use this TTL unless you set one for the record itself. Leave empty for 3600 seconds.</p>
                </div>
                @if ($domain->default_ttl)
                    <span class="inline-flex items-center self-start rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-700 dark:bg-sky-700/15 dark:text-sky-300">{{ $domain->default_ttl }}s</span>
                @else
                    <span class="inline-flex items-center self-start rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Default 3600s</span>
                @endif
            </div>

            <form method="POST" action="{{ route('domain.ttl.update', $domain->domain_id) }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                @csrf
                @method('PUT')
                <div class="flex-1 sm:max-w-xs">
                    <label for="default_ttl" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Zone TTL in seconds</label>
                    <input type="number" id="default_ttl" name="default_ttl" value="{{ old('default_ttl', $domain->default_ttl) }}" min="60" max="86400"
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('default_ttl')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-primary-button type="submit">Save default TTL</x-primary-button>
            </form>
        </div>

        {{-- Zone SOA settings --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">SOA settings</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Set the primary nameserver, hostmaster and timers for this zone. Leave a field empty to use the value shown as placeholder. The serial is bumped automatically.</p>
                </div>
                <span class="inline-flex items-center self-start rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $soa['primary_ns'] }}</span>
            </div>

            <form method="POST" action="{{ route('domain.soa.update', $domain->domain_id) }}" class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
                @csrf
                @method('PUT')
                <div>
                    <label for="soa_primary_ns" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Primary nameserver</label>
                    <input type="text" id="soa_primary_ns" name="soa_primary_ns" value="{{ old('soa_primary_ns', $domain->soa_primary_ns) }}" placeholder="{{ $soa['primary_ns'] }}"
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('soa_primary_ns')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="soa_hostmaster" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Hostmaster email</label>
                    <input type="text" id="soa_hostmaster" name="soa_hostmaster" value="{{ old('soa_hostmaster', $domain->soa_hostmaster) }}" placeholder="{{ $soa['hostmaster'] }}"
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('soa_hostmaster')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                @foreach (['refresh' => 'Refresh', 'retry' => 'Retry', 'expire' => 'Expire', 'minimum' => 'Minimum TTL'] as $field => $label)
                    <div>
                        <label for="soa_{{ $field }}" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ $label }} in seconds</label>
                        <input type="number" id="soa_{{ $field }}" name="soa_{{ $field }}" value="{{ old('soa_'.$field, $domain->{'soa_'.$field}) }}" placeholder="{{ $soa[$field] }}" min="60" max="2147483647"
                            class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @error('soa_'.$field)
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
                <div class="sm:col-span-2 lg:col-span-3">
                    <x-primary-button type="submit">Save SOA settings</x-primary-button>
                </div>
            </form>
        </div>

        {{-- Clone zone --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Clone zone</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Copy all DNS records and the default TTL from {{ $domain->domain }} to another domain. Conflicting records stop the clone.</p>
            </div>

            @if ($cloneTargets->isEmpty())
                <p class="p-5 text-sm text-zinc-500 dark:text-zinc-400">No other domains are available.</p>
            @else
                <form method="POST" action="{{ route('domain.dns.clone', $domain->domain_id) }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1">
                        <label for="clone_target_domain_id" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Target domain</label>
                        <select id="clone_target_domain_id" name="target_domain_id" required
                            class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                            <option value="">Choose a domain</option>
                            @foreach ($cloneTargets as $target)
                                <option value="{{ $target->domain_id }}" @selected(old('target_domain_id') === $target->domain_id)>{{ $target->domain }}</option>
                            @endforeach
                        </select>
                        @error('target_domain_id')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <x-primary-button type="submit">Clone zone</x-primary-button>
                </form>
            @endif
        </div>

        {{-- Zone templates --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Zone templates</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Save the records of {{ $domain->domain }} as a template. Apply a template to another domain.</p>
            </div>

            <form method="POST" action="{{ route('domain.dns.templates.store', $domain->domain_id) }}" class="grid gap-4 p-5 sm:grid-cols-3 sm:items-end">
                @csrf
                <div>
                    <label for="template_name" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Template name</label>
                    <input type="text" id="template_name" name="name" value="{{ old('name') }}" maxlength="80" required
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('name')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="template_description" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Description</label>
                    <input type="text" id="template_description" name="description" value="{{ old('description') }}" maxlength="255"
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                </div>
                <div>
                    <x-primary-button type="submit">Save template</x-primary-button>
                </div>
            </form>

            @if ($templates->isNotEmpty())
                <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800">
                    @foreach ($templates as $template)
                        <li class="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-zinc-900 dark:text-white">{{ $template->name }}</p>
                                <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $template->description ?: 'No description' }} · {{ count($template->records) }} records</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('domain.dns.templates.apply', $domain->domain_id) }}">
                                    @csrf
                                    <input type="hidden" name="template_id" value="{{ $template->id }}">
                                    <x-primary-button type="submit">Apply</x-primary-button>
                                </form>
                                <form method="POST" action="{{ route('domain.dns.templates.delete', [$domain->domain_id, $template->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="inline-flex items-center rounded-lg border border-zinc-300 px-4 py-2.5 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Domain expiry --}}
        {{-- Registrar nameservers and glue records --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Registrar nameservers and glue</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Change nameservers and glue records at the registrar for {{ $domain->domain }}. This contacts a real registrar, so check the confirm box only when you are sure.</p>
            </div>

            @error('registrar')
                <p class="px-5 pt-4 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror

            @if ($result = session('registrar_result'))
                <p class="px-5 pt-4 text-sm text-emerald-700 dark:text-emerald-300">{{ $result['message'] }}</p>
            @endif

            @if ($registrars === [])
                <p class="p-5 text-sm text-zinc-500 dark:text-zinc-400">No registrar is configured. Add API credentials in the environment file.</p>
            @else
                <div class="grid gap-6 p-5 lg:grid-cols-2">
                    <form method="POST" action="{{ route('domain.registrar.nameservers', $domain->domain_id) }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="registrar-provider" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Registrar</label>
                            <select id="registrar-provider" name="provider"
                                    class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                @foreach ($registrars as $registrar)
                                    <option value="{{ $registrar['name'] }}" @selected(old('provider', $registrars[0]['name']) === $registrar['name'])>
                                        {{ $registrar['name'] }}{{ $registrar['configured'] ? '' : ' (no credentials)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="registrar-nameservers" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Nameservers, comma separated</label>
                            <input type="text" id="registrar-nameservers" name="nameservers" value="{{ old('nameservers') }}" placeholder="ns1.example.com, ns2.example.com"
                                   class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        </div>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="confirm" value="1" class="rounded border-zinc-300 dark:border-zinc-700">
                            Confirm this change
                        </label>
                        <x-primary-button type="submit">Update nameservers</x-primary-button>
                    </form>

                    <form method="POST" action="{{ route('domain.registrar.glue', $domain->domain_id) }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="glue-records" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Glue records, one host and address per line</label>
                            <textarea id="glue-records" name="records" rows="4" placeholder="ns1.{{ $domain->domain }} 192.0.2.10"
                                      class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">{{ old('records') }}</textarea>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="confirm" value="1" class="rounded border-zinc-300 dark:border-zinc-700">
                            Confirm this change
                        </label>
                        <x-primary-button type="submit">Update glue records</x-primary-button>
                    </form>
                </div>
            @endif
        </div>

        {{-- Domain expiry --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Domain expiry</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Track the registrar expiry date for {{ $domain->domain }}. Leave the date empty to clear it.</p>
                </div>
                @if ($expiry)
                    @if ($expiry['is_expired'])
                        <span class="inline-flex items-center self-start rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-700 dark:bg-red-700/15 dark:text-red-300">Expired</span>
                    @elseif ($expiry['days_remaining'] <= 30)
                        <span class="inline-flex items-center self-start rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-700/15 dark:text-amber-300">Expires soon</span>
                    @else
                        <span class="inline-flex items-center self-start rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-700/15 dark:text-emerald-300">Valid</span>
                    @endif
                @endif
            </div>

            <form method="POST" action="{{ route('domain.expiry.update', $domain->domain_id) }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                @csrf
                @method('PUT')
                <div class="flex-1 sm:max-w-xs">
                    <label for="expires_at" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Expiry date</label>
                    <input type="date" id="expires_at" name="expires_at" value="{{ old('expires_at', $expiry['expires_at'] ?? '') }}"
                        class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('expires_at')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-primary-button type="submit">Save expiry date</x-primary-button>
            </form>
        </div>

        {{-- Cloudflare DNS sync --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Cloudflare DNS</h2>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Preview or push the DNS records of {{ $domain->domain }} to Cloudflare. Add a token in Settings first.</p>
            </div>

            <div class="space-y-4 p-5">
                @if (! empty($cloudflareDetection['usesCloudflare']))
                    <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm dark:border-blue-800 dark:bg-blue-950/40">
                        <p class="font-medium text-blue-900 dark:text-blue-200">Cloudflare nameservers detected</p>
                        <p class="mt-1 text-blue-800 dark:text-blue-300">
                            {{ implode(', ', $cloudflareDetection['nameservers']) }}
                        </p>
                        <p class="mt-1 text-blue-700 dark:text-blue-300">
                            This domain can use the Cloudflare token to create its DNS records in one click.
                        </p>
                        @if (! empty($cloudflareConfigured))
                            <form method="POST" action="{{ route('domain.dns.cloudflare.sync', $domain->domain_id) }}" class="mt-3">
                                @csrf
                                <input type="hidden" name="confirm" value="1">
                                <x-primary-button type="submit">Create records in Cloudflare</x-primary-button>
                            </form>
                        @else
                            <p class="mt-2 text-blue-700 dark:text-blue-300">Add a Cloudflare token in Settings first.</p>
                        @endif
                    </div>
                @endif

                <div class="flex flex-wrap items-end gap-3">
                    <form method="POST" action="{{ route('domain.dns.cloudflare.preview', $domain->domain_id) }}">
                        @csrf
                        <x-secondary-button type="submit">Preview changes</x-secondary-button>
                    </form>

                    <form method="POST" action="{{ route('domain.dns.cloudflare.sync', $domain->domain_id) }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="confirm" value="1" required
                                class="rounded border-zinc-300 text-indigo-600 dark:border-zinc-700 dark:bg-zinc-800">
                            I want to update Cloudflare
                        </label>
                        <x-primary-button type="submit">Sync to Cloudflare</x-primary-button>
                    </form>
                </div>

                @error('confirm')
                    <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                @if ($cloudflareError = session('cloudflareError'))
                    <p class="text-sm text-red-600 dark:text-red-400">{{ $cloudflareError }}</p>
                @endif

                @if ($cloudflareSync = session('cloudflareSync'))
                    <div class="rounded-lg bg-zinc-50 p-4 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                        <p class="font-medium">Cloudflare {{ $cloudflareSync['mode'] }} for {{ $cloudflareSync['zone'] }}</p>
                        <p class="mt-1">Created: {{ $cloudflareSync['created'] }} &middot; Updated: {{ $cloudflareSync['updated'] }} &middot; Deleted: {{ $cloudflareSync['deleted'] }} &middot; Kept: {{ $cloudflareSync['kept'] }} &middot; Skipped: {{ $cloudflareSync['skipped'] }}</p>

                        @if (count($cloudflareSync['changes']))
                            <ul class="mt-3 space-y-1">
                                @foreach ($cloudflareSync['changes'] as $change)
                                    <li><span class="font-mono">{{ ucfirst($change['action']) }}</span> {{ $change['type'] }} {{ $change['name'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- DNS propagation check --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">DNS Propagation</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Compare answers from three public resolvers for {{ $domain->domain }}.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('domain.dns.check', $domain->domain_id) }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                @csrf
                <div class="flex-1">
                    <label for="propagation-name" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Name</label>
                    <input type="text" id="propagation-name" name="name" value="{{ old('name', $domain->domain) }}"
                           class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('name')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div class="sm:w-40">
                    <label for="propagation-type" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Type</label>
                    <select id="propagation-type" name="type"
                            class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @foreach (['A', 'AAAA', 'MX', 'TXT', 'NS', 'CAA'] as $type)
                            <option value="{{ $type }}" @selected(old('type', 'A') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('type')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-primary-button type="submit">Check Propagation</x-primary-button>
            </form>

            @if ($propagation)
                <div class="border-t border-zinc-200 p-5 dark:border-zinc-800">
                    <div class="mb-4 flex flex-wrap items-center gap-3">
                        <p class="text-sm text-zinc-700 dark:text-zinc-300">
                            Results for <span class="font-mono">{{ $propagation['domain'] }}</span> ({{ $propagation['type'] }})
                        </p>
                        @if ($propagation['propagated'])
                            <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-700/15 dark:text-emerald-300">Propagated</span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-700/15 dark:text-amber-300">Not propagated yet</span>
                        @endif
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                            <thead class="bg-zinc-50 dark:bg-zinc-900">
                                <tr>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Resolver</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Reachable</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Answers</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                                @foreach ($propagation['resolvers'] as $result)
                                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono text-sm text-zinc-900 dark:text-white">{{ $result['resolver'] }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $result['reachable'] ? 'Yes' : 'No' }}</td>
                                        <td class="px-5 py-3.5 font-mono text-sm text-zinc-500 dark:text-zinc-300">{{ $result['records'] ? implode(', ', $result['records']) : 'None' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        {{-- DNSSEC --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">DNSSEC</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Sign the zone for {{ $domain->domain }} and add the DS records at your registrar.</p>
                </div>
                @if (count($dsRecords) > 0)
                    <span class="inline-flex items-center self-start rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-700/15 dark:text-emerald-300">Signed</span>
                @else
                    <form method="POST" action="{{ route('domain.dnssec.enable', $domain->domain_id) }}">
                        @csrf
                        <x-primary-button type="submit">Enable DNSSEC</x-primary-button>
                    </form>
                @endif
            </div>

            @if (count($dsRecords) > 0)
                <div class="border-t border-zinc-200 p-5 dark:border-zinc-800">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                            <thead class="bg-zinc-50 dark:bg-zinc-900">
                                <tr>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Key tag</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Algorithm</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Digest type</th>
                                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Digest</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                                @foreach ($dsRecords as $ds)
                                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono text-sm text-zinc-900 dark:text-white">{{ $ds['key_tag'] }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $ds['algorithm'] }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $ds['digest_type'] }}</td>
                                        <td class="break-all px-5 py-3.5 font-mono text-xs text-zinc-500 dark:text-zinc-300">{{ $ds['digest'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        {{-- Secondary DNS --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Secondary DNS</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Send zone updates to secondary name servers with a TSIG key.</p>
                </div>
                @if ($secondaryDns)
                    <span class="inline-flex items-center self-start rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-700/15 dark:text-emerald-300">Configured</span>
                @endif
            </div>

            <form method="POST" action="{{ route('domain.dns.secondary', $domain->domain_id) }}" class="space-y-4 p-5">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="secondaries" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Secondary server IPs, one per line</label>
                        <textarea id="secondaries" name="secondaries" rows="4"
                            class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">{{ old('secondaries') }}</textarea>
                        @error('secondaries')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="primary_ip" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Primary server IP</label>
                        <input id="primary_ip" name="primary_ip" type="text" maxlength="45" value="{{ old('primary_ip', $secondaryDns['primary_ip'] ?? '') }}"
                            class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 font-mono text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        @error('primary_ip')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
                <x-primary-button type="submit">Generate secondary config</x-primary-button>
            </form>

            @if ($secondaryDns)
                <div class="grid gap-4 border-t border-zinc-200 p-5 dark:border-zinc-800 lg:grid-cols-2">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Primary server</h3>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Add this to the primary name server.</p>
                        <pre class="mt-2 overflow-x-auto rounded-lg bg-zinc-950 p-4 font-mono text-xs text-zinc-100">{{ $secondaryDns['master_config'] }}</pre>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Secondary servers</h3>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Add this to every secondary name server.</p>
                        <pre class="mt-2 overflow-x-auto rounded-lg bg-zinc-950 p-4 font-mono text-xs text-zinc-100">{{ $secondaryDns['secondary_config'] }}</pre>
                    </div>
                </div>
            @endif
        </div>

        {{-- DNS Records Table --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">DNS Records</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Manage DNS records for {{ $domain->domain }}</p>
                </div>
                <a href="{{ route('domain.dns.new', $domain->domain_id) }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-zinc-950 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-200 transition-colors">
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add DNS Record
                </a>
            </div>

            @if ($dnsRecords->count() > 0)
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                        <thead class="bg-zinc-50 dark:bg-zinc-900">
                            <tr>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Host</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Type</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Value</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">TTL</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Priority</th>
                                <th class="px-5 py-3 text-right text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                            @foreach ($dnsRecords as $record)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                    <td class="whitespace-nowrap px-5 py-3.5 font-mono text-sm text-zinc-900 dark:text-white">{{ $record->zone }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5">
                                        @php
                                            $typeColors = [
                                                'A'     => 'bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300',
                                        'AAAA'  => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                                        'CNAME' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                                                'MX'    => 'bg-amber-100 text-amber-700 dark:bg-amber-700/15 dark:text-amber-300',
                                                'TXT'   => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-700/15 dark:text-emerald-300',
                                                'NS'    => 'bg-rose-100 text-rose-700 dark:bg-rose-700/15 dark:text-rose-300',
                                                'SRV'   => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                                                'CAA'   => 'bg-sky-100 text-sky-700 dark:bg-sky-700/15 dark:text-sky-300',
                                                'TLSA'  => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-700/15 dark:text-indigo-300',
                                            ];
                                            $class = $typeColors[$record->type] ?? 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300';
                                        @endphp
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $class }}">
                                            {{ $record->type }}
                                        </span>
                                    </td>
                                    <td class="max-w-xs truncate px-5 py-3.5 font-mono text-sm text-zinc-500 dark:text-zinc-300">{{ Str::limit($record->value, 50) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $record->ttl }}s</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $record->priority ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                        <div class="flex items-center justify-end gap-2">
                                            <a href="{{ route('domain.dns.edit', [$domain->domain_id, $record->id]) }}"
                                               class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800 transition-colors">
                                                <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                                Edit
                                            </a>
                                            <form method="POST" action="{{ route('domain.dns.delete', [$domain->domain_id, $record->id]) }}"
                                                  onsubmit="return confirm('Delete this DNS record?')" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                   class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-700/10 transition-colors">
                                                    <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                                    Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty-state icon="dns" title="No DNS records" message="Get started by adding a new DNS record.">
                    <x-slot name="action">
                        <x-primary-button tag="a" href="{{ route('domain.dns.new', $domain->domain_id) }}">
                            <x-icon icon="plus" class="-ml-1 mr-1.5 h-4 w-4" />
                            Add DNS Record
                        </x-primary-button>
                    </x-slot>
                </x-empty-state>
            @endif
        </div>
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Recent DNS changes</h2>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Undo the last change on a record. Older changes cannot be rolled back.</p>
        </div>

        @if ($recentDnsChanges->count() > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                    <thead class="bg-zinc-50 dark:bg-zinc-900">
                        <tr>
                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">When</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Record</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Change</th>
                            <th class="px-5 py-3 text-right text-xs font-semibold uppercase text-zinc-500 dark:text-zinc-400">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($recentDnsChanges as $change)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition-colors">
                                <td class="whitespace-nowrap px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $change->created_at?->diffForHumans() }}</td>
                                <td class="px-5 py-3.5 font-mono text-sm text-zinc-900 dark:text-white">
                                    {{ ($change->after ?? $change->before)['zone'] ?? '-' }}
                                    <span class="text-zinc-500 dark:text-zinc-400">{{ ($change->after ?? $change->before)['type'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-sm text-zinc-500 dark:text-zinc-400">
                                    @if ($change->action === 'update')
                                        {{ ($change->before)['value'] ?? '-' }} to {{ ($change->after)['value'] ?? '-' }}
                                    @elseif ($change->action === 'rollback')
                                        Rolled back
                                    @elseif ($change->action === 'create')
                                        Created
                                    @elseif ($change->action === 'delete')
                                        Deleted
                                    @else
                                        {{ ucfirst($change->action) }}
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                    @if ($change->can_rollback)
                                        <form method="POST" action="{{ route('domain.dns.changes.rollback', [$domain->domain_id, $change->id]) }}"
                                              onsubmit="return confirm('Roll back this DNS change?')" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="rounded-lg px-3 py-1.5 text-xs font-semibold text-blue-600 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-700/10 transition-colors">
                                                Roll back
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="p-5 text-sm text-zinc-500 dark:text-zinc-400">No DNS changes recorded yet.</p>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (window.lucide) lucide.createIcons();
    });
</script>
@endpush
