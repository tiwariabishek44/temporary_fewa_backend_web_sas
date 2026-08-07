<?php

use App\Console\Commands\AccountingBackfillMembershipIncome;
use App\Console\Commands\CollapseOvershotMembershipTerms;
use App\Console\Commands\PruneLoginSecurityData;
use App\Console\Commands\PruneRefreshTokensCommand;
use App\Console\Commands\PurgeExpiredTenants;
use App\Console\Commands\ReanchorMembershipTerms;
use App\Console\Commands\RunMembershipRenewals;
use App\Exceptions\Chat\ChatMessageBlockedException;
use App\Exceptions\Chat\ChatUserBlockedException;
use App\Http\Middleware\BlockDuringImpersonation;
use App\Http\Middleware\CheckBlockedIp;
use App\Http\Middleware\CheckModuleEnabled;
use App\Http\Middleware\DryRunTransaction;
use App\Http\Middleware\EnsureChatEulaAccepted;
use App\Http\Middleware\EnsureMedicineCatalogVisible;
use App\Http\Middleware\EnsureMember;
use App\Http\Middleware\EnsureNotChatBanned;
use App\Http\Middleware\EnsureSessionTenantMatches;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\EnsureTenantNotSuspended;
use App\Http\Middleware\IdentifySubOrg;
use App\Http\Middleware\InitializeTenancyForWebRequests;
use App\Http\Middleware\InjectThemeVariables;
use App\Http\Middleware\PublicCacheControl;
use App\Http\Middleware\RedirectToCanonicalDomain;
use App\Http\Middleware\RequireAdminPermission;
use App\Http\Middleware\RequireAppVersion;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCentralUrlDefaults;
use App\Http\Middleware\SetLocaleFromCookie;
use App\Http\Middleware\SignedUrlOrSanctum;
use App\Providers\CertificateServiceProvider;
use App\Providers\TenancyServiceProvider;
use App\Services\Medicines\Exceptions\BusinessAlreadyRepresentsCompanyException;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\Exceptions\CompanyAlreadyClaimedException;
use App\Services\Medicines\Exceptions\MedicineSubmissionException;
use App\Support\Api\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withProviders([
        TenancyServiceProvider::class,
    ])
    ->withSchedule(function (Schedule $schedule): void {
        // Process membership renewals daily at 00:05 AM
        $schedule->command('membership:process-renewals')
            ->dailyAt('00:05')
            ->withoutOverlapping()
            ->onOneServer();

        // Prune expired IP blocks and old failed login attempts daily
        $schedule->command('security:prune-login-data')
            ->dailyAt('01:00')
            ->withoutOverlapping();

        // Hard-delete tenants whose retention period has elapsed.
        $schedule->command('tenants:purge-expired')
            ->dailyAt('02:30')
            ->withoutOverlapping()
            ->onOneServer();

        // Prune stale (expired/revoked) refresh tokens fleet-wide. The command
        // iterates every tenant itself (refresh_tokens is a tenant table).
        $schedule->command('tokens:prune')
            ->dailyAt('03:00')
            ->withoutOverlapping()
            ->onOneServer();

        // Prune expired Sanctum access tokens. personal_access_tokens is a
        // TENANT table, so it must run inside each tenant's context — hence
        // `tenants:run` rather than a bare `sanctum:prune-expired` (which would
        // target the central DB, where the table does not exist).
        $schedule->command('tenants:run sanctum:prune-expired')
            ->dailyAt('03:15')
            ->withoutOverlapping()
            ->onOneServer();
    })
    ->withCommands([
        RunMembershipRenewals::class,
        PruneLoginSecurityData::class,
        PruneRefreshTokensCommand::class,
        PurgeExpiredTenants::class,
        AccountingBackfillMembershipIncome::class,
        ReanchorMembershipTerms::class,
        CollapseOvershotMembershipTerms::class,
    ])
    ->withProviders([
        CertificateServiceProvider::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin.permission' => RequireAdminPermission::class,
            'check-blocked-ip' => CheckBlockedIp::class,
            'ensure.member' => EnsureMember::class,
            'chat.eula' => EnsureChatEulaAccepted::class,
            'chat.not-banned' => EnsureNotChatBanned::class,
            'module' => CheckModuleEnabled::class,
            // Medicine Catalog v2 §7.3 — the six anonymous-visitor visibility
            // flags. ALWAYS stacked BEHIND `module:medicines`, never instead of
            // it. Takes a flag name: `medicines.visible:generic_library`.
            'medicines.visible' => EnsureMedicineCatalogVisible::class,
            'superadmin' => EnsureSuperadmin::class,
            'block-during-impersonation' => BlockDuringImpersonation::class,
            'dry-run' => DryRunTransaction::class,
            'signed.or.sanctum' => SignedUrlOrSanctum::class,
            'cache.public' => PublicCacheControl::class,
            'app.version' => RequireAppVersion::class,
        ]);

        // Register Laravel's AuthenticateSession (`auth.session`) into the `web`
        // middleware group. It stores the authenticated user's password hash per
        // session and logs a session out when the hash changes elsewhere — so a
        // password reset/change tears down the user's OTHER sessions on their
        // next request. Self-healing: a pre-existing session with no stored hash
        // gets it stamped on the next request, so there is no mass logout or
        // redirect loop on the first request after deploy.
        //
        // THIS COVERS THE `admin` GUARD TOO — do not add a guard-specific clone.
        // The stock middleware is NOT "bound to the web guard": it keys on
        // 'password_hash_'.$auth->getDefaultDriver() and reads $request->user()
        // (the DEFAULT guard), and `auth:admin` MAKES `admin` the default guard —
        // Illuminate\Auth\Middleware\Authenticate::authenticate() calls
        // $this->auth->shouldUse($guard) on success (Authenticate.php:83-85).
        // Laravel's middleware priority runs Authenticate BEFORE
        // Session\AuthenticateSession, and every /admin/* route lives in
        // routes/tenant-web.php, which routes/tenant.php wraps in the `web` group.
        // So on an `auth:admin` route the stock middleware already sees the ADMIN
        // user and keys on `password_hash_admin`, which makes
        // Auth::guard('admin')->logoutOtherDevices() effective. Verify the real
        // pipeline rather than re-deriving it:
        //   app('router')->gatherRouteMiddleware($route) on `admin.session.csrf`
        //   => ... Authenticate:admin, Session\AuthenticateSession, ...
        //
        // History: an App\Http\Middleware\AuthenticateAdminSession clone aliased
        // as `auth.session.admin` was added on the false premise above. Because
        // both wrote the SAME `password_hash_admin` key in DIFFERENT formats
        // (stock stores hashPasswordForCookie()'s HMAC-SHA256 and validates
        // HMAC-or-raw; the clone stored/compared the raw bcrypt hash with
        // hash_equals only), the clone read stock's HMAC, saw a "mismatch", and
        // logged every admin out on their first request after login. It was
        // deleted, not patched. Redirects are already guard-correct: the
        // redirectGuestsTo() callback below is wired into the stock middleware by
        // Middleware::redirectTo(), which calls AuthenticateSession::redirectUsing()
        // alongside Authenticate/AuthenticationException.
        $middleware->authenticateSessions();

        $middleware->append(SecurityHeaders::class);

        // The public language switcher POSTs to /locale from every tenant
        // page, including for anonymous visitors. A stale/expired session
        // (tab left open beyond the session lifetime, restored tab) made the
        // CSRF check fail with a 419 dead-end. The route only writes the
        // fewaoms_locale preference cookie — not security-sensitive — so it
        // is exempted (exact path match; no other route resolves to "locale").
        //
        // The logout routes are exempted for the same stale-session reason: a
        // long-open / cached / restored tab POSTs to /logout with an expired
        // CSRF token and hit a 419 "Page Expired" dead-end instead of logging
        // out. Logout is idempotent and not a sensitive state change — the
        // worst a forged request can do is sign the user out — so exempting it
        // is low-risk and standard practice. Exact-path matches only (one entry
        // per guard); never a wildcard, so CSRF stays enforced everywhere else.
        $middleware->validateCsrfTokens(except: [
            'locale',
            'logout',
            'admin/logout',
            'superadmin/logout',
        ]);

        $middleware->prependToGroup('web', [
            SetCentralUrlDefaults::class,
            InitializeTenancyForWebRequests::class,
            // Enforce the tenant's canonical host (custom domain > subdomain),
            // force https, www policy. Runs AFTER tenancy init so the active
            // tenant's primary domain is resolvable, and is an explicit no-op
            // on central domains so the superadmin/marketing panel and
            // Livewire/asset routes are never redirected. See the middleware
            // class doc + tests/Feature/CustomDomain/* for the central-safety proof.
            RedirectToCanonicalDomain::class,
            EnsureTenantNotSuspended::class,
        ]);

        $middleware->appendToGroup('web', [
            // Resolve the current sub-organization from the host. Appended (not
            // prepended) so it runs AFTER InitializeTenancyForWebRequests booted
            // tenancy — the SubOrg row lives in the tenant DB. A no-op on master
            // hosts (no domains.sub_org_id), so existing tenants are unaffected.
            IdentifySubOrg::class,
            SetLocaleFromCookie::class,
            InjectThemeVariables::class,
            // Cross-tenant session-isolation guard. Runs after StartSession
            // (default web stack) so $request->session() is usable, and after
            // InitializeTenancyForWebRequests (prepended above) so tenant()
            // resolves to the host's tenant. See app/Http/Middleware/EnsureSessionTenantMatches.php
            // and the 2026-05-14 cross-tenant audit for the why.
            EnsureSessionTenantMatches::class,
        ]);

        // Redirect unauthenticated users to the appropriate login page
        $middleware->redirectGuestsTo(function (Request $request): string {
            if (str_starts_with($request->path(), 'superadmin')) {
                return route('superadmin.login');
            }

            if (str_starts_with($request->path(), 'admin')) {
                return route('admin.login.show');
            }

            return route('login');
        });

        // Redirect authenticated users away from guest-only pages (e.g., login forms)
        $middleware->redirectUsersTo(function (Request $request): string {
            if (str_starts_with($request->path(), 'superadmin')) {
                return route('superadmin.dashboard');
            }

            if (str_starts_with($request->path(), 'admin')) {
                return route('admin.dashboard');
            }

            return '/dashboard';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (TenantCouldNotBeIdentifiedException $exception, Request $request) {
            // Wildcard DNS sends every *.fewaoms.com subdomain here. A non-central host
            // that doesn't resolve to an active tenant (deleted tenant's stale domain or
            // a typo) must return a clean 404 — NOT the default error page, which extends
            // layouts.public and would re-query tenant tables in central context, crashing.
            if ($request->expectsJson() || str_starts_with($request->path(), 'api/')) {
                return ApiResponse::error('TENANT_NOT_FOUND', 'Organization not found.', [], 404);
            }

            return response()->view('errors.tenant-not-found', [], 404);
        });

        // A 404 for an UNMATCHED path never runs the `web` middleware group —
        // route middleware only fire once a route matches, and an unknown URI
        // throws NotFoundHttpException during routing, before any group runs. So
        // on a tenant host tenancy is never booted and errors.404 renders in
        // CENTRAL context: the navbar/footer fall back to the Fewa OMS logo and
        // branding instead of the tenant's. Boot tenancy from the host here so
        // the error page picks up the tenant's theme (logo, colours, nav, footer).
        // InitializeTenancyForWebRequests is idempotent: a no-op when tenancy is
        // already initialized (matched routes) and on central domains (marketing/
        // superadmin 404s stay central, as they should).
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            // API 404s stay JSON and never render the public HTML shell.
            if ($request->is('api', 'api/*') || $request->expectsJson()) {
                return null;
            }

            try {
                app(InitializeTenancyForWebRequests::class)->handle($request, fn () => null);
            } catch (Throwable) {
                // Host doesn't resolve to an active tenant (stale subdomain /
                // typo): fall through and render the central 404.
            }

            return response()->view('errors.404', [], 404);
        });

        $exceptions->render(function (ChatMessageBlockedException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                ChatMessageBlockedException::ERROR_CODE,
                $exception->getMessage() ?: trans(ChatMessageBlockedException::MESSAGE_KEY),
                [],
                422
            );
        });

        $exceptions->render(function (ChatUserBlockedException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                ChatUserBlockedException::ERROR_CODE,
                $exception->getMessage() ?: trans(ChatUserBlockedException::MESSAGE_KEY),
                [],
                403
            );
        });

        // Medicine catalog v2 domain exceptions (§6.3/§7.1). Same shape and same
        // reasoning as the Chat handlers above: these are RuntimeExceptions, so
        // without an explicit mapping the FINAL catch-all renders each one as a
        // 500 — "your role may not submit brands" would reach the member as
        // "An unexpected error occurred", and the mobile client would treat a
        // correct, deliberate refusal as a server fault worth retrying.
        //
        // CapabilityDeniedException covers THREE cases on purpose — role denied,
        // no/unapproved listing, and not-the-owner — and they MUST keep sharing
        // one status. Splitting "not your brand" out to a 404 would turn the
        // status code into an oracle for enumerating other businesses'
        // unpublished submissions. See the class docblock.
        $exceptions->render(function (CapabilityDeniedException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                'CAPABILITY_DENIED',
                trans('medicines.api.capability_denied'),
                [],
                403
            );
        });

        // The caller owns no listing on the brand's directory source, or the brand
        // carries no contributing business at all (an admin-entered brand a member
        // tried to edit). 403 for the same reason as above.
        $exceptions->render(function (MedicineSubmissionException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                'CAPABILITY_DENIED',
                trans('medicines.api.capability_denied'),
                [],
                403
            );
        });

        // 409, not 422: the payload is perfectly valid, the WORLD is in a state
        // that refuses it (someone else already owns this company's identity, or
        // this business already is another company). A retry with the same body
        // cannot fix either, which is exactly what 409 says and 422 does not.
        $exceptions->render(function (CompanyAlreadyClaimedException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                'COMPANY_ALREADY_CLAIMED',
                trans('medicines.api.company_already_claimed'),
                [],
                409
            );
        });

        $exceptions->render(function (BusinessAlreadyRepresentsCompanyException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                'BUSINESS_ALREADY_REPRESENTS_COMPANY',
                trans('medicines.api.business_already_represents_company'),
                [],
                409
            );
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            $message = $exception->getMessage() ?: trans('validation.failed');

            return ApiResponse::error(
                'VALIDATION_ERROR',
                $message,
                $exception->errors(),
                422
            );
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            $message = $exception->getMessage() ?: trans('auth.unauthenticated');

            return ApiResponse::error(
                'UNAUTHENTICATED',
                $message,
                [],
                401
            );
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                return null;
            }

            return ApiResponse::error(
                'NOT_FOUND',
                trans('errors.404.description'),
                [],
                404
            );
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            $message = $exception->getMessage() ?: trans('errors.403.description');
            $requestId = $request->attributes->get('request_id');

            if ($request->expectsJson()) {
                return ApiResponse::error(
                    'PERMISSION_DENIED',
                    $message,
                    [],
                    403,
                    [
                        'request_id' => $requestId,
                    ]
                );
            }

            return response()->view('errors.403', [
                'title' => trans('errors.403.title'),
                'message' => $message,
                'requestId' => $requestId,
            ], 403);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if ($exception->getStatusCode() !== 403) {
                if (! $request->expectsJson() || ! str_starts_with($request->path(), 'api/')) {
                    return null;
                }

                $message = $exception->getMessage() ?: 'Unexpected error occurred.';
                $requestId = $request->attributes->get('request_id');

                return ApiResponse::error(
                    'HTTP_'.$exception->getStatusCode(),
                    $message,
                    [],
                    $exception->getStatusCode(),
                    [
                        'request_id' => $requestId,
                    ]
                );
            }

            $message = $exception->getMessage() ?: trans('errors.403.description');
            $requestId = $request->attributes->get('request_id');

            if ($request->expectsJson()) {
                return ApiResponse::error(
                    'PERMISSION_DENIED',
                    $message,
                    [],
                    403,
                    [
                        'request_id' => $requestId,
                    ]
                );
            }

            return response()->view('errors.403', [
                'title' => trans('errors.403.title'),
                'message' => $message,
                'requestId' => $requestId,
            ], 403);
        });

        // FINAL catch-all — registered LAST on purpose. Laravel uses the first
        // render callback that returns non-null, so every specific handler above
        // (Validation, Authentication, ModelNotFound, Authorization,
        // HttpExceptionInterface, Chat, TenantCouldNotBeIdentified) still wins for
        // the exceptions it maps. Only a genuinely UNHANDLED throwable — a raw
        // \Error / \RuntimeException / QueryException that no callback above
        // matched — falls through to here. Without this, such a 500 on an api/*
        // route would hit Laravel's default renderer, which is NOT the
        // { data, meta, error } envelope and leaks the exception message + stack
        // trace (and any SQL) whenever APP_DEBUG is on.
        $exceptions->render(function (Throwable $exception, Request $request) {
            // Exceptions that carry their OWN intended status (or their own
            // rendering) must NOT be rewritten to 500. The named handlers above
            // only produce a response for JSON requests, so a NON-JSON request to
            // an api/* path would otherwise fall through to this catch-all and be
            // flattened to a blanket 500 — discarding the real 4xx code and headers
            // like Retry-After (breaking LB/health-check 404s and rate-limit
            // backoff for non-JSON callers). Fall through to Laravel's default
            // renderer, which preserves the status + headers. Genuine unhandled
            // 500s (raw \Error / \RuntimeException / QueryException) are NOT in this
            // list and still get the envelope below.
            if ($exception instanceof HttpExceptionInterface
                || $exception instanceof ValidationException
                || $exception instanceof AuthenticationException
                || $exception instanceof ModelNotFoundException) {
                return null;
            }

            // Web requests keep Laravel's default rendering (HTML error page).
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            // Detail is DEBUG-ONLY. With APP_DEBUG off (production) the client
            // sees only a generic message + code — never a trace, message, or SQL.
            $details = config('app.debug')
                ? [
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                ]
                : [];

            return ApiResponse::error(
                'SERVER_ERROR',
                'An unexpected error occurred. Please try again later.',
                $details,
                500,
            );
        });
    })->create();
