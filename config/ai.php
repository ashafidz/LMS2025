<?php

$providersEnv = (string) env('AI_PROVIDERS', 'nvidia,openrouter');
$providerOrder = array_values(array_filter(array_map('trim', explode(',', $providersEnv)), fn (string $v) => $v !== ''));

return [
    'providers_order' => $providerOrder,
    'timeout' => (int) env('AI_TIMEOUT', 40),
    'temperature' => (float) env('AI_TEMPERATURE', 0),

    'providers' => [
        'nvidia' => [
            'base_url' => rtrim((string) env('AI_NVIDIA_BASE_URL', 'https://integrate.api.nvidia.com/v1'), '/'),
            'api_key' => env('AI_NVIDIA_API_KEY'),
            'model' => (string) env('AI_NVIDIA_MODEL', 'nvidia/nemotron-3.5-super-vl-120b-a12b'),
            'rpm' => (int) env('AI_NVIDIA_RPM', 40),
            'supports_json_format' => (bool) env('AI_NVIDIA_JSON_FORMAT', true),
            'disable_thinking' => (bool) env('AI_NVIDIA_DISABLE_THINKING', true),
        ],
        'openrouter' => [
            'base_url' => rtrim((string) env('AI_OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'), '/'),
            'api_key' => env('AI_OPENROUTER_API_KEY'),
            'model' => (string) env('AI_OPENROUTER_MODEL', 'nvidia/nemotron-3-ultra-550b-a55b:free'),
            'rpm' => (int) env('AI_OPENROUTER_RPM', 20),
            'supports_json_format' => (bool) env('AI_OPENROUTER_JSON_FORMAT', true),
            'disable_thinking' => (bool) env('AI_OPENROUTER_DISABLE_THINKING', false),
        ],
    ],
];
