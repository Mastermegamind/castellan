<?php

return [
    'contabo' => [
        'client_id'     => env('CONTABO_CLIENT_ID'),
        'client_secret' => env('CONTABO_CLIENT_SECRET'),
        'user'          => env('CONTABO_API_USER'),
        'password'      => env('CONTABO_API_PASSWORD'),
        // Contabo moved to a new customer control panel; keep the portal URL configurable.
        'portal_url'    => env('CONTABO_PORTAL_URL', 'https://my.contabo.com'),
    ],

    'cloudflare' => [
        'email'      => env('CLOUDFLARE_EMAIL'),
        'api_key'    => env('CLOUDFLARE_API_KEY'),
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id'   => env('TELEGRAM_CHAT_ID'),
    ],

    // Uptime Kuma 3.x has no /metrics endpoint, so we read its SQLite over SSH.
    'kuma' => [
        'ssh'       => env('KUMA_SSH'),            // e.g. root@203.0.113.10
        'container' => env('KUMA_CONTAINER', 'uptime-kuma'),
        'db'        => env('KUMA_DB', '/app/data/kuma.db'),
    ],

    // Boxes managed over SSH. Define as a JSON array in the OPS_BOXES env var, e.g.
    // OPS_BOXES='[{"key":"web1","name":"web1","ssh":"root@203.0.113.10","kind":"virtualmin","contabo_id":123}]'
    'boxes' => json_decode((string) env('OPS_BOXES', '[]'), true) ?: [],

    'ssh_key' => env('OPS_SSH_KEY', env('HOME', '/root').'/.ssh/id_ed25519'),
    'known_hosts' => env('OPS_KNOWN_HOSTS'),

    // Coolify instances (API token per box). JSON array:
    // OPS_COOLIFY='[{"key":"megamind","base":"http://127.0.0.1:8000","token":"..."}]'
    'coolify' => json_decode((string) env('OPS_COOLIFY', '[]'), true) ?: [],
];
