<?php

namespace App\Support\Sms\Exceptions;

/**
 * HTTP 403 `scope_denied` — the token lacks the scope for this endpoint.
 * Not retryable.
 */
class ScopeDeniedException extends SmsClientException {}
