<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Auth\Exceptions\CredentialException;
use Illuminate\Support\Facades\Hash;

/**
 * THE single source of truth for API password authentication.
 *
 * Both /api/v1/auth/login and /api/v2/auth/login authenticate through this
 * service; they differ ONLY in the response envelope they render (v1 returns a
 * flat `token`, v2 returns an access+refresh pair). Extracted from
 * Api\V1\Auth\LoginController so adding v2 could not fork the credential rules
 * — a fork is exactly how one version silently keeps accepting a credential the
 * other has started rejecting.
 *
 * Behaviour is byte-for-byte the v1 logic it replaced (same checks, same order,
 * same error codes/messages/statuses); the unmodified v1 auth tests are the
 * proof of that.
 */
class ApiCredentialAuthenticator
{
    public function __construct(
        private readonly LoginIdentifierResolver $identifierResolver,
    ) {}

    /**
     * Resolve an identifier that may be a PHONE or an EMAIL, regardless of the
     * tenant's selected login mode (the mode only drives the app UI). The
     * resolver prefers the new `identifier` field and falls back to the legacy
     * `email` field, so old app builds keep working. Email-only users (phone
     * NULL) still sign in even when the tenant is in a phone mode — no lockout.
     *
     * @throws CredentialException on bad credentials (401) or an inactive account (403)
     */
    public function authenticate(string $identifier, string $password): User
    {
        /** @var User|null $user */
        $user = $this->identifierResolver->resolve($identifier);

        if (! $user || is_null($user->password) || ! Hash::check($password, $user->password)) {
            throw CredentialException::invalidCredentials();
        }

        if (! $user->is_active) {
            throw CredentialException::accountInactive();
        }

        return $user;
    }
}
