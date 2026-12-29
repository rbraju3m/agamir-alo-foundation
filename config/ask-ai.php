<?php

return [
    // The help program on Cloudflare (workers/ask-ai). Without both of these, "Ask AI" is off and nobody sees it.
    'url' => rtrim((string) env('ASK_AI_URL', ''), '/'),
    'token' => (string) env('ASK_AI_TOKEN', ''),

    // For everyone together. Cloudflare answers about 65 a day for free, and counts from 6 in the morning in Dhaka.
    'daily_questions' => (int) env('ASK_AI_DAILY_QUESTIONS', 60),

    // Seconds to wait for an answer.
    'timeout' => 30,
];
