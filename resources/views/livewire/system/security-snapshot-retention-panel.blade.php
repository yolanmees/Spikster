<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshot Retention (dry run)</h2>

    <p class="mb-2">Keep newest {{ $keep }} snapshots. Would remove {{ count($toRemove) }}.</p>

    <ul>
        @foreach ($toRemove as $snapshot)
            <li>#{{ $snapshot['id'] }} {{ $snapshot['created_at'] }}</li>
        @endforeach
    </ul>
</div>
