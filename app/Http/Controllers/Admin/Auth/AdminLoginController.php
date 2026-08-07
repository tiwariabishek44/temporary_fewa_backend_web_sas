<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\LoginSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AdminLoginController extends Controller
{
    public function __construct(
        private readonly LoginActivityRecorder $loginActivityRecorder,
        private readonly LoginSecurityService $securityService,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        $ipBlock = $request->attributes->get('ip_block');
        $remainingAttempts = $this->securityService->remainingAttempts($request->ip(), 'admin');

        return view('admin.auth.login', [
            'ipBlock' => $ipBlock,
            'remainingAttempts' => $remainingAttempts,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('admin')->attempt($credentials)) {
            $this->securityService->recordFailedAttempt(
                $request->ip(),
                'admin',
                $credentials['username'],
                $request->userAgent(),
            );

            $block = $this->securityService->getActiveBlock($request->ip(), 'admin');
            if ($block !== null) {
                return redirect()->route('admin.login.show');
            }

            $remaining = $this->securityService->remainingAttempts($request->ip(), 'admin');

            throw ValidationException::withMessages([
                'username' => trans('auth.failed'),
            ])->redirectTo(route('admin.login.show'));
        }

        /** @var \App\Models\AdminUser $admin */
        $admin = Auth::guard('admin')->user();

        if (! $admin->is_active) {
            Auth::guard('admin')->logout();

            $this->securityService->recordFailedAttempt(
                $request->ip(),
                'admin',
                $credentials['username'],
                $request->userAgent(),
            );

            throw ValidationException::withMessages([
                'username' => __('Your account is inactive. Please contact support.'),
            ]);
        }

        $this->securityService->clearOnSuccess($request->ip(), 'admin');

        $admin->forceFill([
            'last_login_at' => now(),
        ])->save();

        $request->session()->regenerate();

        $this->loginActivityRecorder->recordAdmin($admin, $request);

        return redirect()->intended('/admin');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to('/');
    }
}
