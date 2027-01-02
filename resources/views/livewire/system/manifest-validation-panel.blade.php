<div>
    <h2 class="text-lg font-semibold mb-4">Manifest Validation</h2>

    <div class="mb-4 flex items-center gap-2">
        <select wire:model="format" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm">
            <option value="json">JSON</option>
            <option value="csv">CSV</option>
        </select>
        <button type="button" wire:click="export" class="px-3 py-1 rounded bg-blue-600 text-white">
            Download
        </button>
    </div>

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
