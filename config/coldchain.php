<?php

return [
    // Reject readings whose timestamp is more than this many minutes in the
    // future (clock-skew / spoofing guard).
    'future_tolerance_minutes' => 5,

    // Per-minute rate limit for the reading ingestion endpoint, keyed by the
    // sensor API key.
    'readings_rate_limit' => env('READINGS_RATE_LIMIT', 600),

    'webhooks' => [
        // Queue name used for webhook delivery jobs. Kept separate from reading
        // processing so a slow endpoint never blocks ingestion, and so webhook
        // workers can be scaled independently.
        'queue' => env('WEBHOOK_QUEUE', 'webhooks'),

        // HTTP timeout per delivery attempt (seconds).
        'timeout' => 5,

        // Total attempts (1 initial + retries). >= 6 satisfies "retry at least
        // 5 times".
        'max_attempts' => 6,

        // Exponential backoff schedule in seconds between attempts.
        'backoff' => [60, 300, 900, 1800, 3600],

        // SSRF protection: webhook URLs resolving to localhost / private /
        // reserved IP ranges are rejected, UNLESS explicitly allowed (local dev
        // only, e.g. to reach a mock receiver on localhost).
        'allow_private_urls' => (bool) env('WEBHOOK_ALLOW_PRIVATE_URLS', false),
    ],
];
