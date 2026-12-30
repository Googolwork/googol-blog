<?php
return [
    'gate' => env('BLOG_GATE_DIR'),
    'exchange' => env('BLOG_EXCHANGE', storage_path('app/exchange')),
    'setup_token_file' => env('BLOG_SETUP_TOKEN_FILE', storage_path('app/setup-token')),
];
