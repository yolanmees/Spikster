<div>
    <h2 class="text-lg font-semibold mb-4">Security Snapshots</h2>

    <ul>
        @foreach ($snapshots as $snapshot)
            <li>#{{ $snapshot['id'] }} {{ $snapshot['created_at'] }} ({{ count($snapshot['payload']) }} fields)</li>
        @endforeach
    </ul>
</div>
