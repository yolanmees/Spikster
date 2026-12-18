@extends('layouts.app')

@section('title', 'App Store')

@section('content')
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-gray-900 dark:text-white">App Store</h2>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
            Browse Spikster packages and modules. Paid packages show their price and licence. Payments come at a later stage.
        </p>
    </div>

    @livewire('module-store')

    <script>
        (function () {
            var key = 'spikster-store-scroll:v1';
            var scheduled = false;

            function save() {
                scheduled = false;
                try {
                    sessionStorage.setItem(key, JSON.stringify({
                        url: window.location.href,
                        x: window.scrollX,
                        y: window.scrollY,
                    }));
                } catch (e) {}
            }

            window.addEventListener('scroll', function () {
                if (!scheduled) {
                    scheduled = true;
                    requestAnimationFrame(save);
                }
            }, { passive: true });

            function restore() {
                try {
                    var saved = JSON.parse(sessionStorage.getItem(key) || 'null');
                    if (saved && saved.url === window.location.href) {
                        window.scrollTo(saved.x || 0, saved.y || 0);
                    }
                } catch (e) {}
            }

            if (document.readyState === 'complete') {
                restore();
            } else {
                window.addEventListener('load', restore);
            }
        })();
    </script>
@endsection
