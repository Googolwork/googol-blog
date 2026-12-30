<?php

return [
    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:512000'],
        'middleware' => ['throttle:30,1', 'auth'],
        'max_upload_time' => 30,
    ],
];
