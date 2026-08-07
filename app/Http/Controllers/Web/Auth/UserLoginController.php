<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginActivityRecorder;
use App\Services\Auth\LoginIdentifierResolver;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserLoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 90;

    public function __construct(
        private readonly LoginActivityRecorder $loginActivityRecorder,
        private readonly LoginIdentifierResolver $identifierResolver,
    ) {}

    public function show(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login', [
            'supportedLocales' => Settings::supportedLocales(),
            'locale' => app()->getLocale(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        // The `email` input is now a generic identifier (email OR phone); the
        // input name stays `email` so the existing blade markup, error bag key,
        // and `old('email')` keep working unchanged.
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $identifier = $this->identifierInput($request);

        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', ['seconds' => $seconds]),
            ]);
        }

        $user = $this->identifierResolver->resolve($identifier);

        // Resolve the identifier to a user, then authenticate that EXACT user by
        // primary key — NOT by email. Email is now optional: keying attempt() on
        // ['email' => $user->email] would compile a null email to WHERE email IS
        // NULL and log in the FIRST null-email row instead of the resolved user
        // (locking out every other email-less member and enabling account
        // confusion). Keying on ['id' => $user->id] returns exactly $user while
        // preserving every SessionGuard behaviour (login/failed events,
        // remember-me, throttling, session regeneration) that attempt() drives.
        // A missing user, a null password (Google-only account), or a bad
        // password all produce the SAME generic failure — no account enumeration.
        if (! $user || is_null($user->password) || ! Auth::guard('web')->attempt(
            ['id' => $user->id, 'password' => $credentials['password']],
            (bool) ($credentials['remember'] ?? false)
        )) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => __('Your account is inactive. Please contact support.'),
            ]);
        }

        RateLimiter::clear($key);

        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $request->session()->regenerate();

        $this->loginActivityRecorder->recordMember($user, $request);

        return redirect()->intended('/dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function throttleKey(Request $request): string
    {
        return Str::lower($this->identifierInput($request)).'|'.$request->ip();
    }

    /**
     * The single login identifier posted by the form, preferring an explicit
     * `identifier` field and falling back to the legacy `email` input.
     */
    private function identifierInput(Request $request): string
    {
        return trim((string) ($request->input('identifier') ?? $request->input('email')));
    }
}
