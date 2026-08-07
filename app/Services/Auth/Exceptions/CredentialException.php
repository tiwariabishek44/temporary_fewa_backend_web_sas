<?php

namespace App\Services\Auth\Exceptions;

use RuntimeException;

/**
 * Thrown by ApiCredentialAuthenticator when an identifier/password pair cannot
 * be authenticated. Carries the API error code + HTTP status so each API
 * VERSION can render its own response envelope from one shared decision.
 *
 * Mirrors the OtpException pattern already used in this namespace.
 */
class CredentialException extends RuntimeException
{
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $status,
    ) {
        parent::__construct($message, $status);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * A null user OR a null stored password (e.g. Google-only accounts) OR a
     * mismatched hash all yield the SAME generic failure so we never leak which
     * identifier exists or how the account was created.
     */
    public static function invalidCredentials(): self
    {
        return new self('INVALID_CREDENTIALS', __('Invalid credentials.'), 401);
    }

    public static function accountInactive(): self
    {
        return new self('ACCOUNT_INACTIVE', __('Your account is inactive.'), 403);
    }
}
