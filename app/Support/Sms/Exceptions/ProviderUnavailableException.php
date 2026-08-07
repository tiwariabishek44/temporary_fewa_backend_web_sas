<?php

namespace App\Support\Sms\Exceptions;

/**
 * HTTP 5xx / connection timeout — the upstream gateway is unavailable.
 * The client auto-retries idempotent requests before surfacing this.
 */
class ProviderUnavailableException extends SmsClientException {}
