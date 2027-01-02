<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshot Diff</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

    @if ($olderId === null || $newerId === null)
        <p>Need at least two snapshots to compare.</p>
    @else
        <p>Comparing snapshot #{{ $olderId }} to #{{ $newerId }}</p>

        <ul>
            @foreach ($diffs as $diff)
                <li>{{ $diff['field'] }}: {{ $diff['older'] }} -> {{ $diff['newer'] }}</li>
            @endforeach
        </ul>
    @endif
</div>
