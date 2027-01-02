<div>
    <h2 class="text-lg font-semibold mb-4">Outdated Modules</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

    <ul>
        @foreach ($modules as $module)
            <li>{{ $module['module'] }} ({{ $module['alias'] }}): {{ $module['installed'] }} -> {{ $module['latest'] }} ({{ $module['status'] }})</li>
        @endforeach
    </ul>
</div>
