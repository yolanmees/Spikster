<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshot Retention (dry run)</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

    <p class="mb-2">Keep newest {{ $keep }} snapshots. Would remove {{ count($toRemove) }}.</p>

    <ul class="mb-4">
        @foreach ($toRemove as $snapshot)
            <li>#{{ $snapshot['id'] }} {{ $snapshot['created_at'] }}</li>
        @endforeach
    </ul>

    <label class="flex items-center gap-2 mb-2">
        <input type="checkbox" wire:model="confirm" />
        <span>Confirm deletion</span>
    </label>

    <button type="button" wire:click="delete" class="px-3 py-1 rounded bg-red-600 text-white">
        Delete listed snapshots
    </button>

    @if ($message)
        <p class="mt-2">{{ $message }}</p>
    @endif
</div>
