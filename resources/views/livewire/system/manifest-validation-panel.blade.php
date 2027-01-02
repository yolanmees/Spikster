<div>
    <h2 class="text-lg font-semibold mb-4">Manifest Validation</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

    <p class="mb-2">Total: {{ $total }}, valid: {{ $valid }}, invalid: {{ $invalid }}</p>

    <ul>
        @foreach ($results as $result)
            <li>
                {{ $result['file'] }}: {{ $result['status'] }}
                @if (! empty($result['errors']))
                    - {{ implode('; ', $result['errors']) }}
                @endif
            </li>
        @endforeach
    </ul>
</div>
