<?php

return [
    'enabled' => env('OPENAI_ENABLED', false),
    'api_key' => env('OPENAI_API_KEY', ''),
    'model' => env('OPENAI_MODEL', 'gpt-5.4-mini'),
    'daily_request_limit' => (int) env('OPENAI_DAILY_REQUEST_LIMIT', 100),
    'max_output_tokens' => (int) env('OPENAI_MAX_OUTPUT_TOKENS', 650),
    'timeout_seconds' => (int) env('OPENAI_TIMEOUT_SECONDS', 12),
];
