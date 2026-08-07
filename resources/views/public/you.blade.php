{{-- The /you hub. Rendered in the You app shell (navbar + the public 5-tab
     bottom bar, NO footer/ticker/breadcrumbs/associates) — the same shell every
     page in the shortcut grid below uses. See layouts/you.blade.php. --}}
@extends('layouts.you')

@section('title', __('You'))

@section('content')
    @php
        $isAuthed = auth()->guard('web')->check();
        $term = $member?->currentMembershipTerm;
        $isActive = $member
            ? ((bool) $member->is_lifetime || ($term?->term_end && $term->term_end->isFuture()))
            : false;
    @endphp

    @if ($isAuthed)
        {{-- Signed-in: greeting + (membership card & account when a member record
             exists) + account actions. An authed user without a member record
             still lands here (never the sign-in form) with a friendly prompt. --}}
        {{-- Signed-in: Facebook-style hero (cover + avatar + name + status) →
             module-shortcut grid → digital ID card + account summary + actions.
             An authed user without a member record still lands here (never the
             sign-in form). --}}
        <section class="pb-10 pt-6">
            <div class="mx-auto w-full max-w-2xl space-y-5">
                {{-- Hero: banner + overlapping avatar + name + verified/status —
                     and, because /you IS the profile page now, the EDITABLE header:
                     the cover and the avatar each carry their own cropper and each
                     saves on its own. Mounted as Livewire (not the bare
                     <x-public.member-hero />) for two reasons: the croppers upload
                     THROUGH this component, and rendering any Livewire component is
                     what pulls Alpine into the You shell — layouts/you loads none
                     itself, and the cropper is Alpine + Phosphor. --}}
                <div class="px-4 sm:px-6">
                    <livewire:user.profile.member-hero :editable="true" />
                </div>

                {{-- Shortcut grid (module-gated SSOT); self-pads horizontally.
                     NOTE: no Profile tile any more — see MemberShortcuts. --}}
                <x-public.you-shortcuts />

                @if ($member)
                    {{-- Digital membership ID card (flip for QR). --}}
                    <div class="px-4 sm:px-6">
                        <x-member-id-card :member="$member" :user="$user" />
                    </div>

                    {{-- Account summary --}}
                    <div class="px-4 sm:px-6">
                        <div class="rounded-2xl border border-border bg-surface-alt p-5 shadow-sm">
                            <div class="flex items-center justify-between">
                                <h2 class="font-display text-base font-semibold text-text">{{ __('Account') }}</h2>
                                <span @class([
                                    'rounded-full px-3 py-1 text-xs font-semibold',
                                    'bg-status-success/15 text-status-success' => $isActive,
                                    'bg-status-warning/15 text-status-warning' => ! $isActive,
                                ])>
                                    {{ $isActive ? __('Active') : __('Inactive') }}
                                </span>
                            </div>
                            <dl class="mt-4 space-y-2.5 text-sm">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-text-muted">{{ __('Member code') }}</dt>
                                    <dd class="font-medium text-text">{{ $member->member_code ?? '—' }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-text-muted">{{ __('Email') }}</dt>
                                    <dd class="truncate font-medium text-text">{{ $user->email }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-text-muted">{{ __('Valid until') }}</dt>
                                    <dd class="font-medium text-text">
                                        {{ $member->is_lifetime ? __('Lifetime') : ($term?->term_end?->format('Y-m-d') ?? '—') }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                @else
                    {{-- Authed, but no membership record yet. --}}
                    <div class="px-4 sm:px-6">
                        <div class="rounded-2xl border border-border bg-surface-alt p-6 text-center shadow-sm">
                            <p class="text-sm text-text-muted">
                                {{ __('Your membership card will appear here once your membership is active.') }}
                            </p>
                            <p class="mt-2 text-sm font-medium text-text">{{ $user->email }}</p>
                        </div>
                    </div>
                @endif

                {{-- THE PROFILE ITSELF — everything that used to live on the
                     standalone /dashboard/profile page (now a redirect back here).

                     Behind a <details> disclosure so the hub still opens on the
                     card + shortcuts rather than a wall of inputs: "profile edit"
                     opens the edit. <details>/<summary> is vanilla HTML, chosen for
                     the same reason <x-public.profile-menu> uses it — the toggle
                     itself must not depend on Alpine.

                     The photo and the cover are NOT in here: they are the hero at
                     the top, each individually editable. This section is the rest
                     of the account details. --}}
                <div class="px-4 sm:px-6">
                    <details id="profile-form" class="group overflow-hidden rounded-2xl border border-border bg-surface-alt shadow-sm" data-you-profile-details>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 [&::-webkit-details-marker]:hidden">
                            <span class="min-w-0">
                                <span class="block font-display text-base font-semibold text-text">{{ __('profile.details.summary') }}</span>
                                <span class="mt-0.5 block text-xs text-text-muted">{{ __('profile.details.hint') }}</span>
                            </span>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-5 w-5 shrink-0 text-text-muted transition group-open:rotate-180" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </summary>

                        <div class="space-y-6 border-t border-border px-5 py-5">
                            {{-- Membership submission status + the registration
                                 details the member submitted. --}}
                            <livewire:user.membership.submission-summary />

                            {{-- Name / phone / language / addresses. The photo and
                                 banner fields are gone from this form — they are the
                                 hero above. --}}
                            <livewire:user.profile.form />
                        </div>
                    </details>
                </div>

                {{-- Actions. --}}
                <div class="space-y-3 px-4 sm:px-6">
                    {{-- Browser push opt-in. Renders ONLY when the tenant has a
                         Firebase web config (WebPushConfig::isConfigured()). The
                         hub is its home in this shell: it is the one page every
                         member reaches from the always-visible "You" tab, and
                         web-push.js binds a single [data-webpush-enable] control,
                         so the opt-in needs exactly one canonical location.
                         Shared, NOT copied, with layouts/dashboard. --}}
                    <x-notifications.web-push-optin variant="card" />

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn w-full justify-center text-status-danger hover:bg-status-danger/5">
                            {{ __('nav.actions.logout') }}
                        </button>
                    </form>
                </div>
            </div>
        </section>
    @else
        {{-- Guest: the same sign-in form as /login, inline on the You page. --}}
        <section class="px-4 py-10 sm:px-6 sm:py-16">
            <div class="mx-auto flex w-full max-w-5xl items-center justify-center">
                @include('auth.partials.login-card')
            </div>
        </section>
    @endif
@endsection
