<?php

return [
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', env('TRUSTED_PROXIES', ''))))),
    'upload_max_kb' => (int) env('VIDEO_UPLOAD_MAX_KB', 512000),
    'storage_quota_mb' => (int) env('VIDEO_STORAGE_QUOTA_MB', 2048),
    'active_analyses_per_user' => (int) env('VIDEO_ACTIVE_ANALYSES_PER_USER', 2),
    'token_minutes' => (int) env('API_TOKEN_MINUTES', 1440),
    'remember_token_minutes' => (int) env('API_REMEMBER_TOKEN_MINUTES', 43200),
];
