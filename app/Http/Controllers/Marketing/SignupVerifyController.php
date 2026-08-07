<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionTenantJob;
use App\Models\SignupRequest;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;

class SignupVerifyController extends Controller
{
    public function verify(string $centraldomain, string $token): View|RedirectResponse
    {
        unset($centraldomain); // central-domain group injects this — accept it so positional args line up
        $signupRequest = SignupRequest::query()
            ->where('verification_token', $token)
            ->first();

        if ($signupRequest === null) {
            return view('marketing.signup.verify-failed', ['reason' => 'unknown']);
        }

        if ($signupRequest->isExpired()) {
            if ($signupRequest->isPending()) {
                $signupRequest->update(['status' => SignupRequest::STATUS_EXPIRED]);
            }

            return view('marketing.signup.verify-failed', ['reason' => 'expired']);
        }

        if ($signupRequest->isProvisioned()) {
            // Already verified and dispatched — show progress so they can pick up where they left off.
            return redirect()->route('marketing.signup.progress', ['signupRequest' => $signupRequest->id]);
        }

        if (! $signupRequest->isPending()) {
            return view('marketing.signup.verify-failed', ['reason' => 'invalid_state']);
        }

        // Promote to verified BEFORE creating the tenant shell. Tenant::create()
        // fires the TenantCreated event whose pipeline runs CREATE DATABASE,
        // which implicitly commits the connection's current MySQL transaction
        // — so we can't wrap this in DB::transaction(). Order the writes so
        // that a partial failure leaves the safest possible state.
        $signupRequest->update([
            'status' => SignupRequest::STATUS_VERIFIED,
            'verified_at' => Carbon::now(),
        ]);

        $tenant = Tenant::create([
            'id' => $signupRequest->chosen_subdomain,
            'name' => $signupRequest->organization_name,
            'slug' => $signupRequest->chosen_subdomain,
            'status' => 'provisioning',
            'admin_email' => $signupRequest->admin_email,
            'admin_name' => $signupRequest->admin_name,
            'created_via' => 'signup',
            'settings' => [],
            'data' => ['signup_request_id' => $signupRequest->id],
        ]);

        $tenant->domains()->create([
            'domain' => $signupRequest->chosen_subdomain,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'pending',
        ]);

        $signupRequest->update(['tenant_id' => $tenant->id]);

        ProvisionTenantJob::dispatch($tenant->id);

        return redirect()
            ->route('marketing.signup.progress', ['signupRequest' => $signupRequest->id])
            ->with('signup_request_id', $signupRequest->id);
    }

    public function progress(string $centraldomain, string $signupRequest): View|RedirectResponse
    {
        unset($centraldomain);
        $row = SignupRequest::find($signupRequest);

        if ($row === null) {
            return redirect()->route('marketing.signup.show');
        }

        return view('marketing.signup.progress', [
            'signupRequest' => $row,
        ]);
    }

    public function status(string $centraldomain, string $signupRequest): JsonResponse
    {
        unset($centraldomain); // central-domain group injects this positionally
        $row = SignupRequest::with('tenant')->find($signupRequest);

        if ($row === null) {
            return response()->json(['state' => 'unknown'], 404);
        }

        $tenant = $row->tenant;

        if ($tenant === null) {
            return response()->json(['state' => 'pending']);
        }

        if ($tenant->isPendingDeletion()) {
            return response()->json(['state' => 'failed']);
        }

        if (! in_array($tenant->status, ['active', 'trial'], true)) {
            return response()->json(['state' => 'provisioning']);
        }

        // Tenant.status is set to 'trial' at creation, so it's not a reliable
        // signal that ProvisionTenantJob has finished. Confirm the initial admin
        // actually exists inside the tenant DB before declaring ready —
        // otherwise the signup-login link lands on "no admin account found".
        $adminExists = false;
        $tenant->run(function () use (&$adminExists, $row) {
            $adminExists = \App\Models\AdminUser::query()
                ->where('email', $row->admin_email)
                ->exists();
        });

        if (! $adminExists) {
            return response()->json(['state' => 'provisioning']);
        }

        // Tenant is ready — mint a one-shot login token if we haven't already.
        if (! $row->loginTokenIsUsable() && $row->login_token_used_at === null) {
            $row->update([
                'login_token' => bin2hex(random_bytes(32)),
                'login_token_expires_at' => Carbon::now()->addMinutes(
                    (int) config('signup.login_link_ttl_minutes', 30),
                ),
            ]);
            $row->refresh();
        }

        return response()->json([
            'state' => 'ready',
            'login_url' => $this->buildLoginUrl($row),
        ]);
    }

    protected function buildLoginUrl(SignupRequest $signupRequest): ?string
    {
        if ($signupRequest->login_token === null) {
            return null;
        }

        $centralDomains = (array) config('tenancy.central_domains', []);
        $apex = $centralDomains[0] ?? request()->getHost();

        $scheme = request()->getScheme();
        $port = request()->getPort();
        $portSegment = in_array($port, [80, 443, null], true) ? '' : ":{$port}";

        return sprintf(
            '%s://%s.%s%s/auth/signup-login/%s',
            $scheme,
            $signupRequest->chosen_subdomain,
            $apex,
            $portSegment,
            $signupRequest->login_token,
        );
    }
}
