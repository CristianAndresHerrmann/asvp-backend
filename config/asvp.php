<?php

return [
    'fixture_base_url' => env('ASVP_FIXTURE_BASE_URL', 'http://fixture:8090'),
    'fixture_version' => env('ASVP_FIXTURE_VERSION', '1.0.0'),
    'fixture_data_version' => env('ASVP_FIXTURE_DATA_VERSION', '2026.12.10-smoke'),
    'evidence_disk' => env('ASVP_EVIDENCE_DISK', 'evidence'),
    'vite_hot_file' => env('VITE_HOT_FILE', storage_path('framework/vite/hot')),
    'vite_build_directory' => env('VITE_BUILD_DIRECTORY', 'build'),
];
