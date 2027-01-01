<div>
    <h2 class="text-lg font-semibold mb-4">Manifest Validation</h2>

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
