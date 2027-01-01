<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshot Diff</h2>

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
