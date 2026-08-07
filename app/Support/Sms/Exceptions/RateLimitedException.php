<?php

namespace App\Support\Sms\Exceptions;

use Throwable;

/**
 * HTTP 429 `rate_limited` — back off and honor {@see retryAfter()} (seconds).
 * Not auto-retried by the client; the caller decides when to re-attempt.
 */
class RateLimitedException extends SmsClientException
{
    public function __construct(
        string $message = '',
        private readonly ?int $retryAfter = null,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Seconds to wait before retrying, from the `Retry-After` header.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
