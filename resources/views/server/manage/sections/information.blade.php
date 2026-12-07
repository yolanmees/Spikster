<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    {{-- Server details --}}
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                </svg>
                Server Information
            </div>
        </x-slot>
        <livewire:server.server-information :server_id="$server_id" />
    </x-card>

    {{-- System services --}}
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                </svg>
                System Services
            </div>
        </x-slot>
        <livewire:server.system-services :server_id="$server_id" />
    </x-card>

    {{-- Remote desktop --}}
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                </svg>
                Remote Desktop
            </div>
        </x-slot>
        <livewire:server.rdp-manager :server_id="$server_id" />
    </x-card>

    {{-- Replication --}}
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0 2.21 3.582 4 8 4m8 0c0 2.21-3.582 4-8 4" />
                </svg>
                Replication Status
            </div>
        </x-slot>
        <livewire:server.replication-status />
    </x-card>

    {{-- Failover watch --}}
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v6h6M20 20v-6h-6M5.5 9a7 7 0 0111.9-2.4L20 9M4 15l2.6 2.4A7 7 0 0018.5 15" />
                </svg>
                Failover Watch
            </div>
        </x-slot>
        <livewire:server.failover-status />
    </x-card>

    {{-- Logs --}}
    <x-site-management-card
        title="Server Logs"
        subtitle="Diagnostics"
        description="Access and review system, error and access logs for debugging and monitoring."
        status="Available"
        statusClass="bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"
        :href="route('logs.index', ['server_id' => $server_id])"
        buttonLabel="Open Logs"
    >
        <x-slot name="icon">
            <svg class="h-4 w-4 text-zinc-700 dark:text-zinc-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
        </x-slot>
    </x-site-management-card>

    {{-- Packages --}}
    <x-site-management-card
        title="Installed Packages"
        subtitle="Software"
        description="View and manage software packages installed on this server."
        status="Info"
        statusClass="bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"
        :href="route('server.packages-installed', ['server_id' => $server_id])"
        buttonLabel="Open Packages"
    >
        <x-slot name="icon">
            <svg class="h-4 w-4 text-zinc-600 dark:text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
            </svg>
        </x-slot>
    </x-site-management-card>

    {{-- Processes --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2" />
                </svg>
                Processes
            </div>
        </x-slot>
        <livewire:server.process-manager :server_id="$server_id" />
    </x-card>

    {{-- Disks --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
                Disks and mounts
            </div>
        </x-slot>
        <livewire:server.disk-manager :server_id="$server_id" />
        <div class="mt-4 border-t border-zinc-100 pt-4 dark:border-zinc-800">
            <livewire:server.mount-manager :server_id="$server_id" />
        </div>
    </x-card>

    {{-- Security updates --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.93 8h13.86c1.1 0 1.96-.99 1.78-2.08L18.7 5.4A2 2 0 0016.78 3.8H7.22a2 2 0 00-1.92 1.6L3.36 18.92C3.18 20.01 4.04 21 5.14 21z" />
                </svg>
                Security updates
            </div>
        </x-slot>
        <livewire:server.security-updates :server_id="$server_id" />
    </x-card>

    {{-- Uptime --}}
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 text-purple-700 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Uptime
            </div>
        </x-slot>
        <livewire:server.uptime :server_id="$server_id" />
    </x-card>
</div>
