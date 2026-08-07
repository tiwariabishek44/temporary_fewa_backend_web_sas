{{--
    Shared member sign-in card. Used by the standalone /login page
    (auth/login.blade.php) and by the unified /you page (public/you.blade.php)
    when the visitor is a guest — so both surfaces render the exact same form.
--}}
<div class="w-full max-w-md rounded-2xl border border-border bg-surface-alt p-8 shadow-lg shadow-brand-primary/10">
    <h1 class="font-display text-2xl font-semibold">{{ __('Welcome back') }}</h1>
    <p class="mt-1 text-sm text-text-muted">{{ __('Sign in to access your membership dashboard.') }}</p>

    @if (session('status'))
        <div class="mt-6 rounded-lg border border-brand-primary bg-brand-primary/10 px-4 py-3 text-sm text-brand-primary">
            {{ session('status') }}
        </div>
    @endif

    @if (\App\Support\Settings\Settings::getBool('registration.google_enabled', false))
        <a href="{{ route('auth.google') }}"
            class="mt-8 flex w-full items-center justify-center gap-3 rounded-lg border border-border bg-surface px-4 py-3 text-sm font-medium text-text shadow-sm hover:bg-surface-2 transition-colors">
            <svg class="h-5 w-5" viewBox="0 0 24 24">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z"/>
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
            </svg>
            {{ __('Continue with Google') }}
        </a>

        <div class="mt-6 relative">
            <div class="absolute inset-0 flex items-center">
                <div class="w-full border-t border-border"></div>
            </div>
            <div class="relative flex justify-center text-sm">
                <span class="bg-surface-alt px-4 text-text-muted">{{ __('or') }}</span>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('login.submit') }}" class="mt-8 space-y-6">
        @csrf
        <div class="space-y-2">
            <label for="email" class="text-sm font-medium text-text">{{ __('Email or phone') }}</label>
            <input
                id="email"
                type="text"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
                autocomplete="username"
                class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            >
            @error('email')
                <p class="text-sm text-status-danger">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-2">
            <label for="password" class="text-sm font-medium text-text">{{ __('Password') }}</label>
            <input
                id="password"
                type="password"
                name="password"
                required
                class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            >
            @error('password')
                <p class="text-sm text-status-danger">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary">
                <span>{{ __('Keep me signed in') }}</span>
            </label>
            <a href="{{ route('password.request') }}" class="font-medium text-brand-primary hover:underline">
                {{ __('auth.forgot.link') }}
            </a>
        </div>

        <button type="submit" class="btn-primary w-full justify-center">{{ __('Sign in') }}</button>
    </form>

    <p class="mt-6 text-center text-sm text-text-muted">
        {{ __("Don't have an account?") }}
        <a href="{{ route('register.show') }}" class="font-medium text-brand-primary hover:underline">
            {{ __('Create account') }}
        </a>
    </p>
</div>
