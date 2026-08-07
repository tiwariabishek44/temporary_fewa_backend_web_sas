{{--
    <x-member-id-card :member="$member" :user="$user" />

    Renders a flip-card digital membership ID (front + back) — the approved
    "Vertical Standard" design (see updates/idcard-preview/SPEC.md).

    Themed by the tenant PRIMARY + SECONDARY brand colours: the public layout
    emits `--color-primary` / `--color-secondary` at :root (from Theme::colors()).
    This card maps them to local `--primary` / `--secondary`, falling back to
    #12284C / #C9A24B when unset (e.g. rendered outside the themed layout).

    Props
    -----
    $member  App\Models\Member|null   — expects relations pre-loaded:
                membershipType, currentMembershipTerm, province, profilePhotoFile
    $user    App\Models\User|null
--}}
@props(['member', 'user'])

@php
    use App\Support\Settings\Settings;

    // Guard — nothing to show
    if (! $member || ! $user) { return; }

    // ── Card data ─────────────────────────────────────────────────────────────
    $locale       = app()->getLocale();
    $orgName      = Settings::get("org.name_{$locale}", Settings::get('org.name_en', config('app.name')));
    $orgTagline   = Settings::get("org.tagline_{$locale}", Settings::get('org.tagline', ''));
    $memberName   = $user->name ?? '—';
    $memberCode   = $member->member_code ?? '—';
    $isLifetime   = (bool) $member->is_lifetime;

    $typeName     = $member->membershipType
                        ? ($member->membershipType->{"name_{$locale}"} ?? $member->membershipType->name_en ?? '—')
                        : '—';

    $term         = $member->currentMembershipTerm;
    $termStart    = $term?->term_start ? $term->term_start->format('Y-m-d') : '—';
    $termEnd      = $isLifetime ? __('Lifetime') : ($term?->term_end ? $term->term_end->format('Y-m-d') : '—');

    $phone        = $user->phone ?: '—';
    $email        = $user->email ?: '—';

    $province     = $member->province;
    $provinceName = $province
                        ? ($province->{"name_{$locale}"} ?? $province->name_en ?? '—')
                        : '—';

    // Profile photo
    $photoUrl     = $member->profilePhotoUrl();

    // Initials (first + last word of name)
    $nameParts   = array_filter(explode(' ', trim($memberName)));
    $initials    = '';
    if (count($nameParts) >= 2) {
        $initials = mb_strtoupper(mb_substr(reset($nameParts), 0, 1) . mb_substr(end($nameParts), 0, 1));
    } elseif (count($nameParts) === 1) {
        $initials = mb_strtoupper(mb_substr(reset($nameParts), 0, 2));
    } else {
        $initials = '?';
    }

    // QR code — encode a public member-verify URL (member_code as identifier)
    $qrPayload = route('member.verify', ['identifier' => $memberCode]);
    $qrSvg     = (string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')
                    ->size(180)
                    ->margin(0)
                    ->generate($qrPayload);

    // Front detail rows: [label, value, isDivider]
    $frontRows = [
        [__('Member ID'), $memberCode, false],
        [__('Phone'),     $phone,      false],
        [__('Email'),     $email,      false],
        [__('Province'),  $provinceName, false],
        ['', '', true],
        [__('Issued'),     $termStart, false],
        [__('Valid thru'), $termEnd,   false],
    ];

    $backRows = [
        [__('Issued'),      $termStart],
        [__('Valid until'), $termEnd],
        [__('Phone'),       $phone],
        [__('Email'),       $email],
    ];
@endphp

{{-- Constrain the injected QR <svg> (intrinsic 180×180) to its rounded box. --}}
<style>.oms-idcard-qr svg { width:100%; height:100%; display:block; }</style>

{{-- "Touch to flip" hint --}}
<p class="mb-2 text-center text-xs" style="color:#6B7280; letter-spacing:0.04em;">
    {{ __('Touch to flip') }}
</p>

{{-- ── Perspective wrapper + card shell ──────────────────────────────────────── --}}
<div
    x-data="{ flipped: false }"
    @click="flipped = !flipped"
    style="
        --primary: var(--color-primary, #12284C);
        --secondary: var(--color-secondary, #C9A24B);
        --primary-t: rgba(255,255,255,0.70);
        --card-face: #ffffff;
        --card-ink: #10151c;
        --card-ink-2: #6a7482;
        --card-hair: #e8ebf0;
        position: relative;
        width: 100%;
        max-width: 330px;
        aspect-ratio: 53.98 / 85.6;
        margin: 0 auto;
        perspective: 1200px;
        cursor: pointer;
    "
    aria-label="{{ __('Membership ID card — tap to flip') }}"
>
    {{-- Inner — rotates on flip. Absolute inset:0 fills the aspect-ratio box
         reliably (a height:100% child of an aspect-ratio parent collapses to 0). --}}
    <div
        :style="{ transform: flipped ? 'rotateY(180deg)' : 'rotateY(0deg)' }"
        style="
            position: absolute;
            inset: 0;
            transform-style: preserve-3d;
            transition: transform 0.52s cubic-bezier(0.45, 0.05, 0.55, 0.95);
        "
    >

        {{-- ══════════════════════════════════════════════════════════════════
             FRONT FACE
        ══════════════════════════════════════════════════════════════════ --}}
        <div style="
            position: absolute; inset: 0;
            backface-visibility: hidden; -webkit-backface-visibility: hidden;
            background: var(--card-face);
            border-radius: 22px;
            box-shadow: 0 18px 40px -12px rgba(16,24,40,0.28), 0 4px 10px -4px rgba(16,24,40,0.14);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            color: var(--card-ink);
        ">
            {{-- Header band (40% height) with wave bottom edge --}}
            <div style="
                position: relative;
                height: 40%;
                background: var(--primary);
                display: flex;
                flex-direction: column;
                align-items: center;
                padding: 26px 20px 0;
                text-align: center;
            ">
                {{-- subtle radial highlight top-right --}}
                <div style="position:absolute; inset:0; background:radial-gradient(120% 90% at 80% -10%, rgba(255,255,255,0.14), transparent 60%);"></div>

                {{-- logo --}}
                <div style="
                    position: relative;
                    width: 40px; height: 40px;
                    border-radius: 11px;
                    background: #fff;
                    display: flex; align-items: center; justify-content: center;
                    font-weight: 800; font-size: 18px; color: var(--primary);
                    box-shadow: 0 3px 8px rgba(0,0,0,0.2);
                    margin-bottom: 10px;
                ">{{ mb_substr($orgName, 0, 1) }}</div>

                <div style="position:relative; color:#fff; font-size:15px; font-weight:800; letter-spacing:0.05em; text-transform:uppercase; line-height:1.2;">{{ $orgName }}</div>

                @if ($orgTagline)
                    <div style="position:relative; color:var(--primary-t); font-size:9px; font-weight:600; letter-spacing:0.24em; text-transform:uppercase; margin-top:6px;">{{ $orgTagline }}</div>
                @endif

                {{-- gentle symmetric wave at the band bottom (crosses the photo centre) --}}
                <svg viewBox="0 0 330 64" preserveAspectRatio="none" aria-hidden="true"
                    style="position:absolute; left:0; bottom:-1px; width:100%; height:64px; display:block; pointer-events:none; z-index:1;">
                    <path d="M0,64 L0,38 C55,38 112,60 165,60 C218,60 275,38 330,38 L330,64 Z" fill="var(--card-face)"/>
                    <path d="M0,28 C55,28 112,50 165,50 C218,50 275,28 330,28" fill="none" stroke="rgba(255,255,255,.45)" stroke-width="2.5"/>
                </svg>
            </div>

            {{-- Photo — circle ~30% of card width, vertical centre on the band bottom --}}
            <div style="
                width: 100px; height: 100px;
                border-radius: 50%;
                margin: -50px auto 0;
                position: relative; z-index: 3;
                border: 4px solid var(--card-face);
                box-shadow: 0 0 0 1.5px rgba(18,40,76,0.14), 0 8px 18px rgba(16,24,40,0.22);
                background: #dfe4ec;
                overflow: hidden;
                display: flex; align-items: center; justify-content: center;
            ">
                @if ($photoUrl)
                    <img src="{{ $photoUrl }}" alt="{{ $memberName }}"
                        style="width:100%; height:100%; object-fit:cover; border-radius:50%;">
                @else
                    <span style="font-size:30px; font-weight:800; color:var(--primary); user-select:none;">{{ $initials }}</span>
                @endif
            </div>

            {{-- Full name --}}
            <div style="text-align:center; font-size:20px; font-weight:800; letter-spacing:-0.01em; margin:12px 16px 0; color:var(--card-ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $memberName }}</div>

            {{-- Membership type — plain text (no pill) --}}
            <div style="text-align:center; font-size:11px; font-weight:600; letter-spacing:0.02em; color:var(--card-ink-2); margin-top:3px; text-transform:uppercase;">{{ $typeName }}</div>

            {{-- Detail rows --}}
            <div style="margin:16px 26px 22px; display:grid; grid-template-columns:auto 10px 1fr; row-gap:9px; column-gap:6px; align-items:baseline;">
                @foreach ($frontRows as [$label, $value, $isDivider])
                    @if ($isDivider)
                        <span style="grid-column:1 / -1; height:4px; border-top:1px solid var(--card-hair); margin-top:2px;"></span>
                    @else
                        <span style="font-size:10.5px; color:var(--card-ink-2); letter-spacing:0.02em; white-space:nowrap;">{{ $label }}</span>
                        <span style="color:var(--card-ink-2); font-size:10.5px;">:</span>
                        <span style="font-size:11px; font-weight:700; color:var(--card-ink); font-variant-numeric:tabular-nums; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $value }}</span>
                    @endif
                @endforeach
            </div>

            {{-- Two-colour diagonal-slice footer bar --}}
            <div style="position:relative; margin-top:auto; width:100%; height:28px;">
                <span style="position:absolute; left:0; bottom:0; width:100%; height:28px; background:var(--primary);"></span>
                <span style="position:absolute; right:0; bottom:0; width:52%; height:28px; background:var(--secondary); clip-path:polygon(16% 0, 100% 0, 100% 100%, 0 100%);"></span>
            </div>
        </div>{{-- /front --}}


        {{-- ══════════════════════════════════════════════════════════════════
             BACK FACE
        ══════════════════════════════════════════════════════════════════ --}}
        <div style="
            position: absolute; inset: 0;
            backface-visibility: hidden; -webkit-backface-visibility: hidden;
            transform: rotateY(180deg);
            background: var(--card-face);
            border-radius: 22px;
            box-shadow: 0 18px 40px -12px rgba(16,24,40,0.28), 0 4px 10px -4px rgba(16,24,40,0.14);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            color: var(--card-ink);
        ">
            {{-- White top area --}}
            <div style="position:relative; flex:0 0 auto; padding:22px 26px 0;">
                <div style="font-size:9px; font-weight:700; letter-spacing:0.2em; text-transform:uppercase; color:var(--primary); text-align:center;">{{ __('Scan to verify membership') }}</div>
                <div style="margin-top:12px; text-align:center; font-size:16px; font-weight:800; color:var(--card-ink);">{{ $memberName }}</div>
                <div style="margin-top:2px; text-align:center; font-size:10.5px; font-weight:600; letter-spacing:0.1em; color:var(--card-ink-2); font-variant-numeric:tabular-nums;">{{ $memberCode }}</div>

                <div style="margin:16px 4px 22px; display:grid; grid-template-columns:auto 10px 1fr; row-gap:9px; column-gap:6px; align-items:baseline;">
                    @foreach ($backRows as [$label, $value])
                        <span style="font-size:10.5px; color:var(--card-ink-2); letter-spacing:0.02em; white-space:nowrap;">{{ $label }}</span>
                        <span style="color:var(--card-ink-2); font-size:10.5px;">:</span>
                        <span style="font-size:11px; font-weight:700; color:var(--card-ink); font-variant-numeric:tabular-nums; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $value }}</span>
                    @endforeach
                </div>
            </div>

            {{-- Primary bottom block with wave top edge holding the QR --}}
            <div style="position:relative; margin-top:auto; background:var(--primary); padding:56px 20px 30px; display:flex; flex-direction:column; align-items:center;">
                <div style="position:absolute; inset:0; background:radial-gradient(120% 120% at 22% 120%, rgba(255,255,255,0.14), transparent 55%);"></div>

                <svg viewBox="0 0 330 56" preserveAspectRatio="none" aria-hidden="true"
                    style="position:absolute; left:0; top:-1px; width:100%; height:56px; display:block; pointer-events:none; z-index:1;">
                    <path d="M0,0 L0,30 C52,50 110,54 165,40 C216,27 274,24 330,44 L330,0 Z" fill="var(--card-face)"/>
                    <path d="M0,38 C52,58 110,62 165,48 C216,35 274,32 330,52" fill="none" stroke="rgba(255,255,255,.30)" stroke-width="2.5" transform="translate(0,-14)"/>
                </svg>

                <div class="oms-idcard-qr" style="position:relative; width:120px; height:120px; background:#fff; border-radius:12px; padding:8px; box-shadow:0 6px 16px rgba(0,0,0,0.25);">
                    {!! $qrSvg !!}
                </div>

                <div style="position:relative; margin-top:22px; color:#fff; font-size:13px; font-weight:800; letter-spacing:0.06em; text-transform:uppercase; text-align:center;">{{ $orgName }}</div>

                @if ($orgTagline)
                    <div style="position:relative; margin-top:3px; color:var(--primary-t); font-size:8px; letter-spacing:0.2em; text-transform:uppercase; text-align:center;">{{ $orgTagline }}</div>
                @endif
            </div>
        </div>{{-- /back --}}

    </div>{{-- /inner --}}
</div>{{-- /perspective wrapper --}}
