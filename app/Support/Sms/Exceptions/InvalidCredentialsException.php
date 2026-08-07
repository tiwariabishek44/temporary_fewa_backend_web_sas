<?php

namespace App\Support\Sms\Exceptions;

/**
 * HTTP 401 `invalid_credentials` — missing, bad, or revoked bearer token.
 * Not retryable.
 */
class InvalidCredentialsException extends SmsClientException {}
