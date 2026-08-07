<?php

namespace App\Services\Auth\Exceptions;

use RuntimeException;

/**
 * Thrown by RefreshTokenService::rotate() for every non-success outcome. The
 * refresh controller catches it and maps errorCode()/status() straight onto the
 * API envelope, mirroring the OtpException pattern.
 *
 * All the "token is not usable" cases share a 401 so a caller cannot use the
 * status code to distinguish an unknown token from a revoked/expired one; the
 * distinct `code` is for the mobile client's own routing (silent re-auth vs.
 * forced logout), not a security oracle.
 */
class RefreshTokenException extends RuntimeException
{
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $status = 401,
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

    /** Unknown or already-revoked refresh token. */
    public static function invalid(): self
    {
        return new self('INVALID_REFRESH_TOKEN', __('The refresh token is invalid.'), 401);
    }

    /**
     * A BENIGN duplicate: this token was consumed and its successor has already
     * rotated too, so the stored grace pair is stale and cannot be replayed.
     *
     * Distinct from INVALID_REFRESH_TOKEN on purpose. The client that sent this
     * is a late/retried duplicate whose CURRENT session is perfectly healthy —
     * if it reacted to the generic "unknown / revoked" code it would wipe its
     * tokens and force a needless re-login. This code means: ignore this
     * response, keep the tokens you have.
     */
    public static function superseded(): self
    {
        return new self('REFRESH_TOKEN_SUPERSEDED', __('This refresh token has already been replaced.'), 401);
    }

    /**
     * Transient database contention (deadlock / lock-wait) that survived the
     * retries. 503, NOT 401: the refresh token is still perfectly valid, so a
     * client must retry rather than treat this as an auth failure and log out.
     */
    public static function temporarilyUnavailable(): self
    {
        return new self('REFRESH_TEMPORARILY_UNAVAILABLE', __('Could not refresh right now. Please retry.'), 503);
    }

    /** A consumed token replayed AFTER the grace window — the whole family is revoked. */
    public static function reused(): self
    {
        return new self('REFRESH_TOKEN_REUSED', __('The refresh token was reused; the session has been revoked.'), 401);
    }

    /** The token is past its own sliding expiry. */
    public static function expired(): self
    {
        return new self('REFRESH_TOKEN_EXPIRED', __('The refresh token has expired.'), 401);
    }

    /** The token is still valid but its family hit the absolute cap. */
    public static function sessionExpired(): self
    {
        return new self('SESSION_EXPIRED', __('Your session has expired. Please sign in again.'), 401);
    }

    /** The owning account is deactivated. */
    public static function accountInactive(): self
    {
        return new self('ACCOUNT_INACTIVE', __('Your account is inactive.'), 403);
    }
}
