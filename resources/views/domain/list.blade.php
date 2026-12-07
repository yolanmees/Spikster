@extends('layouts.app')

@section('title')
    Domains & DNS
@endsection

@section('content')
    <div class="space-y-6">
        <x-page-header title="Domains & DNS">
            <x-slot name="description">
                Manage all domains and their DNS records across your servers
            </x-slot>
            <x-slot name="actions">
                <a href="{{ route('domain.create') }}"
                   class="inline-flex items-center justify-center gap-2 rounded-lg bg-zinc-950 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-200 transition-colors">
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add Domain
                </a>
            </x-slot>
        </x-page-header>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Total domains</p>
                        <p class="mt-2 text-2xl font-semibold">{{ $stats['total'] }}</p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="globe-2" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Primary domains</p>
                        <p class="mt-2 text-2xl font-semibold">{{ $stats['primary'] }}</p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="star" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Aliases</p>
                        <p class="mt-2 text-2xl font-semibold">{{ $stats['aliases'] }}</p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="copy" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">DNS records</p>
                        <p class="mt-2 text-2xl font-semibold">{{ $stats['total_dns_records'] }}</p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-purple-100 text-purple-700 dark:bg-purple-700/15 dark:text-purple-300">
                        <i data-lucide="network" class="h-5 w-5"></i>
                    </span>
                </div>
            </div>
        </div>

        {{-- Domain availability check --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Check a domain name</h2>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">See if a name is free before you add it. Uses the public RDAP directory.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('domain.availability.check') }}" class="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                @csrf
                <div class="flex-1">
                    <label for="availability-domain" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Domain name</label>
                    <input type="text" id="availability-domain" name="domain" value="{{ old('domain') }}"
                           placeholder="example.com"
                           class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('domain')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-primary-button type="submit">Check availability</x-primary-button>
            </form>

            @if ($availability = session('availability'))
                <div class="flex flex-col gap-2 border-t border-zinc-200 p-5 dark:border-zinc-800 sm:flex-row sm:items-center">
                    <span class="font-medium text-zinc-900 dark:text-white">{{ $availability['domain'] }}</span>
                    @if ($availability['status'] === \App\Services\DomainAvailabilityService::AVAILABLE)
                        <span class="inline-flex items-center self-start rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-700/15 dark:text-emerald-300">Looks free</span>
                    @elseif ($availability['status'] === \App\Services\DomainAvailabilityService::REGISTERED)
                        <span class="inline-flex items-center self-start rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-700/15 dark:text-amber-300">Registered</span>
                    @else
                        <span class="inline-flex items-center self-start rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-700/15 dark:text-zinc-300">Unknown</span>
                    @endif
                    <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $availability['message'] }}</span>
                </div>
            @endif
        </div>

        {{-- Registrar orders --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-2 border-b border-zinc-200 p-5 dark:border-zinc-800">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Register or transfer a domain</h2>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Orders are placed at a registrar and can create an invoice. Check the confirm box only when you are sure.</p>
            </div>

            @error('registrar')
                <p class="px-5 pt-4 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror

            @if ($result = session('registrar_result'))
                <div class="px-5 pt-4 text-sm text-emerald-700 dark:text-emerald-300">
                    {{ $result['message'] }}
                </div>
            @endif

            @if ($registrars === [])
                <p class="p-5 text-sm text-zinc-500 dark:text-zinc-400">No registrar is configured. Add API credentials in the environment file to place orders.</p>
            @else
                <div class="grid gap-6 p-5 lg:grid-cols-2">
                    <form method="POST" action="{{ route('domain.registrar.register') }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="register-domain" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Domain name</label>
                            <input type="text" id="register-domain" name="domain" value="{{ old('domain') }}" placeholder="example.nl"
                                   class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        </div>
                        <div>
                            <label for="register-provider" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Registrar</label>
                            <select id="register-provider" name="provider"
                                    class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                @foreach ($registrars as $registrar)
                                    <option value="{{ $registrar['name'] }}" @selected(old('provider', $registrars[0]['name']) === $registrar['name'])>
                                        {{ $registrar['name'] }}{{ $registrar['configured'] ? '' : ' (no credentials)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="register-nameservers" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Nameservers, comma separated</label>
                            <input type="text" id="register-nameservers" name="nameservers" value="{{ old('nameservers') }}" placeholder="ns1.example.com, ns2.example.com"
                                   class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        </div>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="confirm" value="1" class="rounded border-zinc-300 dark:border-zinc-700">
                            Confirm this paid order
                        </label>
                        <x-primary-button type="submit">Register domain</x-primary-button>
                    </form>

                    <form method="POST" action="{{ route('domain.registrar.transfer') }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="transfer-domain" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Domain name</label>
                            <input type="text" id="transfer-domain" name="domain" value="{{ old('domain') }}" placeholder="example.nl"
                                   class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        </div>
                        <div>
                            <label for="transfer-code" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Transfer code</label>
                            <input type="text" id="transfer-code" name="auth_code" value="{{ old('auth_code') }}"
                                   class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        </div>
                        <div>
                            <label for="transfer-provider" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300">Registrar</label>
                            <select id="transfer-provider" name="provider"
                                    class="mt-1 block w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                @foreach ($registrars as $registrar)
                                    <option value="{{ $registrar['name'] }}" @selected(old('provider', $registrars[0]['name']) === $registrar['name'])>
                                        {{ $registrar['name'] }}{{ $registrar['configured'] ? '' : ' (no credentials)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                            <input type="checkbox" name="confirm" value="1" class="rounded border-zinc-300 dark:border-zinc-700">
                            Confirm this paid order
                        </label>
                        <x-primary-button type="submit">Start transfer</x-primary-button>
                    </form>
                </div>
            @endif
        </div>

        @livewire('domain.domain-table')
    </div>
@endsection
