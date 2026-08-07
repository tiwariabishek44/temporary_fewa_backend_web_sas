<?php

namespace App\Support\Sms\Exceptions;

/**
 * HTTP 403 `ip_not_allowed` — the source IP is not in the token allowlist.
 * Not retryable.
 */
class IpNotAllowedException extends SmsClientException {}
