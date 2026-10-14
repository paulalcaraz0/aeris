<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai' => [
        'model' => env('AI_MODEL_NAME', 'yolov8n.pt'),
        'mode' => env('AI_PROCESSOR_MODE', 'demo'),
        'url' => env('AI_PROCESSOR_URL', 'http://127.0.0.1:9100/analyze'),
        'python' => env('AI_PROCESSOR_PYTHON', 'python'),
        'python_args' => env('AI_PROCESSOR_PYTHON_ARGS', ''),
        'script' => env('AI_PROCESSOR_SCRIPT', '../scripts/analyze_video.py'),
        'timeout' => (int) env('AI_PROCESSOR_TIMEOUT', 1800),
        'max_job_age' => (int) env('AI_PROCESSOR_MAX_JOB_AGE', 10800),
    ],

];
