<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\LoginActivityRecorder;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly GoogleAuthService $googleAuthService,
        private readonly LoginActivityRecorder $loginRecorder,
    ) {}

    public function redirect(): RedirectResponse
    {
        if (! Settings::getBool('registration.google_enabled', false)) {
            return redirect()->route('login')->with('error', __('auth.google.disabled'));
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! Settings::getBool('registration.google_enabled', false)) {
            return redirect()->route('login')->with('error', __('auth.google.disabled'));
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Exception $e) {
            return redirect()->route('login')->with('error', __('auth.google.failed'));
        }

        $user = $this->googleAuthService->findOrCreateUser([
            'google_id' => $googleUser->getId(),
            'name' => $googleUser->getName(),
            'email' => $googleUser->getEmail(),
            'avatar_url' => $googleUser->getAvatar(),
        ]);

        if (! $user->is_active) {
            return redirect()->route('login')->with('error', __('auth.account_inactive'));
        }

        auth()->login($user, remember: true);
        $user->update(['last_login_at' => now()]);
        $this->loginRecorder->recordMember($user, $request);

        // Redirect to profile completion if not completed
        if (is_null($user->profile_completed_at)) {
            return redirect()->route('profile.complete');
        }

        return redirect()->intended('/');
    }
}
