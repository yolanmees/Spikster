<?php

return [
    'url' => env('SPIKSTER_STORE_URL', 'https://store.spikster.com'),
    'timeout' => 10,
    'cache_ttl' => 86400,
    'public_key' => env('SPIKSTER_STORE_PUBLIC_KEY', ''),
    'key_id' => env('SPIKSTER_STORE_KEY_ID', 'store-2026-12'),
    'panel_version' => env('SPIKSTER_PANEL_VERSION', '2.0.0'),
];
