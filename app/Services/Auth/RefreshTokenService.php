<?php

namespace App\Services\Auth;

use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\Exceptions\RefreshTokenException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Business logic for the /api/v2 access+refresh token model. Controllers stay
 * thin — every mutation of personal_access_tokens / refresh_tokens goes here.
 *
 * Token shapes:
 *   - ACCESS  : a Sanctum personal access token (opaque), short-lived, minted
 *               with an EXPLICIT expires_at (config('tokens.access_ttl_minutes')).
 *   - REFRESH : an opaque CSPRNG string (Str::random(64)); only its SHA-256 hash
 *               is stored. Sent ONLY in the /api/v2/auth/refresh body.
 *
 * A `family_id` (uuid) spans a login and all of its rotations. Reuse of a
 * consumed refresh token outside the grace window revokes the whole family.
 */
class RefreshTokenService
{
    use DetectsConcurrencyErrors;

    /**
     * Retries for every transaction that takes refresh_tokens row locks.
     *
     * rotate() and revokeFamily() acquire their locks in OPPOSITE orders —
     * rotate locks a row by PRIMARY KEY then inserts a successor (an
     * insert-intention lock in the `family_id` gap), while revokeFamily scans
     * the `family_id` index taking next-key locks. Under MySQL's default
     * REPEATABLE READ that is a genuine deadlock cycle whenever a family has
     * rotated at least once, i.e. the normal case.
     *
     * Laravel retries a transaction ONLY on concurrency errors, so passing
     * attempts converts the deadlock into the correct outcome instead of an
     * unhandled 500. Business exceptions (RefreshTokenException) are not
     * concurrency errors and still propagate on the first attempt.
     *
     * Caveat: when called inside an OUTER transaction (AnonymizeUserAction),
     * Laravel cannot retry a nested transaction and raises DeadlockException,
     * which correctly rolls the whole action back rather than half-applying it.
     */
    private const TRANSACTION_ATTEMPTS = 3;

    /**
     * Memoised `refresh_tokens` existence per (connection, database), so the
     * v1 revocation callers never pay more than one round-trip per tenant per
     * process. See refreshTokensTableExists().
     *
     * @var array<string, bool>
     */
    private static array $tableExistsCache = [];

    public function __construct(
        private readonly LoginActivityRecorder $loginActivityRecorder,
    ) {}

    /**
     * Open a NEW token family for a fresh authentication (login / register /
     * otp-verify / google).
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     */
    public function issue(User $user, Request $request): array
    {
        $now = now();
        $deviceName = $this->deviceName($request);

        [$accessPlain, $accessTokenId] = $this->mintAccessToken($user, $deviceName);

        $refreshPlain = Str::random(64);

        RefreshToken::create([
            'user_id' => $user->id,
            'family_id' => (string) Str::uuid(),
            'token_hash' => $this->hash($refreshPlain),
            'device_name' => $deviceName,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'access_token_id' => $accessTokenId,
            'expires_at' => $now->copy()->addDays($this->refreshTtlDays()),
            'family_expires_at' => $now->copy()->addDays($this->familyTtlDays()),
        ]);

        return $this->payload($accessPlain, $refreshPlain);
    }

    /**
     * Exchange a refresh token for a new pair, rotating the token.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     *
     * @throws RefreshTokenException
     */
    public function rotate(string $refreshPlaintext, Request $request): array
    {
        $now = now();
        $hash = $this->hash($refreshPlaintext);

        $row = RefreshToken::query()->where('token_hash', $hash)->first();

        // Unknown or already-revoked → generic 401.
        if (! $row || $row->revoked_at !== null) {
            throw RefreshTokenException::invalid();
        }

        // Consumed: within grace = idempotent replay; outside = reuse/theft.
        // handleConsumed() applies the SAME validity gates as a fresh rotation
        // before serving a grace replay, so being inside the window is never a
        // way around a deactivated account or an expired family.
        //
        // Guarded like the rotation path: this branch calls revokeFamily(), so
        // leaving it outside the guard let a QueryException escape as an
        // unhandled 500 with the reuse neither logged nor acted on.
        if ($row->consumed_at !== null) {
            return $this->withConcurrencyGuard(fn (): array => $this->handleConsumed($row, $request, $now));
        }

        $user = $this->assertUsable($row, $now);

        return $this->withConcurrencyGuard(fn (): array => $this->rotateLocked($row, $request, $now, $user));
    }

    /**
     * Translate database contention that outlived the retries into a clean 503.
     *
     * NOT a 401: the refresh token is still valid, so a client must retry rather
     * than treat this as an auth failure and wipe a healthy session. Only
     * QueryExceptions that `causedByConcurrencyError()` recognises are converted
     * — every RefreshTokenException verdict (including REFRESH_TOKEN_REUSED)
     * passes straight through, and any other QueryException still surfaces.
     *
     * @param  callable(): array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}  $operation
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     *
     * @throws RefreshTokenException
     */
    private function withConcurrencyGuard(callable $operation): array
    {
        try {
            return $operation();
        } catch (QueryException $exception) {
            if ($this->causedByConcurrencyError($exception)) {
                throw RefreshTokenException::temporarilyUnavailable();
            }

            throw $exception;
        }
    }

    /**
     * The mutating leg of rotate(), isolated so the concurrency handling above
     * reads clearly.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     *
     * @throws RefreshTokenException
     */
    private function rotateLocked(RefreshToken $row, Request $request, Carbon $now, User $user): array
    {
        return DB::transaction(function () use ($row, $request, $now, $user) {
            $locked = RefreshToken::query()->whereKey($row->id)->lockForUpdate()->first();

            // The row can vanish between the two reads (tokens:prune deleting a
            // stale row), which would otherwise be a null-deref 500.
            if ($locked === null) {
                throw RefreshTokenException::invalid();
            }

            // CRITICAL: re-check revocation under the lock. The outer read above
            // can predate a concurrent revokeFamily() commit (reuse detection,
            // logout, password change). Without this re-check that rotation
            // would happily insert a successor with revoked_at = NULL and mint a
            // live access token — leaving the "revoked" family alive and holding
            // a valid bearer. revokeFamily() takes a matching locking read, so
            // the two serialize: whichever commits first, the other observes it.
            if ($locked->revoked_at !== null || $this->familyIsRevoked($locked->family_id)) {
                throw RefreshTokenException::invalid();
            }

            // A concurrent refresh may have consumed the row between the outer
            // checks and acquiring the lock. The winner holds the lock only for
            // its own fast rotation, so the row was consumed moments ago and the
            // loser returns the SAME already-minted pair, never a second
            // rotation. The genuine "replayed long after consumption" reuse case
            // is caught by the OUTER consumed check, which runs outside any
            // transaction so its revocation actually commits.
            if ($locked->consumed_at !== null) {
                return $this->graceReplayPayload($locked);
            }

            $deviceName = $locked->device_name ?? $this->deviceName($request);

            [$accessPlain, $accessTokenId] = $this->mintAccessToken($user, $deviceName);
            $refreshPlain = Str::random(64);

            $new = RefreshToken::create([
                'user_id' => $user->id,
                'family_id' => $locked->family_id,                 // SAME family
                'token_hash' => $this->hash($refreshPlain),
                'device_name' => $deviceName,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'access_token_id' => $accessTokenId,
                'expires_at' => $now->copy()->addDays($this->refreshTtlDays()),
                'family_expires_at' => $locked->family_expires_at,  // COPIED UNCHANGED
            ]);

            $payload = $this->payload($accessPlain, $refreshPlain);

            $locked->forceFill([
                'consumed_at' => $now,
                'replaced_by' => $new->token_hash,
                'grace_payload' => Crypt::encryptString((string) json_encode([
                    'access' => $accessPlain,
                    'refresh' => $refreshPlain,
                ])),
            ])->save();

            // Our PREDECESSOR's grace payload names the access token we are
            // about to delete, so it is now stale. Clear it: serving it would
            // hand a client a DEAD bearer with HTTP 200, which it would store,
            // 401 on, and then "recover" from by refreshing the already-consumed
            // token — tripping reuse detection and hard-logging-out a user with
            // no attacker present. With the payload gone that replay is a clean
            // 401 the stale duplicate request can simply ignore.
            RefreshToken::query()
                ->where('family_id', $locked->family_id)
                ->where('replaced_by', $locked->token_hash)
                ->update(['grace_payload' => null]);

            // Kill the OLD access token immediately, so a rotated-away access
            // token cannot outlive its refresh token.
            $this->deleteAccessToken($locked->access_token_id);

            return $payload;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Revoke an entire token family: mark every member revoked and delete the
     * live Sanctum access tokens it minted, so a family revocation also tears
     * down active bearer sessions.
     *
     * The locking read is load-bearing, not decoration: it serializes with an
     * in-flight rotate() holding a row lock on a family member. Without it,
     * that rotation could commit a successor row *after* our UPDATE scanned
     * past, leaving a live refresh token in a family we just reported as
     * revoked. Taking the lock first means we either block until the rotation
     * commits (and then see and revoke its successor), or we win and the
     * rotation's own locked re-check aborts it.
     */
    public function revokeFamily(string $familyId): void
    {
        if (! $this->refreshTokensTableExists()) {
            return;
        }

        DB::transaction(function () use ($familyId): void {
            // orderBy PRIMARY KEY: rotate() locks its row by primary key, so
            // taking these locks in the same ascending order narrows the window
            // for a lock-order-inversion cycle. It cannot eliminate it (the
            // successor INSERT still needs an insert-intention lock in the
            // family_id gap), which is what TRANSACTION_ATTEMPTS is for.
            $rows = RefreshToken::query()
                ->where('family_id', $familyId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($rows->isEmpty()) {
                return;
            }

            RefreshToken::query()
                ->where('family_id', $familyId)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $accessTokenIds = $rows->pluck('access_token_id')->filter()->unique()->all();

            if ($accessTokenIds !== []) {
                PersonalAccessToken::query()->whereIn('id', $accessTokenIds)->delete();
            }
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Revoke the family that minted the given Sanctum access token (used by
     * logout, which only knows its current access token id).
     */
    public function revokeFamilyByAccessTokenId(int $accessTokenId): void
    {
        if (! $this->refreshTokensTableExists()) {
            return;
        }

        $familyId = RefreshToken::query()
            ->where('access_token_id', $accessTokenId)
            ->value('family_id');

        if ($familyId !== null) {
            $this->revokeFamily($familyId);
        }
    }

    /**
     * Revoke EVERY refresh-token family for a user (password change/reset,
     * account anonymization). Deliberately marks families revoked WITHOUT
     * touching personal_access_tokens: the access-token lifecycle is owned by
     * the caller (they already run $user->tokens()->delete() or keep-current),
     * so leaving PATs alone lets the password-CHANGE path keep the caller's
     * current access token alive while still killing every refresh family.
     *
     * Locking read for the same reason as revokeFamily(): a concurrent rotation
     * must not slip a successor past the UPDATE.
     */
    public function revokeAllForUser(User $user): void
    {
        if (! $this->refreshTokensTableExists()) {
            return;
        }

        DB::transaction(function () use ($user): void {
            // Same primary-key ordering rationale as revokeFamily().
            RefreshToken::query()
                ->where('user_id', $user->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            RefreshToken::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Best-effort revocation for callers that have ALREADY COMMITTED a
     * security-relevant change — logout deleted the access token, password
     * change/reset rewrote the hash and dropped the PATs. For those, a database
     * failure inside revocation must not 500 the request *after* the fact,
     * leaving the caller unsure whether their password actually changed.
     *
     * NOT used by AnonymizeUserAction: that runs inside an outer transaction,
     * where a failure SHOULD roll the whole action back rather than half-apply
     * it, so it calls the strict revokeAllForUser() directly.
     */
    public function revokeAllForUserBestEffort(User $user): void
    {
        try {
            $this->revokeAllForUser($user);
        } catch (Throwable $exception) {
            $this->logRevocationFailure('revoke_all_for_user_failed', ['user_id' => $user->id], $exception);
        }
    }

    /**
     * Best-effort counterpart used by logout. See revokeAllForUserBestEffort().
     *
     * $user is taken explicitly so the failure log can name WHO failed to be
     * revoked: by the time this runs logout has already deleted the
     * personal_access_tokens row, so `access_token_id` alone is a dangling id
     * that resolves to nothing — useless to the alert that watches this event.
     */
    public function revokeFamilyByAccessTokenIdBestEffort(int $accessTokenId, ?User $user = null): void
    {
        try {
            $this->revokeFamilyByAccessTokenId($accessTokenId);
        } catch (Throwable $exception) {
            $this->logRevocationFailure('logout_family_revocation_failed', [
                'user_id' => $user?->id,
                'access_token_id' => $accessTokenId,
            ], $exception);
        }
    }

    /**
     * A revocation that could not be completed leaves refresh tokens alive, so
     * it is an alertable security event rather than a debug note.
     *
     * @param  array<string, mixed>  $context
     */
    private function logRevocationFailure(string $event, array $context, Throwable $exception): void
    {
        Log::channel('security')->error('Refresh-token revocation failed', array_merge($context, [
            'event' => $event,
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]));
    }

    /**
     * Every gate a refresh token must clear to mint credentials, in the order
     * the API contract specifies. Shared by the fresh-rotation path and the
     * grace-replay path so a replay inside the window can never bypass them.
     *
     * @throws RefreshTokenException
     */
    private function assertUsable(RefreshToken $row, Carbon $now): User
    {
        if ($now->greaterThan($row->expires_at)) {
            throw RefreshTokenException::expired();
        }

        if ($now->greaterThan($row->family_expires_at)) {
            throw RefreshTokenException::sessionExpired();
        }

        $user = $row->user;

        if (! $user || ! $user->is_active) {
            throw RefreshTokenException::accountInactive();
        }

        return $user;
    }

    /** True when any member of the family has been revoked. */
    private function familyIsRevoked(string $familyId): bool
    {
        return RefreshToken::query()
            ->where('family_id', $familyId)
            ->whereNotNull('revoked_at')
            ->exists();
    }

    /**
     * Resolve the consumed-token branch: idempotent replay inside the grace
     * window returns the stored pair; a replay outside grace is reuse/theft.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     *
     * @throws RefreshTokenException
     */
    private function handleConsumed(RefreshToken $row, Request $request, Carbon $now): array
    {
        $graceCutoff = $row->consumed_at->copy()->addSeconds($this->graceSeconds());

        if ($now->greaterThan($graceCutoff)) {
            // REUSE. Deliberately evaluated BEFORE the validity gates: a stolen
            // token must still burn its family even if the account was since
            // deactivated or the family already hit its cap.

            // AUDIT FIRST. The security-log entry is the one artefact that must
            // never be lost — if revocation below fails, the record of the
            // attack still has to exist. Revoking first meant a database error
            // there erased BOTH the audit and the verdict.
            if ($row->user) {
                $this->loginActivityRecorder->recordRefreshReuse($row->user, $row->family_id, $request);
            }

            // Revocation is best-effort RELATIVE TO THE VERDICT: a database
            // failure must not downgrade a correct 401 REFRESH_TOKEN_REUSED into
            // a 500 or a 503. A family that survived is a real exposure, so it is
            // logged for alerting rather than swallowed.
            try {
                $this->revokeFamily($row->family_id);
            } catch (Throwable $exception) {
                $this->logRevocationFailure('reuse_family_revocation_failed', [
                    'user_id' => $row->user?->id,
                    'family_id' => $row->family_id,
                ], $exception);
            }

            throw RefreshTokenException::reused();
        }

        // Inside the window the replay still has to clear every gate a fresh
        // rotation would — being early is not an exemption from a deactivated
        // account, an expired token, or a family past its absolute cap.
        $this->assertUsable($row, $now);

        return $this->graceReplayPayload($row);
    }

    /**
     * Decrypt the pair minted at consumption so a replay inside the grace window
     * returns the IDENTICAL access+refresh pair (no second rotation).
     *
     * A missing payload means the successor has itself rotated, so the stored
     * pair is stale (its access token is deleted); an undecryptable one means
     * APP_KEY rotated. Both are a clean 401 rather than a 500 — and crucially
     * NOT a reuse verdict, so neither nukes the family.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     *
     * @throws RefreshTokenException
     */
    private function graceReplayPayload(RefreshToken $row): array
    {
        // Payload cleared because the successor has itself rotated. This is the
        // BENIGN duplicate-submit case, so it gets its own code — telling the
        // client "you are simply late, keep your current tokens" instead of the
        // generic invalid/revoked code that would trigger a forced logout.
        if (blank($row->grace_payload)) {
            throw RefreshTokenException::superseded();
        }

        try {
            $decoded = json_decode(Crypt::decryptString((string) $row->grace_payload), true);
        } catch (DecryptException) {
            throw RefreshTokenException::invalid();
        }

        if (! is_array($decoded) || ! isset($decoded['access'], $decoded['refresh'])) {
            throw RefreshTokenException::invalid();
        }

        return $this->payload((string) $decoded['access'], (string) $decoded['refresh']);
    }

    /**
     * Whether `refresh_tokens` exists on the ACTIVE connection.
     *
     * Code deploys and `tenants:migrate` are not atomic, so between the two a
     * tenant can be running new code against a database that has no
     * refresh_tokens table. The v1 callers (logout, password reset, password
     * change, anonymization) must survive that window: if the table is absent
     * there can be no families, so skipping revocation is semantically correct,
     * not failing open. Memoised per (connection, database) so tenant switches
     * each resolve once and no per-request round-trip is added.
     */
    private function refreshTokensTableExists(): bool
    {
        $connection = RefreshToken::query()->getModel()->getConnection();
        $key = $connection->getName().'@'.$connection->getDatabaseName();

        // Only the POSITIVE result is memoised. Caching a `false` would be a
        // trap: a long-lived queue worker that started during the deploy window
        // would keep skipping revocation for its whole life, even after
        // tenants:migrate created the table. Re-checking while absent costs one
        // query per call for the few minutes the window lasts.
        if (self::$tableExistsCache[$key] ?? false) {
            return true;
        }

        if (! $connection->getSchemaBuilder()->hasTable('refresh_tokens')) {
            return false;
        }

        return self::$tableExistsCache[$key] = true;
    }

    /**
     * Mint a short-lived Sanctum access token, returning [plaintext, token id].
     * An explicit expiry is passed so the token is prunable by
     * sanctum:prune-expired and so v2's lifetime never depends on the GLOBAL
     * sanctum.expiration knob (which v1's long-lived tokens still rely on).
     *
     * @return array{0: string, 1: int}
     */
    private function mintAccessToken(User $user, string $deviceName): array
    {
        $expiresAt = now()->addMinutes($this->accessTtlMinutes());
        $token = $user->createToken($deviceName, ['*'], $expiresAt);

        return [$token->plainTextToken, $token->accessToken->getKey()];
    }

    private function deleteAccessToken(?int $accessTokenId): void
    {
        if ($accessTokenId !== null) {
            PersonalAccessToken::query()->whereKey($accessTokenId)->delete();
        }
    }

    /**
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, refresh_expires_in: int}
     */
    private function payload(string $accessPlain, string $refreshPlain): array
    {
        return [
            'access_token' => $accessPlain,
            'refresh_token' => $refreshPlain,
            'token_type' => 'Bearer',
            'expires_in' => $this->accessTtlMinutes() * 60,
            'refresh_expires_in' => $this->refreshTtlDays() * 86400,
        ];
    }

    private function hash(string $plaintext): string
    {
        return hash('sha256', $plaintext);
    }

    private function deviceName(Request $request): string
    {
        $name = $request->input('device_name');

        return is_string($name) && $name !== '' ? $name : 'api';
    }

    private function accessTtlMinutes(): int
    {
        // Deliberately NOT config('sanctum.expiration'): Sanctum ANDs the global
        // cap with the per-token expiry, so lowering the global knob would also
        // cap v1's long-lived tokens and log out the shipped apps. v2 access
        // tokens instead carry their OWN explicit expires_at from this knob.
        return (int) config('tokens.access_ttl_minutes');
    }

    private function refreshTtlDays(): int
    {
        return (int) config('tokens.refresh_ttl_days');
    }

    private function familyTtlDays(): int
    {
        return (int) config('tokens.refresh_family_ttl_days');
    }

    private function graceSeconds(): int
    {
        return (int) config('tokens.refresh_grace_seconds');
    }
}
