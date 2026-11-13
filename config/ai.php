<?php

return [
    // 'template' (no external calls) or 'gemini'
    'provider' => env('AI_PROVIDER', 'template'),
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'), // verify current model name before use
        'timeout' => (int) env('AI_TIMEOUT', 15),
        'retries' => 1,
    ],
    // Plan §9: only public catalog wording + published offer fields are ever sent.
    // Costs, customer details and sales records are never included in prompts.
];
