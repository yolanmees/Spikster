<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshots</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

    <ul>
        @foreach ($snapshots as $snapshot)
            <li>#{{ $snapshot['id'] }} {{ $snapshot['created_at'] }} ({{ count($snapshot['payload']) }} fields)</li>
        @endforeach
    </ul>
</div>
