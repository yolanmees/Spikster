<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshot Trend</h2>

    <div class="mb-4 flex items-center gap-2">
        <select wire:model="format" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm">
            <option value="json">JSON</option>
            <option value="csv">CSV</option>
        </select>
        <button type="button" wire:click="export" class="px-3 py-1 rounded bg-blue-600 text-white">
            Download
        </button>
    </div>

    @if (empty($trends))
        <p>Need at least two snapshots to show a trend.</p>
    @else
        @foreach ($trends as $trend)
            <h3 class="font-medium mt-4 mb-1">Snapshot #{{ $trend['older_id'] }} -> #{{ $trend['newer_id'] }}</h3>
            <ul class="mb-4">
                @foreach ($trend['diffs'] as $diff)
                    <li>{{ $diff['field'] }}: {{ $diff['older'] }} -> {{ $diff['newer'] }} ({{ $diff['diff'] === null ? '-' : $diff['diff'] }})</li>
                @endforeach
            </ul>
        @endforeach
    @endif
</div>
