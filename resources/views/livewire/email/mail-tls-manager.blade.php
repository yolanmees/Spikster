<div>
    <x-flash-messages />

    <x-section-header title="Mail certificate" subtitle="Use the site certificate for webmail, IMAP, SMTP, CalDAV and CardDAV on {{ $site->domain }}">
        <x-slot name="actions">
            @can('installRoundcube', $site)
                <x-primary-button wire:click="applyCertificate" wire:loading.attr="disabled" wire:target="applyCertificate">
                    {{ $isApplying ? 'Queueing...' : 'Apply site certificate to mail' }}
                </x-primary-button>
            @endcan
        </x-slot>
    </x-section-header>

    @if ($message !== '')
        <x-alert :type="$error ? 'error' : 'success'">
            {{ $message }}
        </x-alert>
    @endif

    <div class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">Certificate</div>
            <div class="text-zinc-500 dark:text-zinc-400">
                @if ($status['certificate_available'] ?? false)
                    {{ $status['is_expired'] ? 'Expired' : 'Valid for '.$status['days_remaining'].' more days' }}
                @else
                    No certificate found for {{ $status['domain'] ?? $site->domain }}
                @endif
            </div>
        </div>
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">Webmail</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $status['webmail_url'] ?? '' }}</code>
        </div>
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">CalDAV discovery</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $status['dav']['caldav_url'] ?? '' }}</code>
        </div>
        <div>
            <div class="font-medium text-zinc-700 dark:text-zinc-200">CardDAV discovery</div>
            <code class="block break-all text-zinc-500 dark:text-zinc-400">{{ $status['dav']['carddav_url'] ?? '' }}</code>
        </div>
    </div>
</div>
