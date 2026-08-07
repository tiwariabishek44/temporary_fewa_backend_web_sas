<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Admin Sign In') }}</title>
    <link rel="icon" href="{{ asset('icons/favicon.png') }}" type="image/png">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-surface">

    <div class="flex min-h-dvh items-center justify-center px-4 py-8 sm:px-6">
        <div class="w-full max-w-[400px]">

            {{-- Card --}}
            <div class="border border-border bg-surface-alt p-8 shadow-sm sm:p-10">

                {{-- Shield + Lock icon --}}
                <div class="mb-6 flex justify-center">
                    <div class="relative flex h-14 w-14 items-center justify-center bg-brand-primary/10">
                        {{-- Shield with lock --}}
                        <svg class="h-7 w-7 text-brand-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                            <path fill-rule="evenodd" d="M12.516 2.17a.75.75 0 0 0-1.032 0 11.209 11.209 0 0 1-7.877 3.08.75.75 0 0 0-.722.515A12.74 12.74 0 0 0 2.25 9.75c0 5.942 4.064 10.933 9.563 12.348a.749.749 0 0 0 .374 0c5.499-1.415 9.563-6.406 9.563-12.348 0-1.39-.223-2.73-.635-3.985a.75.75 0 0 0-.722-.516l-.143.001c-2.996 0-5.717-1.17-7.734-3.08Zm3.094 8.016a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
                        </svg>
                        {{-- Status dot indicator --}}
                        <span class="absolute -right-0.5 -top-0.5 flex h-3.5 w-3.5 items-center justify-center border-2 border-surface-alt bg-status-success">
                            <span class="h-1.5 w-1.5 bg-surface-alt"></span>
                        </span>
                    </div>
                </div>

                {{-- Header --}}
                <div class="mb-8 text-center">
                    <h1 class="font-display text-2xl font-bold text-text">{{ __('Admin Portal') }}</h1>
                </div>

                {{-- Tier 1 lockout --}}
                @if (isset($ipBlock))
                    <div class="mb-6 border border-status-danger/30 bg-status-danger/10 px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-1.5 text-sm font-semibold text-status-danger">
                            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                            </svg>
                            {{ __('Temporarily Locked') }}
                        </div>
                        <p class="mt-1 text-xs text-status-danger">
                            {{ __('Too many failed attempts. Try again :time.', ['time' => $ipBlock->expires_at->diffForHumans()]) }}
                        </p>
                    </div>
                @endif

                {{-- Session status --}}
                @if (session('status'))
                    <div class="mb-6 border border-status-success/30 bg-status-success/10 px-4 py-3 text-sm text-status-success">
                        {{ session('status') }}
                    </div>
                @endif

                {{-- Form --}}
                <form method="POST" action="{{ route('admin.login.submit') }}">
                    @csrf

                    {{-- Username --}}
                    <div class="mb-5">
                        <label for="username" class="mb-1.5 block text-sm font-medium text-text">
                            {{ __('Username') }}
                        </label>
                        <input
                            id="username"
                            type="text"
                            name="username"
                            value="{{ old('username') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="{{ __('Enter your username') }}"
                            {{ isset($ipBlock) ? 'disabled' : '' }}
                            class="block h-11 w-full border bg-surface px-3.5 text-sm text-text outline-none transition-all duration-150 placeholder:text-text-muted focus:bg-surface-alt focus:ring-2 focus:ring-offset-0 disabled:cursor-not-allowed disabled:opacity-50 {{ $errors->has('username') ? 'border-status-danger focus:border-status-danger focus:ring-status-danger/15' : 'border-border focus:border-brand-primary focus:ring-brand-primary/15' }}"
                        >
                        @error('username')
                            <p class="mt-1.5 text-xs font-medium text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Password --}}
                    <div class="mb-7">
                        <label for="password" class="mb-1.5 block text-sm font-medium text-text">
                            {{ __('Password') }}
                        </label>
                        <div class="relative">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="{{ __('Enter your password') }}"
                                {{ isset($ipBlock) ? 'disabled' : '' }}
                                class="block h-11 w-full border bg-surface px-3.5 pr-11 text-sm text-text outline-none transition-all duration-150 placeholder:text-text-muted focus:bg-surface-alt focus:ring-2 focus:ring-offset-0 disabled:cursor-not-allowed disabled:opacity-50 {{ $errors->has('password') ? 'border-status-danger focus:border-status-danger focus:ring-status-danger/15' : 'border-border focus:border-brand-primary focus:ring-brand-primary/15' }}"
                            >
                            @unless(isset($ipBlock))
                                <button
                                    type="button"
                                    id="toggle-password"
                                    class="absolute right-1 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center text-text-muted transition-colors hover:text-text"
                                    aria-label="{{ __('Toggle password visibility') }}"
                                >
                                    <svg id="icon-eye-open" class="h-[18px] w-[18px]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    </svg>
                                    <svg id="icon-eye-closed" class="hidden h-[18px] w-[18px]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12c1.292 4.338 5.31 7.5 10.066 7.5.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                                    </svg>
                                </button>
                            @endunless
                        </div>
                        @error('password')
                            <p class="mt-1.5 text-xs font-medium text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Remaining attempts indicator (subtle, below password) --}}
                    @if (!isset($ipBlock) && isset($remainingAttempts) && $remainingAttempts < 5 && $remainingAttempts > 0)
                        <div class="mb-5 flex items-center gap-2">
                            <div class="flex gap-0.5">
                                @for ($i = 1; $i <= 5; $i++)
                                    <span class="h-1.5 w-5 {{ $i <= $remainingAttempts ? 'bg-status-warning' : 'bg-border' }}"></span>
                                @endfor
                            </div>
                            <span class="text-xs font-medium text-status-warning">
                                {{ trans_choice('{1} :count attempt left|[2,*] :count attempts left', $remainingAttempts, ['count' => $remainingAttempts]) }}
                            </span>
                        </div>
                    @endif

                    {{-- Submit --}}
                    <button
                        type="submit"
                        {{ isset($ipBlock) ? 'disabled' : '' }}
                        class="flex h-11 w-full items-center justify-center bg-brand-primary text-sm font-semibold text-surface-alt transition-all duration-150 hover:bg-brand-primary-600 focus:outline-none focus:ring-2 focus:ring-brand-primary/50 focus:ring-offset-2 active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ __('Sign in') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        (function() {
            var toggle = document.getElementById('toggle-password');
            var input = document.getElementById('password');
            var eyeOpen = document.getElementById('icon-eye-open');
            var eyeClosed = document.getElementById('icon-eye-closed');
            if (!toggle || !input || !eyeOpen || !eyeClosed) return;
            toggle.addEventListener('click', function() {
                if (input.type === 'password') {
                    input.type = 'text';
                    eyeOpen.classList.add('hidden');
                    eyeClosed.classList.remove('hidden');
                } else {
                    input.type = 'password';
                    eyeOpen.classList.remove('hidden');
                    eyeClosed.classList.add('hidden');
                }
            });
        })();
    </script>
</body>
</html>
