<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ config('cipi.name') }} Status</title>
    <style>
        body { margin: 0; min-height: 100vh; background: #0b1120; color: #e5e7eb; font-family: ui-sans-serif, system-ui, sans-serif; display: flex; align-items: center; justify-content: center; }
        main { width: 100%; max-width: 32rem; padding: 2rem 1.25rem; }
        h1 { font-size: 1.75rem; margin: 0 0 .25rem; }
        .lead { color: #9ca3af; margin: 0 0 1.5rem; font-size: .875rem; }
        .overall { padding: .875rem 1rem; border-radius: .75rem; font-weight: 600; margin-bottom: 1.25rem; }
        .up { background: #064e3b; color: #d1fae5; }
        .down { background: #7f1d1d; color: #fee2e2; }
        ul { list-style: none; padding: 0; margin: 0 0 1.5rem; }
        li { display: flex; justify-content: space-between; gap: 1rem; padding: .75rem 1rem; background: #111827; border-radius: .5rem; margin-bottom: .5rem; }
        .badge { font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
        .ok { color: #6ee7b7; }
        .bad { color: #fca5a5; }
        .meta { color: #6b7280; font-size: .75rem; margin-top: 1rem; }
        a { color: #93c5fd; font-size: .875rem; }
    </style>
</head>
<body>
    <main>
        <h1>Status</h1>
        <p class="lead">{{ config('cipi.name') }} service health</p>

        <p class="overall {{ $allUp ? 'up' : 'down' }}">
            {{ $allUp ? 'All systems operational' : 'Some systems are down' }}
        </p>

        <ul>
            @foreach ($checks as $name => $check)
                <li>
                    <span>{{ $name }}</span>
                    <span class="badge {{ ($check['status'] ?? 'down') === 'up' ? 'ok' : 'bad' }}">
                        {{ ($check['status'] ?? 'down') === 'up' ? 'Up' : 'Down' }}
                    </span>
                </li>
            @endforeach
        </ul>

        <p class="meta">Panel uptime: {{ $uptime }}</p>
        <p class="meta">Last checked: {{ $checkedAt }}</p>
        <p class="meta">This page refreshes every 60 seconds.</p>
        <a href="/">Home</a>
    </main>
</body>
</html>
