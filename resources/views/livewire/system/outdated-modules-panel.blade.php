<div>
    <h2 class="text-lg font-semibold mb-4">Outdated Modules</h2>

    <ul>
        @foreach ($modules as $module)
            <li>{{ $module['module'] }} ({{ $module['alias'] }}): {{ $module['installed'] }} -> {{ $module['latest'] }} ({{ $module['status'] }})</li>
        @endforeach
    </ul>
</div>
