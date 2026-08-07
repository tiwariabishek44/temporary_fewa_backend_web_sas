<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Superadmin — FewaOMS</title>
    <link rel="icon" href="{{ asset('icons/favicon.png') }}" type="image/png">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-gray-950">

    <div class="flex min-h-dvh items-center justify-center px-4 py-8 sm:px-6">
        <div class="w-full max-w-[400px]">

            {{-- Card --}}
            <div class="rounded-2xl border border-gray-800 bg-gray-900 p-8 shadow-lg sm:p-10">

                {{-- Icon --}}
                <div class="mb-6 flex justify-center">
                    <div class="relative flex h-14 w-14 items-center justify-center rounded-2xl bg-indigo-950">
                        <svg class="h-7 w-7 text-indigo-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                            <path fill-rule="evenodd" d="M12.516 2.17a.75.75 0 0 0-1.032 0 11.209 11.209 0 0 1-7.877 3.08.75.75 0 0 0-.722.515A12.74 12.74 0 0 0 2.25 9.75c0 5.942 4.064 10.933 9.563 12.348a.749.749 0 0 0 .374 0c5.499-1.415 9.563-6.406 9.563-12.348 0-1.39-.223-2.73-.635-3.985a.75.75 0 0 0-.722-.516l-.143.001c-2.996 0-5.717-1.17-7.734-3.08Zm3.094 8.016a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
                        </svg>
                        <span class="absolute -right-0.5 -top-0.5 flex h-3.5 w-3.5 items-center justify-center rounded-full border-2 border-gray-900 bg-indigo-500">
                            <span class="h-1.5 w-1.5 rounded-full bg-white"></span>
                        </span>
                    </div>
                </div>

                {{-- Header --}}
                <div class="mb-8 text-center">
                    <h1 class="text-2xl font-bold text-white">Platform Admin</h1>
                    <p class="mt-1 text-sm text-gray-400">FewaOMS Superadmin Console</p>
                </div>

                {{-- Session status --}}
                @if (session('status'))
                    <div class="mb-6 rounded-lg border border-green-800 bg-green-950 px-4 py-3 text-sm text-green-400">
                        {{ session('status') }}
                    </div>
                @endif

                {{-- Form --}}
                <form method="POST" action="{{ route('superadmin.login.submit') }}">
                    @csrf

                    {{-- Email --}}
                    <div class="mb-5">
                        <label for="email" class="mb-1.5 block text-sm font-medium text-gray-300">
                            Email
                        </label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            autocomplete="email"
                            placeholder="superadmin@fewaoms.com"
                            class="block h-11 w-full rounded-lg border border-gray-700 bg-gray-800 px-3.5 text-sm text-white outline-none transition-all duration-150 placeholder:text-gray-500 focus:border-indigo-500 focus:bg-gray-800 focus:ring-2 focus:ring-indigo-500/20 focus:ring-offset-0 {{ $errors->has('email') ? 'border-red-500 focus:border-red-500 focus:ring-red-500/20' : '' }}"
                        >
                        @error('email')
                            <p role="alert" aria-live="assertive" class="mt-1.5 text-xs font-medium text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Password --}}
                    <div class="mb-7">
                        <label for="password" class="mb-1.5 block text-sm font-medium text-gray-300">
                            Password
                        </label>
                        <div class="relative">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter your password"
                                class="block h-11 w-full rounded-lg border border-gray-700 bg-gray-800 px-3.5 pr-11 text-sm text-white outline-none transition-all duration-150 placeholder:text-gray-500 focus:border-indigo-500 focus:bg-gray-800 focus:ring-2 focus:ring-indigo-500/20 focus:ring-offset-0 {{ $errors->has('password') ? 'border-red-500 focus:border-red-500 focus:ring-red-500/20' : '' }}"
                            >
                            <button
                                type="button"
                                id="toggle-password"
                                class="absolute right-1 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-md text-gray-500 transition-colors hover:text-gray-300"
                                aria-label="Toggle password visibility"
                            >
                                <svg id="icon-eye-open" class="h-[18px] w-[18px]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                <svg id="icon-eye-closed" class="hidden h-[18px] w-[18px]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12c1.292 4.338 5.31 7.5 10.066 7.5.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <p role="alert" aria-live="assertive" class="mt-1.5 text-xs font-medium text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Remember me --}}
                    <div class="mb-6 flex items-center gap-2">
                        <input
                            id="remember"
                            type="checkbox"
                            name="remember"
                            class="h-4 w-4 rounded border-gray-600 bg-gray-800 text-indigo-500 focus:ring-indigo-500/30 focus:ring-offset-0"
                        >
                        <label for="remember" class="text-sm text-gray-400">Remember me</label>
                    </div>

                    {{-- Submit --}}
                    <button
                        type="submit"
                        class="flex h-11 w-full items-center justify-center rounded-lg bg-indigo-600 text-sm font-semibold text-white transition-all duration-150 hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 focus:ring-offset-2 focus:ring-offset-gray-900 active:scale-[0.985]"
                    >
                        Sign in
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
