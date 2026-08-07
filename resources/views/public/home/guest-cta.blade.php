{{--
    Homepage-only, mobile-only, guest-only "join us" call-to-action.

    Renders a clean, dismissible box above the banner inviting an anonymous
    visitor to sign in or register. Behaviour (owner-locked):
      • GUESTS ONLY — never shown to a signed-in web user (auth('web')->check()).
      • Homepage ONLY — this partial is @included solely by public/home.blade.php,
        before the sections loop, so it sits above the banner (the banner is one
        of those sections).
      • MOBILE ONLY — hidden from lg up via `lg:hidden`, matching the app's
        mobile/desktop split (same breakpoint as the footer/bottom-nav blocks).
      • Gated by the admin setting `home.guest_cta.enabled`, DEFAULT OFF. Rolpali
        ships ON via a tenant-scoped seed (App\Support\Home\GuestCtaDefault).
      • CLOSEABLE, and the dismissal PERSISTS in localStorage so it does not nag
        on every page load.

    Public-layout gotchas (see CLAUDE.md):
      • The public layout ships NO Alpine.js → vanilla JS only, no x-data.
      • @push('head') from a body-included view is silently dropped. The tiny
        behaviour script lives INLINE in the body right after the box (browsers
        run it during parse, so a previously-dismissed box hides before paint —
        no flash), which is the sanctioned alternative to @push('scripts').
--}}
@php
    $guestCtaEnabled = (bool) \App\Support\Settings\Settings::get(\App\Support\Home\GuestCtaDefault::SETTING_KEY, false);
    $guestCtaIsGuest = ! auth('web')->check();
@endphp

@if ($guestCtaEnabled && $guestCtaIsGuest)
    <div id="home-guest-cta" data-home-guest-cta class="lg:hidden bg-surface px-4 pt-4">
        <div class="relative border border-border bg-white p-4 shadow-sm">
            <button
                type="button"
                data-home-guest-cta-close
                aria-label="{{ __('home.guest_cta.dismiss') }}"
                class="absolute right-2 top-2 p-1 text-2xl leading-none text-text-muted transition-colors hover:text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            >
                &times;
            </button>

            <div class="pr-6">
                <h2 class="text-base font-semibold text-text">{{ __('home.guest_cta.title') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('home.guest_cta.subtitle') }}</p>
            </div>

            <div class="mt-4 flex gap-2">
                <a
                    href="{{ route('login') }}"
                    class="flex-1 border border-brand-primary px-4 py-2 text-center text-sm font-semibold text-brand-primary transition-colors hover:bg-brand-primary/5"
                >
                    {{ __('home.guest_cta.login') }}
                </a>
                <a
                    href="{{ route('register.show') }}"
                    class="flex-1 bg-brand-primary px-4 py-2 text-center text-sm font-semibold text-white transition-opacity hover:opacity-90"
                >
                    {{ __('home.guest_cta.register') }}
                </a>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var box = document.getElementById('home-guest-cta');
            if (!box) { return; }

            var KEY = 'fewa_home_guest_cta_dismissed';

            // Previously dismissed on this device → hide synchronously (the box
            // is already in the DOM above this inline script), before paint.
            try {
                if (window.localStorage && localStorage.getItem(KEY)) {
                    box.style.display = 'none';
                    return;
                }
            } catch (err) { /* localStorage blocked (private mode) → keep showing */ }

            var closeBtn = box.querySelector('[data-home-guest-cta-close]');
            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    box.style.display = 'none';
                    try {
                        if (window.localStorage) { localStorage.setItem(KEY, '1'); }
                    } catch (err) { /* ignore quota / privacy-mode errors */ }
                });
            }
        })();
    </script>
@endif
