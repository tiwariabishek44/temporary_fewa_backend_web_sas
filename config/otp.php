<?php

return [
    'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    'send_limit' => (int) env('OTP_SEND_LIMIT', 5),
    'send_decay' => (int) env('OTP_SEND_DECAY', 3600),
];
