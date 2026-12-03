<?php

return [
    // Where project registry files live. One YAML file per project.
    'registry' => env('MUSTER_REGISTRY', base_path('projects')),

    'port' => (int) env('MUSTER_PORT', 18420),

    // Hosts Muster answers to. Anything else gets a 403, which blocks
    // DNS-rebinding pages from reading local data through the browser.
    'allowed_hosts' => ['localhost', '127.0.0.1', '[::1]', '::1'],

    // Optional integrations, comma separated: google, career-ops, proxmox. See README "Plugins".
    'plugins' => array_values(array_filter(array_map('trim', explode(',', (string) env('MUSTER_PLUGINS', ''))))),

    // Defaults to the system time zone (/etc/localtime), else UTC.
    'timezone' => env('MUSTER_TIMEZONE') ?: (preg_match('#zoneinfo/(.+)$#', (string) @readlink('/etc/localtime'), $tz) ? $tz[1] : 'UTC'),

    // Every change Muster makes to a project file, one JSON line each.
    'task_log' => storage_path('app/private/task-log.jsonl'),

    // Node for running project CLIs (career-ops set-status, checklist `after:`).
    // A systemd service doesn't see nvm/fnm, so pin the binary if you use one.
    'node' => env('NODE_BINARY', 'node'),

    // Accent colors a project may pick with `color:`. Dark-mode steps of the
    // validated categorical palette, in fixed order.
    'colors' => [
        'blue' => '#338ced',
        'orange' => '#e76624',
        'aqua' => '#00a888',
        'yellow' => '#d28e05',
        'magenta' => '#e24d8b',
        'green' => '#0aac23',
        'violet' => '#9887ef',
        'red' => '#eb6263',
    ],

    'ntfy' => [
        'server' => rtrim(env('NTFY_SERVER', 'https://ntfy.sh'), '/'),
        'topic' => env('NTFY_TOPIC'),
        // Push alerts (service down, Proxmox problems, new interview or rejection mail).
        'alerts' => (bool) env('MUSTER_ALERTS', true),
        // Morning digest time in MUSTER_TIMEZONE, "HH:MM". Empty turns it off.
        'digest_at' => env('MUSTER_DIGEST_AT', '07:30'),
        // A service must fail this many checks in a row (5 minutes apart) before it alerts.
        'down_after' => (int) env('MUSTER_DOWN_AFTER', 2),
        'state_file' => storage_path('app/private/alert-state.json'),
    ],

    'google' => [
        // A Google OAuth "Desktop app" client JSON (the {"installed": {...}} shape).
        'client_file' => env('GOOGLE_CLIENT_FILE') ?: storage_path('app/private/google-client.json'),
        'token_file' => storage_path('app/private/google-token.enc'),
        'scopes' => [
            'openid',
            'email',
            'https://www.googleapis.com/auth/calendar.readonly',
            'https://www.googleapis.com/auth/gmail.readonly',
        ],
        'cache_minutes' => (int) env('GOOGLE_CACHE_MINUTES', 10),
    ],
];
