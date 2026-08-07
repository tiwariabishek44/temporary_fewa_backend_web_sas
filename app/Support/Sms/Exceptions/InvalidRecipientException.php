<?php

namespace App\Support\Sms\Exceptions;

/**
 * HTTP 422 `invalid_request` / `invalid_recipient` — schema or recipient
 * validation failed. Also raised client-side when no valid recipient remains.
 * Not retryable.
 */
class InvalidRecipientException extends SmsClientException {}
