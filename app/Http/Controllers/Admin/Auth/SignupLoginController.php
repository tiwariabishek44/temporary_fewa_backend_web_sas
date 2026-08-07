<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\SignupRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * One-shot login from a self-service signup hand-off.
 *
 * Runs inside tenant context. Looks up the SignupRequest in the central DB,
 * verifies the token still has both legs (unused + unexpired + matches the
 * subdomain we resolved on), then signs the initial admin in.
 */
class SignupLoginController extends Controller
{
    public function __invoke(Request $request, string $token): View|RedirectResponse
    {
        $signupRequest = SignupRequest::query()
            ->where('login_token', $token)
            ->first();

        if ($signupRequest === null) {
            return view('admin.auth.signup-login-failed', ['reason' => 'unknown']);
        }

        if ($signupRequest->login_token_used_at !== null) {
            return view('admin.auth.signup-login-failed', ['reason' => 'already_used']);
        }

        if (! $signupRequest->loginTokenIsUsable()) {
            return view('admin.auth.signup-login-failed', ['reason' => 'expired']);
        }

        $tenant = tenant();
        if ($tenant === null
            || $tenant->getKey() !== $signupRequest->tenant_id
            || $signupRequest->chosen_subdomain !== ($tenant->slug ?? null)) {
            return view('admin.auth.signup-login-failed', ['reason' => 'mismatched_tenant']);
        }

        $admin = AdminUser::query()
            ->where('email', $signupRequest->admin_email)
            ->first();

        if ($admin === null) {
            return view('admin.auth.signup-login-failed', ['reason' => 'no_admin']);
        }

        // Burn the token before logging in — even if anything below errors, the
        // link can't be replayed.
        $signupRequest->update(['login_token_used_at' => Carbon::now()]);

        Auth::guard('admin')->login($admin, remember: true);
        $request->session()->regenerate();
        $request->session()->put('signup_setup_required', true);

        return redirect()->route('admin.dashboard');
    }
}
