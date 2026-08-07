<?php

namespace App\Support\Sms\Exceptions;

/**
 * HTTP 402 `insufficient_funds` — the wallet is too low to cover the send.
 * Not retryable; prompt the tenant to submit a top-up.
 */
class InsufficientFundsException extends SmsClientException {}
