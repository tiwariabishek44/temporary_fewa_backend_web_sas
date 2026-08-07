{{--
    The "You" app shell — the layout for the signed-in member's /you hub AND for
    every page its shortcut grid links to (see App\Support\Members\MemberShell,
    which derives that route list from the grid's own SSOT).

    It is deliberately the PUBLIC chrome minus the marketing furniture, so a
    member moving between /news and /dashboard/invoices never sees the frame
    change underneath them:

      ✅ the public navbar
      ✅ the SAME public bottom bar /you renders — the x-public.mobile-bottom-nav
         component, which passes show-member-links=false, so the bar NEVER morphs into a
         member-only variant. (Its tab set is per-tenant: Home · News · Events ·
         Members · You, with the module-gated middle tabs collapsing onto the
         fallback chain — so assert "same bar as /you", never a tab count.) The
         "You" tab lights up across the whole shell via MemberShell::isShellRoute()
         in components/public/app-bottom-nav.
      ❌ NO site footer — on /you and on every sub-page
      ❌ no news ticker, no breadcrumbs, no associates block
      ❌ no dark admin sidebar. layouts/dashboard remains the ADMIN shell — and is
         still used by three member self-service pages this shell does NOT cover
         (user.business-listing.form, user.ncda-business-listing.form,
         user.products.index), so its `! $isAdmin` branches are still live. Do
         not delete them. (user.availability.index moved INTO this shell: it is
         a /you shortcut tile now, so MemberShell counts it as a sub-page.)

    <head> is layouts/partials/public-head.blade.php, shared verbatim with
    layouts/public.blade.php, so the theme CSS-var cascade / logo ratio / favicon
    / Vite bundle can never drift between the two surfaces. The one <head>
    difference is `private` => true: these pages are behind auth:web, so the
    partial emits robots noindex,nofollow INSTEAD of a canonical/og/twitter block
    that would advertise a private URL like /dashboard/invoices/1.

    NO ALPINE is loaded by this layout — exactly as on the public site. Alpine
    reaches these pages only where Livewire injects it (Livewire 3 bundles it and
    auto-injects its assets on any response that rendered a component), which is
    how the profile page's x-image-cropper component keeps working. Do NOT add x-data to
    a page that renders no Livewire component; use vanilla JS + @push('scripts').
--}}
@php
    use App\Support\Members\MemberShell;

    // Title resolution mirrors layouts/partials/public-head (Blade @include vars
    // do not flow back to the parent, so the shell resolves its own copy for the
    // header, then hands it to the partial as the <title> fallback):
    //   @section('title')  →  Livewire $title  →  the SSOT sub-page label.
    // Priority matters: dashboard.overview's shortcut tile is labelled "Renew"
    // (it deep-links to ?tab=renewal) while the PAGE is the member dashboard —
    // so an explicit page title always wins over the tile label.
    $shellTitle = trim(html_entity_decode($__env->yieldContent('title'), ENT_QUOTES, 'UTF-8'));
    if ($shellTitle === '' && ! empty($title)) {
        $shellTitle = trim((string) $title);
    }
    if ($shellTitle === '') {
        $shellTitle = (string) (MemberShell::labelFor() ?? '');
    }

    // The hub (/you) is its own destination — only sub-pages get the back header.
    $isSubPage = MemberShell::isSubPage();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="overflow-x-clip">

@include('layouts.partials.public-head', ['phosphor' => true, 'titleFallback' => $shellTitle, 'private' => true])

<body class="bg-surface text-text antialiased overflow-x-hidden">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-brand-primary focus:px-4 focus:py-2 focus:text-white focus:shadow-lg">
        {{ __('common.skip_to_content') }}
    </a>

    <x-public.navigation />

    @if ($isSubPage)
        <x-you.page-header :title="$shellTitle" />
    @endif

    {{-- Sub-pages carry the page padding the admin shell's <main> used to give
         them (their bodies self-pad only horizontally at best). The hub renders
         its own full-bleed sections, so it opts out. --}}
    <main id="main-content" tabindex="-1" @class([
        'mx-auto w-full max-w-5xl px-4 py-6 md:px-8 md:py-8' => $isSubPage,
    ])>
        @hasSection('content')
            @yield('content')
        @elseif(isset($slot))
            {{ $slot }}
        @endif
    </main>

    {{-- Toast root. NOT optional: four of the shell's pages confirm their actions
         ONLY through a Livewire `notify` event — Invoices\Show (payment slip
         submitted), Profile\Form (profile updated), Support\TicketCenter (ticket
         created / reply sent) and Notifications\Feed (marked read). The listener
         is vanilla JS in resources/js/app.js keyed on [data-toast-root]; drop this
         component and every one of those confirmations silently disappears.
         layouts/dashboard renders the same component — this is why it is here and
         not on the public visitor layout (no public page dispatches `notify`). --}}
    <x-layout.toast-manager />

    {{-- The SAME public 5-tab bar the rest of the tenant site renders. It ships
         its own spacer, so no extra bottom padding is needed above. --}}
    <x-public.mobile-bottom-nav />

    @stack('scripts')
</body>

</html>
