<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\Exceptions\OtpException;
use App\Services\Auth\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function __construct(private readonly OtpService $otpService) {}

    public function showRequest(): View
    {
        return view('auth.forgot-password');
    }

    public function sendOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        // Anti-enumeration (audit finding LOW): always respond as though a code
        // was sent, whether or not the account exists or is active. Only a real,
        // active account actually receives an OTP. Any delivery/rate-limit error
        // is swallowed so the response shape can never distinguish a real email
        // from an unknown one (previously distinct "invalid_credentials" /
        // "account_inactive" errors leaked existence + status).
        if ($user && $user->is_active) {
            try {
                $this->otpService->send($user, 'forgot_password');
            } catch (OtpException) {
                // Intentionally ignored: surfacing it would re-open the
                // enumeration channel. The OTP service still rate-limits sends
                // internally.
            }
        }

        return redirect()
            ->route('password.reset.show', ['email' => $validated['email']])
            ->with('status', __('auth.forgot.sent'));
    }

    public function showReset(Request $request): View
    {
        return view('auth.reset-password', [
            'prefillEmail' => $request->query('email'),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        // Anti-enumeration (audit finding LOW): verify the OTP BEFORE revealing
        // anything about the account, so unknown/inactive emails funnel through
        // the SAME generic OTP error instead of the previous dedicated
        // "invalid_credentials" / "account_inactive" messages that confirmed the
        // account. This removes the explicit account-state signal; it is not a
        // byte-identical guarantee across every code state (a real account with a
        // pending code still errors differently on a wrong guess). Residual, LOW.
        try {
            $this->otpService->verifyForIdentifier($validated['email'], $validated['code'], 'forgot_password');
        } catch (OtpException $exception) {
            $error = __('auth.reset.otp_error', ['message' => $exception->getMessage()]);

            return back()
                ->withErrors(['code' => $error])
                ->withInput();
        }

        $user = User::query()->where('email', $validated['email'])->first();

        // A valid OTP is only ever issued to a real active account; failing here
        // means it vanished/deactivated between send and confirm. Fail with the
        // same generic OTP error rather than a distinct account-state error.
        if (! $user || ! $user->is_active) {
            return back()
                ->withErrors(['code' => __('auth.reset.otp_error', ['message' => __('The OTP code is invalid.')])])
                ->withInput();
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        // Compromise-recovery (audit finding HIGH): revoke every existing Sanctum
        // personal access token so a token stolen with the old password cannot
        // survive the reset. The remember_token was already rotated above.
        $user->tokens()->delete();

        // Sibling WEB sessions die automatically: this route is guest:web (the
        // resetting user is not authenticated here, so Auth::logoutOtherDevices()
        // has no current session to act on), but changing the password hash means
        // any OTHER live web session holding the old hash is torn down on its next
        // request by the `auth.session` middleware now registered on the web group.

        return redirect()
            ->route('login')
            ->with('status', __('auth.reset.success'));
    }
}
