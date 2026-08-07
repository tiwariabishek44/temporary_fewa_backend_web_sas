{{--
    Public navbar right-side action slot. Renders one of three modes resolved by
    App\View\Components\Public\NavbarActions:

      - 'hours' → business hours: 🕐 open–close in the Become-Member position,
                  📅 working days in the Login position.
      - 'cta'   → the original Become Member + Login buttons (default behaviour).
      - 'none'  → nothing.

    Markup is variant-adapted so it visually matches each navbar's existing
    button styling. The language toggle lives in the variant partial and is not
    rendered here.
--}}
@php $desktopVariant = in_array($variant, ['classic', 'centered', 'compact'], true); @endphp
@if ($mode === 'authed' && $desktopVariant)
    {{-- Signed-in member: profile dropdown replaces the Register/Login CTAs. --}}
    <x-public.profile-menu :variant="$variant" :user-name="$userName" :avatar-url="$userAvatarUrl" />
@elseif ($mode === 'authed')
    {{-- Mobile drawer / topbar when authed: slot stays empty — the mobile
         bottom-nav "You" tab is the account entry point on small screens. --}}
@else
@switch($variant)

    {{-- ───────────────────────── MOBILE DRAWER ─────────────────────────
         Full-width stacked rows inside the off-canvas sidebar (shared by all
         three variants). Same precedence as the desktop slot: hours win over
         the Register + Login rows; both hidden when CTA buttons are hidden and
         no hours are set. --}}
    @case('mobile')
        @if ($mode === 'hours')
            @if ($hoursLabel !== '')
                <div class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold text-text">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5 shrink-0 text-brand-primary" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4a.75.75 0 0 0-1.5 0v4c0 .2.08.39.22.53l2.5 2.5a.75.75 0 1 0 1.06-1.06l-2.28-2.28V6Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $hoursLabel }}</span>
                </div>
            @endif
            @if ($daysLabel !== '')
                <div class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold text-text">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5 shrink-0 text-brand-primary" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2ZM3.5 8.5v6.75c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25V8.5h-13Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $daysLabel }}</span>
                </div>
            @endif
        @elseif ($mode === 'cta')
            <a href="{{ route('register.show') }}" data-nav-close class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold text-text transition hover:bg-surface">
                {{ __('nav.public.cta_register') }}
            </a>
            <a href="{{ route('login') }}" data-nav-close class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold text-text transition hover:bg-surface">
                {{ __('nav.public.cta_login') }}
            </a>
        @endif
        @break

    {{-- ───────────────────────── CENTERED ─────────────────────────
         Small icon-text links inside the red top segment (white text on
         brand-primary). Mirrors the inline register/login links it replaces. --}}
    @case('centered')
        @if ($mode === 'hours')
            @if ($hoursLabel !== '')
                <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-white/90" title="{{ __('nav.public.hours.open') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4a.75.75 0 0 0-1.5 0v4c0 .2.08.39.22.53l2.5 2.5a.75.75 0 1 0 1.06-1.06l-2.28-2.28V6Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $hoursLabel }}</span>
                </span>
            @endif
            @if ($daysLabel !== '')
                <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-white/90" title="{{ __('nav.public.hours.days_label') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2ZM3.5 8.5v6.75c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25V8.5h-13Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $daysLabel }}</span>
                </span>
            @endif
        @elseif ($mode === 'cta')
            <a href="{{ route('register.show') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-white/90 transition hover:text-white">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
                    <path d="M10 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm-7 8a7 7 0 1 1 14 0H3Z" />
                </svg>
                {{ __('nav.public.cta_join') }}
            </a>
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-white/90 transition hover:text-white">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
                    <path fill-rule="evenodd" d="M3 4.25A2.25 2.25 0 0 1 5.25 2h5.5A2.25 2.25 0 0 1 13 4.25v2a.75.75 0 0 1-1.5 0v-2a.75.75 0 0 0-.75-.75h-5.5a.75.75 0 0 0-.75.75v11.5c0 .414.336.75.75.75h5.5a.75.75 0 0 0 .75-.75v-2a.75.75 0 0 1 1.5 0v2A2.25 2.25 0 0 1 10.75 18h-5.5A2.25 2.25 0 0 1 3 15.75V4.25Zm13.72 5.22a.75.75 0 0 1 1.06 0l2.25 2.25a.75.75 0 0 1 0 1.06l-2.25 2.25a.75.75 0 1 1-1.06-1.06l.97-.97H9.25a.75.75 0 0 1 0-1.5h8.44l-.97-.97a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                </svg>
                {{ __('nav.public.cta_login') }}
            </a>
        @endif
        @break

    {{-- ───────────────────────── COMPACT ─────────────────────────
         Small pills (btn-primary + bordered btn) on a light bar. Hours render
         as small bordered chips so they read on the same light surface. --}}
    @case('compact')
        @if ($mode === 'hours')
            @if ($hoursLabel !== '')
                <span class="inline-flex items-center gap-1.5 rounded-full border border-border bg-white px-3 py-1.5 text-sm font-semibold text-text" title="{{ __('nav.public.hours.open') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-brand-primary" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4a.75.75 0 0 0-1.5 0v4c0 .2.08.39.22.53l2.5 2.5a.75.75 0 1 0 1.06-1.06l-2.28-2.28V6Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $hoursLabel }}</span>
                </span>
            @endif
            @if ($daysLabel !== '')
                <span class="inline-flex items-center gap-1.5 rounded-full border border-border bg-white px-3 py-1.5 text-sm font-semibold text-text" title="{{ __('nav.public.hours.days_label') }}">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-brand-primary" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2ZM3.5 8.5v6.75c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25V8.5h-13Z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ $daysLabel }}</span>
                </span>
            @endif
        @elseif ($mode === 'cta')
            <a href="{{ route('register.show') }}" class="btn-primary px-4 py-2 text-sm">{{ __('nav.public.cta_join') }}</a>
            <a href="{{ route('login') }}" class="btn border border-border bg-white px-4 py-2 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">{{ __('nav.public.cta_login') }}</a>
        @endif
        @break

    {{-- ───────────────────────── TOPBAR ─────────────────────────
         Slim inline business-hours group for the thin utility bar (white text on
         the colored topbar background). Renders only for $mode === 'hours': a
         small clock icon + time range, a subtle dot divider, then a small
         calendar icon + day range. Understated, no boxes. The CTA case is owned
         by the classic main-row slot, so the topbar emits nothing for 'cta'. --}}
    @case('topbar')
        @if ($mode === 'hours' && ($hoursLabel !== '' || $daysLabel !== ''))
            <div class="flex items-center gap-2 whitespace-nowrap text-[11px] font-medium text-white/80">
                @if ($hoursLabel !== '')
                    <span class="inline-flex items-center gap-1.5" title="{{ __('nav.public.hours.open') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 text-white/70" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4a.75.75 0 0 0-1.5 0v4c0 .2.08.39.22.53l2.5 2.5a.75.75 0 1 0 1.06-1.06l-2.28-2.28V6Z" clip-rule="evenodd" />
                        </svg>
                        <span class="text-white">{{ $hoursLabel }}</span>
                    </span>
                @endif
                @if ($hoursLabel !== '' && $daysLabel !== '')
                    <span class="h-1 w-1 rounded-full bg-white/40" aria-hidden="true"></span>
                @endif
                @if ($daysLabel !== '')
                    <span class="inline-flex items-center gap-1.5" title="{{ __('nav.public.hours.days_label') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 text-white/70" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2ZM3.5 8.5v6.75c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25V8.5h-13Z" clip-rule="evenodd" />
                        </svg>
                        <span class="text-white">{{ $daysLabel }}</span>
                    </span>
                @endif
            </div>
        @endif
        @break

    {{-- ───────────────────────── CLASSIC (default) ─────────────────────────
         Full-width pill CTA buttons on the white main row. Business hours no
         longer live here — they moved to the top utility bar (the `topbar`
         variant). For $mode === 'hours' this slot renders NOTHING; the CTA
         buttons are unchanged for $mode === 'cta'. --}}
    @default
        @if ($mode === 'cta')
            <a href="{{ route('register.show') }}" class="btn-primary min-w-[10rem] text-center text-sm">{{ __('nav.public.cta_join') }}</a>
            <a href="{{ route('login') }}" class="btn min-w-[10rem] border border-border bg-white text-center text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">{{ __('nav.public.cta_login') }}</a>
        @endif
@endswitch
@endif
