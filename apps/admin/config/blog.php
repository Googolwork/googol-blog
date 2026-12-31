<?php
return [
    'version_file' => is_file('/etc/googol-version') ? '/etc/googol-version' : base_path('../../VERSION'),
    'last_backup' => storage_path('app/last-backup'),
    'upgrade_hold' => storage_path('app/upgrade-hold'),
    'gate' => env('BLOG_GATE_DIR'),
    'exchange' => env('BLOG_EXCHANGE', storage_path('app/exchange')),
    'setup_token_file' => env('BLOG_SETUP_TOKEN_FILE', storage_path('app/setup-token')),
];
