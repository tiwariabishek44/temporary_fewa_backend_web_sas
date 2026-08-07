# "You" Page Facebook-Style Redesign — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the public `/you` page into a Facebook-style member profile (cover banner + overlapping avatar + name/status + module-shortcut grid) and give desktop a top-nav profile dropdown — reusing existing infrastructure, for all tenants, guest and member.

**Architecture:** Almost entirely assembly of parts that already exist. Extract the already-built member hero into a shared Blade component and render it on `/you`; add one `MemberShortcuts` helper (single source of truth for the 6 shortcuts) consumed by both a new `/you` grid and a new desktop dropdown; route the already-built-but-unrouted member `TicketCenter`. No migration.

**Tech Stack:** Laravel 12, Livewire 3, Blade components, Tailwind CSS 4 (tenant design tokens), PHPUnit. Public pages have **no Alpine.js**.

## Global Constraints

- **Design tokens only** — `text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, `bg-surface`/`bg-surface-alt`, `text-status-success`/`text-status-warning`/`text-status-danger`. No hard-coded hex, no `dark:` utilities. Sharp/rounded per existing components.
- **Bilingual** — every user-facing string via `__('...')` with matching keys in `lang/en/*` and `lang/ne/*`.
- **No Alpine on public pages** — the public layout loads only `app.js`. Dropdowns use `<details>`/`:focus-within` + a small vanilla `@push('scripts')` snippet. Never `x-data`.
- **Per-tenant gating** — a shortcut/link appears only when `Route::has($route)` AND (`MenuTree::routeModule($route) === null` OR `Settings::isModuleEnabled($module)`). This mirrors `resources/views/components/public/app-bottom-nav.blade.php`.
- **Branch** — all work on `feature/you-page-facebook-redesign` (worktree `web/.worktrees/you-page`). Verify branch in the same bash invocation as every commit; stage explicit paths only (never `git add -A`/`.`).
- **Tenant tests** — member web routes require tenant context; copy the bootstrapping from the nearest existing member-dashboard feature test rather than inventing a harness.
- **NPR only; API-tester sync** if any `/api/v1/*` changes (this plan adds none).

---

## File Structure

**Create**
- `app/Support/Members/MemberShortcuts.php` — SSOT: ordered, gated list of member shortcuts. Pure PHP, no view.
- `resources/views/components/public/you-shortcuts.blade.php` — the `/you` icon grid (consumes `MemberShortcuts`).
- `resources/views/components/public/member-hero.blade.php` — shared hero markup (moved from the Livewire view).
- `app/View/Components/Public/MemberHero.php` — hero component class; self-resolves identity from `auth('web')->user()`.
- `resources/views/components/public/profile-menu.blade.php` — desktop authed dropdown (consumes `MemberShortcuts`); `<details>`-based, no Alpine.
- `tests/Feature/You/YouPageTest.php`, `tests/Unit/Members/MemberShortcutsTest.php`, `tests/Feature/Nav/NavbarActionsAuthedTest.php`, `tests/Feature/Support/MemberSupportRouteTest.php`.

**Modify**
- `routes/tenant-web.php` — add the member Support route.
- `resources/views/livewire/user/profile/member-hero.blade.php` — replace body with `<x-public.member-hero />` (dashboard hero unchanged visually).
- `resources/views/public/you.blade.php` — signed-in branch: hero + shortcut grid.
- `app/View/Components/Public/NavbarActions.php` — add `authed` mode (live path only).
- `resources/views/components/public/navbar-actions.blade.php` — render the profile dropdown in `authed` mode per variant.
- `lang/en/nav.php`, `lang/ne/nav.php` — shortcut + profile-menu labels.

---

## Task 1: Route the existing member Support ticket center

The member `TicketCenter` Livewire component, its `SupportTicketService`, and view all exist and are unrouted. Give it a member route so the Support shortcut has a destination. It renders full-page like the other member Livewire pages (e.g. `dashboard.invoices.index`), which set no explicit layout.

**Files:**
- Modify: `routes/tenant-web.php` (member auth group, beside `/dashboard/invoices` ~line 394)
- Test: `tests/Feature/Support/MemberSupportRouteTest.php`

**Interfaces:**
- Produces: route name `dashboard.support.index` → `App\Livewire\User\Support\TicketCenter`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Support;

// NOTE: copy the tenant bootstrapping (trait/setUp that boots a tenant and a
// member User on the `web` guard) from the nearest existing member-dashboard
// feature test, e.g. tests covering /dashboard/invoices or /you.
use Tests\TestCase;

class MemberSupportRouteTest extends TestCase
{
    public function test_member_route_is_registered(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('dashboard.support.index'));
    }

    public function test_signed_in_member_sees_ticket_center(): void
    {
        $user = $this->makeMemberUser();            // from the copied harness
        $this->actingAs($user, 'web')
            ->get(route('dashboard.support.index'))
            ->assertOk()
            ->assertSeeLivewire(\App\Livewire\User\Support\TicketCenter::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard.support.index'))->assertRedirect(route('login'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/Support/MemberSupportRouteTest.php`
Expected: FAIL — `Route [dashboard.support.index] not defined`.

- [ ] **Step 3: Add the route**

In `routes/tenant-web.php`, inside the same member-auth group that holds `dashboard.invoices.index` (~line 394), add:

```php
use App\Livewire\User\Support\TicketCenter;   // top-of-file use block

Route::get('/dashboard/support', TicketCenter::class)->name('dashboard.support.index');
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/Support/MemberSupportRouteTest.php`
Expected: PASS (all three).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git add routes/tenant-web.php tests/Feature/Support/MemberSupportRouteTest.php
git commit -m "feat(support): route member ticket center at /dashboard/support"
```

---

## Task 2: `MemberShortcuts` — single source of truth

One helper returns the ordered, per-tenant-gated list of member shortcuts. The `/you` grid (Task 3) and the desktop dropdown (Task 6) both consume it, so the menu is defined once.

**Files:**
- Create: `app/Support/Members/MemberShortcuts.php`
- Test: `tests/Unit/Members/MemberShortcutsTest.php`

**Interfaces:**
- Consumes: `App\Models\User`, `App\Support\Settings\Settings::isModuleEnabled()`, `App\Support\Cms\MenuTree::routeModule()`, `Illuminate\Support\Facades\Route::has()`.
- Produces: `MemberShortcuts::for(?User $user): array` — a list of `['key','route','icon','label','badge'=>?int]`, already filtered. `icon` is one of a fixed set the views switch on: `id-card|notifications|profile|invoices|renew|support`.

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Members;

use App\Support\Members\MemberShortcuts;
use Tests\TestCase;

class MemberShortcutsTest extends TestCase
{
    public function test_returns_only_registered_and_enabled_targets(): void
    {
        $user = $this->makeMemberUser();                 // copied harness
        $items = MemberShortcuts::for($user);

        $keys = array_column($items, 'key');
        // Profile is always present (no module gate, route always registered).
        $this->assertContains('profile', $keys);
        // Every returned item points at a registered route.
        foreach ($items as $item) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($item['route']), $item['route']);
        }
    }

    public function test_id_card_hidden_for_unverified_member(): void
    {
        $user = $this->makeUnverifiedUser();             // is_member=false or inactive member
        $keys = array_column(MemberShortcuts::for($user), 'key');
        $this->assertNotContains('id-card', $keys);
    }

    public function test_guest_gets_empty_list(): void
    {
        $this->assertSame([], MemberShortcuts::for(null));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/Members/MemberShortcutsTest.php`
Expected: FAIL — class `MemberShortcuts` not found.

- [ ] **Step 3: Implement the helper**

```php
<?php

namespace App\Support\Members;

use App\Models\User;
use App\Support\Cms\MenuTree;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for the signed-in member's "You" shortcuts.
 *
 * Rendered by <x-public.you-shortcuts> (the /you grid) and
 * <x-public.profile-menu> (the desktop navbar dropdown). Each candidate is
 * kept only when its route is registered AND its gating module (if any) is
 * enabled for the tenant — the same gate resources/views/components/public/
 * app-bottom-nav.blade.php uses. The ID Card entry additionally requires a
 * verified member (is_member && active member row).
 */
class MemberShortcuts
{
    /**
     * @return array<int, array{key:string,route:string,icon:string,label:string,badge:?int}>
     */
    public static function for(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $member = $user->member;
        $isVerified = (bool) $user->is_member && $member !== null && (bool) $member->is_active;

        $candidates = [
            ['key' => 'id-card',       'route' => 'dashboard.id-card',            'icon' => 'id-card',       'label' => __('nav.you.id_card'),       'verifiedOnly' => true],
            ['key' => 'notifications', 'route' => 'dashboard.notifications.index','icon' => 'notifications', 'label' => __('nav.you.notifications'), 'verifiedOnly' => false],
            ['key' => 'profile',       'route' => 'dashboard.profile.index',      'icon' => 'profile',       'label' => __('nav.you.profile'),       'verifiedOnly' => false],
            ['key' => 'invoices',      'route' => 'dashboard.invoices.index',     'icon' => 'invoices',      'label' => __('nav.you.invoices'),      'verifiedOnly' => false],
            ['key' => 'renew',         'route' => 'dashboard.overview',           'icon' => 'renew',         'label' => __('nav.you.renew'),         'verifiedOnly' => false, 'params' => ['tab' => 'renewal']],
            ['key' => 'support',       'route' => 'dashboard.support.index',      'icon' => 'support',       'label' => __('nav.you.support'),       'verifiedOnly' => false],
        ];

        $out = [];
        foreach ($candidates as $c) {
            if ($c['verifiedOnly'] && ! $isVerified) {
                continue;
            }
            if (! self::available($c['route'])) {
                continue;
            }
            $out[] = [
                'key' => $c['key'],
                'route' => $c['route'],
                'params' => $c['params'] ?? [],
                'icon' => $c['icon'],
                'label' => $c['label'],
                'badge' => null, // reserved: unread count wiring is a later enhancement
            ];
        }

        return $out;
    }

    /** Route registered AND its gating module (if any) enabled for the tenant. */
    private static function available(string $route): bool
    {
        if (! Route::has($route)) {
            return false;
        }
        $module = MenuTree::routeModule($route);

        return $module === null || Settings::isModuleEnabled($module);
    }
}
```

- [ ] **Step 4: Add the label keys**

In `lang/en/nav.php` add a `you` sub-array; mirror in `lang/ne/nav.php`:

```php
// lang/en/nav.php
'you' => [
    'id_card' => 'ID Card',
    'notifications' => 'Notifications',
    'profile' => 'Profile',
    'invoices' => 'Invoices',
    'renew' => 'Renew',
    'support' => 'Support',
    'menu' => 'Your account',
    'logout' => 'Log out',
],
```

```php
// lang/ne/nav.php  (Nepali)
'you' => [
    'id_card' => 'परिचयपत्र',
    'notifications' => 'सूचनाहरू',
    'profile' => 'प्रोफाइल',
    'invoices' => 'बिलहरू',
    'renew' => 'नवीकरण',
    'support' => 'सहयोग',
    'menu' => 'तपाईंको खाता',
    'logout' => 'लगआउट',
],
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Unit/Members/MemberShortcutsTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git add app/Support/Members/MemberShortcuts.php tests/Unit/Members/MemberShortcutsTest.php lang/en/nav.php lang/ne/nav.php
git commit -m "feat(you): MemberShortcuts SSOT for member you-page shortcuts"
```

---

## Task 3: `<x-public.you-shortcuts>` grid

Icon grid rendered below the hero on `/you`: 3 columns on mobile, 6 on desktop, using design tokens. Consumes `MemberShortcuts`.

**Files:**
- Create: `resources/views/components/public/you-shortcuts.blade.php`
- Test: covered by `tests/Feature/You/YouPageTest.php` (Task 5) — assert tiles render/hide.

**Interfaces:**
- Consumes: `MemberShortcuts::for(auth('web')->user())`.
- Produces: `<x-public.you-shortcuts />` (no props; self-resolves).

- [ ] **Step 1: Implement the component (anonymous Blade component)**

```blade
{{-- resources/views/components/public/you-shortcuts.blade.php
     Member shortcut grid for /you. Icons switch on the fixed MemberShortcuts
     icon keys. Tokens only; 3-up mobile / 6-up desktop. --}}
@php
    $items = \App\Support\Members\MemberShortcuts::for(auth()->guard('web')->user());
@endphp

@if (! empty($items))
    <nav aria-label="{{ __('nav.you.menu') }}" class="px-4 sm:px-6">
        <ul class="grid grid-cols-3 gap-3 sm:grid-cols-6">
            @foreach ($items as $item)
                <li>
                    <a href="{{ route($item['route'], $item['params'] ?? []) }}"
                       class="relative flex flex-col items-center gap-2 rounded-2xl border border-border bg-surface-alt px-2 py-4 text-center transition hover:border-brand-primary/40 hover:-translate-y-0.5">
                        @if (! empty($item['badge']))
                            <span class="absolute right-2 top-2 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-primary px-1 text-[10px] font-bold text-white">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                        @endif
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-primary/10 text-brand-primary">
                            <x-public.you-icon :name="$item['icon']" class="h-6 w-6" />
                        </span>
                        <span class="text-xs font-semibold text-text">{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
```

- [ ] **Step 2: Add the icon partial**

Create `resources/views/components/public/you-icon.blade.php` — a `@switch($name)` over the six keys (`id-card|notifications|profile|invoices|renew|support`), copying the inline SVG `<path>` markup already present in `resources/views/components/public/app-bottom-nav.blade.php` (`id-card` and `notifications` cases exist there verbatim; `profile`/`invoices`/`renew`/`support` use the Heroicons outline paths). Accept `{{ $attributes }}` for the class.

```blade
{{-- resources/views/components/public/you-icon.blade.php --}}
@props(['name'])
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" {{ $attributes }} aria-hidden="true">
    @switch($name)
        @case('id-card')       <rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8" cy="11" r="1.5"/><path stroke-linecap="round" d="M13 10h5M13 13h5M6 16h9"/> @break
        @case('notifications') <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.85 23.85 0 0 0 5.454-1.31A8.97 8.97 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.97 8.97 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.26 24.26 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/> @break
        @case('profile')       <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.1a7.5 7.5 0 0 1 15 0A17.9 17.9 0 0 1 12 21.75c-2.7 0-5.2-.6-7.5-1.65Z"/> @break
        @case('invoices')      <path stroke-linecap="round" stroke-linejoin="round" d="M9 6h6M9 9.75h6M9 13.5h3.75M6.75 3h10.5A1.5 1.5 0 0 1 18.75 4.5v16.25l-3-1.75-3 1.75-3-1.75-3.75 1.75V4.5A1.5 1.5 0 0 1 6.75 3Z"/> @break
        @case('renew')         <path stroke-linecap="round" stroke-linejoin="round" d="M16.02 9.35h4.58V4.77M3.4 14.65H8v4.58M19.35 8.6A8 8 0 0 0 5.5 5.8L3.4 7.6m17.2 8.8-2.1 1.8a8 8 0 0 1-13.85-2.8"/> @break
        @case('support')       <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 4.5a2.25 2.25 0 0 1 2.25 2.25v9A2.25 2.25 0 0 1 18.75 18H15l-3 3-3-3H5.25A2.25 2.25 0 0 1 3 15.75v-9A2.25 2.25 0 0 1 5.25 4.5h13.5Z"/> @break
    @endswitch
</svg>
```

- [ ] **Step 3: Commit** (verified after Task 5's smoke test proves rendering)

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git add resources/views/components/public/you-shortcuts.blade.php resources/views/components/public/you-icon.blade.php
git commit -m "feat(you): member shortcut grid component"
```

---

## Task 4: Extract the hero into `<x-public.member-hero>`

Move the existing hero markup out of the dashboard Livewire view into a shared Blade component that self-resolves identity from the web guard, so `/you` (public layout) and `/dashboard/profile` render the same hero. Display-only, no behavior change on the dashboard.

**Files:**
- Create: `app/View/Components/Public/MemberHero.php`, `resources/views/components/public/member-hero.blade.php`
- Modify: `resources/views/livewire/user/profile/member-hero.blade.php`
- Test: `tests/Feature/You/YouPageTest.php` asserts the dashboard hero still renders (regression) + component renders standalone.

**Interfaces:**
- Produces: `<x-public.member-hero />` (no props). Exposes to its view: `$name, $initials, $avatarUrl, $coverUrl, $memberCode, $membershipTypeName, $isVerified`.

- [ ] **Step 1: Create the component class** (lift the resolution from `App\Livewire\User\Profile\MemberHero::render()`)

```php
<?php

namespace App\View\Components\Public;

use App\Models\Member;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/** Shared Facebook-style member hero (cover + avatar + identity + status). */
class MemberHero extends Component
{
    public string $name;
    public string $initials;
    public ?string $avatarUrl;
    public ?string $coverUrl;
    public ?string $memberCode;
    public ?string $membershipTypeName;
    public bool $isVerified;

    public function __construct()
    {
        $user = Auth::guard('web')->user();
        /** @var Member|null $member */
        $member = $user?->member;
        $locale = app()->getLocale();

        $this->name = (string) ($user?->name ?? '');
        $this->initials = Str::of($this->name)->explode(' ')
            ->filter()->take(2)->map(fn ($p) => Str::substr($p, 0, 1))->implode('');
        $this->avatarUrl = $member?->profilePhotoUrl() ?? $user?->profilePhotoUrl();
        $this->coverUrl = $user?->profileBannerUrl();
        $this->memberCode = $member?->member_code;
        $this->membershipTypeName = $member?->membershipType
            ? ($member->membershipType->{'name_'.$locale} ?? $member->membershipType->name_en)
            : null;
        $this->isVerified = (bool) ($user?->is_member) && $member !== null && (bool) $member->is_active;
    }

    public function render(): View
    {
        return view('components.public.member-hero');
    }
}
```

- [ ] **Step 2: Move the markup**

Copy the **current** contents of `resources/views/livewire/user/profile/member-hero.blade.php` (the `<section>…</section>`, lines 11–97) verbatim into `resources/views/components/public/member-hero.blade.php`. It already references exactly `$coverUrl/$avatarUrl/$name/$initials/$memberCode/$membershipTypeName/$isVerified`, which the component now supplies.

- [ ] **Step 3: Point the Livewire view at the component**

Replace the body of `resources/views/livewire/user/profile/member-hero.blade.php` with a single root element (Livewire requires one root):

```blade
<div>
    <x-public.member-hero />
</div>
```

- [ ] **Step 4: Regression + standalone test**

Add to `tests/Feature/You/YouPageTest.php`:

```php
public function test_dashboard_profile_hero_still_renders(): void
{
    $user = $this->makeMemberUser();
    $this->actingAs($user, 'web')->get(route('dashboard.profile.index'))
        ->assertOk()
        ->assertSee($user->name);
}
```

Run: `php artisan test tests/Feature/You/YouPageTest.php`
Expected: PASS (dashboard hero unchanged).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git add app/View/Components/Public/MemberHero.php resources/views/components/public/member-hero.blade.php resources/views/livewire/user/profile/member-hero.blade.php tests/Feature/You/YouPageTest.php
git commit -m "refactor(you): extract member hero into shared x-public.member-hero"
```

---

## Task 5: Assemble the signed-in `/you` page

Replace the plain greeting in the signed-in branch with the hero + shortcut grid, keeping the existing ID card + account summary + actions below. Guest branch unchanged.

**Files:**
- Modify: `resources/views/public/you.blade.php` (signed-in branch, lines ~17–86)
- Test: `tests/Feature/You/YouPageTest.php`

- [ ] **Step 1: Write the smoke tests**

```php
public function test_member_you_page_shows_hero_and_shortcuts(): void
{
    $user = $this->makeMemberUser();
    $res = $this->actingAs($user, 'web')->get(route('public.you'))->assertOk();
    $res->assertSee($user->name);                       // hero
    $res->assertSee(__('nav.you.profile'));             // a shortcut tile
    $res->assertSee(route('dashboard.profile.index'), false);
}

public function test_guest_you_page_shows_login_card(): void
{
    $this->get(route('public.you'))->assertOk()->assertSee('login', false);
}

public function test_shortcut_hidden_when_module_disabled(): void
{
    // Disable the invoices/membership module for the tenant, then assert the
    // Invoices tile is absent. Use the same module-toggle helper the existing
    // module-gating tests use (Settings/tenant_module).
    $user = $this->makeMemberUser();
    $this->disableModuleForTenant('membership');        // copied helper
    $this->actingAs($user, 'web')->get(route('public.you'))
        ->assertDontSee(__('nav.you.invoices'));
}
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/You/YouPageTest.php`
Expected: FAIL — shortcut labels / hero not yet on `/you`.

- [ ] **Step 3: Edit the signed-in branch of `public/you.blade.php`**

Replace the current `<header>…</header>` greeting (and keep the ID card + account + actions) so the top of the signed-in `@if ($isAuthed)` section reads:

```blade
@if ($isAuthed)
    <section class="pb-10">
        <div class="mx-auto w-full max-w-2xl space-y-5">
            {{-- Facebook-style hero: cover + avatar + name + status --}}
            <x-public.member-hero />

            {{-- Shortcut grid (module-gated, SSOT) --}}
            <x-public.you-shortcuts />

            @if ($member)
                <div class="px-4 sm:px-6"><x-member-id-card :member="$member" :user="$user" /></div>
                {{-- existing Account summary card stays here, wrapped in px-4 sm:px-6 --}}
            @else
                {{-- existing "membership card will appear here" block stays --}}
            @endif

            {{-- existing actions (Manage profile & documents / Log out), wrapped in px-4 sm:px-6 --}}
        </div>
    </section>
@else
    {{-- guest branch unchanged --}}
@endif
```

Keep every existing element (id card, account `<dl>`, actions, logout form) — only the greeting header is replaced by the hero, and the shortcut grid is inserted. The banner is full-bleed (the hero owns its own edges); inner cards keep `px-4 sm:px-6`.

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test tests/Feature/You/YouPageTest.php`
Expected: PASS (member hero + shortcuts; guest login; module-gated hide).

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git add resources/views/public/you.blade.php tests/Feature/You/YouPageTest.php resources/views/components/public/you-shortcuts.blade.php resources/views/components/public/you-icon.blade.php
git commit -m "feat(you): Facebook-style /you — hero + shortcut grid"
```

---

## Task 6: Desktop top-nav authed profile dropdown

Add an `authed` mode to `NavbarActions` on the **live** path only (never in `resolveState()`, which the superadmin preview calls outside auth/tenant scope). When a member is signed in, the right slot shows avatar + name → a `<details>` dropdown of the same `MemberShortcuts` + logout, instead of Register/Login. No Alpine.

**Files:**
- Modify: `app/View/Components/Public/NavbarActions.php` (constructor only)
- Modify: `resources/views/components/public/navbar-actions.blade.php` (authed rendering per variant)
- Create: `resources/views/components/public/profile-menu.blade.php`
- Test: `tests/Feature/Nav/NavbarActionsAuthedTest.php`

**Interfaces:**
- Consumes: `MemberShortcuts::for()`, `auth('web')`.
- Produces: `$mode === 'authed'` + `$userName`, `$userAvatarUrl` on the component.

- [ ] **Step 1: Write the failing test**

```php
<?php
namespace Tests\Feature\Nav;

use App\View\Components\Public\NavbarActions;
use Tests\TestCase;

class NavbarActionsAuthedTest extends TestCase
{
    public function test_authed_member_gets_authed_mode(): void
    {
        $this->actingAs($this->makeMemberUser(), 'web');
        $this->assertSame('authed', (new NavbarActions('classic'))->mode);
    }

    public function test_guest_gets_cta_mode(): void
    {
        $this->assertSame('cta', (new NavbarActions('classic'))->mode);
    }

    public function test_preview_path_is_never_authed(): void
    {
        $this->actingAs($this->makeMemberUser(), 'web');
        // Pre-resolved (preview) state is used verbatim — auth must not override it.
        $c = new NavbarActions('classic', ['mode' => 'cta', 'hoursLabel' => '', 'daysLabel' => '']);
        $this->assertSame('cta', $c->mode);
    }
}
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/Nav/NavbarActionsAuthedTest.php`
Expected: FAIL — authed member still resolves `cta`.

- [ ] **Step 3: Add `authed` to the constructor** (live path only)

In `NavbarActions::__construct`, after the existing `$state` assignment, override for the live authed path:

```php
public string $userName = '';
public ?string $userAvatarUrl = null;

public function __construct(public string $variant = 'classic', ?array $resolved = null)
{
    $state = $resolved ?? self::resolveState();
    $this->mode = $state['mode'];
    $this->hoursLabel = $state['hoursLabel'];
    $this->daysLabel = $state['daysLabel'];

    // Live path only ($resolved === null): a signed-in member turns the slot
    // into the profile dropdown. The superadmin preview passes $resolved and is
    // never treated as authed.
    if ($resolved === null) {
        $user = \Illuminate\Support\Facades\Auth::guard('web')->user();
        if ($user !== null) {
            $this->mode = 'authed';
            $this->userName = (string) \Illuminate\Support\Str::of($user->name)->before(' ')->whenEmpty(fn () => \Illuminate\Support\Str::of($user->name));
            $this->userAvatarUrl = $user->member?->profilePhotoUrl() ?? $user->profilePhotoUrl();
        }
    }
}
```

- [ ] **Step 4: Add the `authed` rendering to the variant switch**

In `resources/views/components/public/navbar-actions.blade.php`, add an `authed` branch to the `centered`, `compact`, `mobile`, and `default` (classic) cases that renders the shared dropdown (variant tweaks the trigger classes only):

```blade
@if ($mode === 'authed')
    <x-public.profile-menu :variant="$variant" :user-name="$userName" :avatar-url="$userAvatarUrl" />
@elseif ($mode === 'cta')
    {{-- existing CTA markup for this variant --}}
@endif
```

- [ ] **Step 5: Create the dropdown partial** (`<details>`, no Alpine)

```blade
{{-- resources/views/components/public/profile-menu.blade.php --}}
@props(['variant' => 'classic', 'userName' => '', 'avatarUrl' => null])
@php $items = \App\Support\Members\MemberShortcuts::for(auth()->guard('web')->user()); @endphp

<details class="group relative" data-profile-menu>
    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full border border-border bg-surface-alt py-1 pl-3 pr-1.5 text-sm font-semibold text-text">
        <span>{{ $userName }}</span>
        <span class="flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-brand-primary/10 text-brand-primary">
            @if ($avatarUrl)
                <img src="{{ $avatarUrl }}" alt="" class="h-full w-full object-cover">
            @else
                <x-public.you-icon name="profile" class="h-5 w-5" />
            @endif
        </span>
    </summary>

    <div class="absolute right-0 z-30 mt-2 w-60 rounded-2xl border border-border bg-surface p-2 shadow-lg">
        <a href="{{ route('public.you') }}" class="mb-1 block rounded-xl px-3 py-2 text-sm font-semibold text-text hover:bg-surface-alt">{{ __('nav.you.menu') }}</a>
        <div class="my-1 h-px bg-border"></div>
        @foreach ($items as $item)
            <a href="{{ route($item['route'], $item['params'] ?? []) }}" class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium text-text hover:bg-surface-alt">
                <x-public.you-icon :name="$item['icon']" class="h-5 w-5 text-text-muted" />
                {{ $item['label'] }}
            </a>
        @endforeach
        <div class="my-1 h-px bg-border"></div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold text-status-danger hover:bg-status-danger/5">
                <x-public.you-icon name="support" class="h-5 w-5" />{{ __('nav.you.logout') }}
            </button>
        </form>
    </div>
</details>

@pushOnce('scripts')
<script>
// Close any open <details data-profile-menu> on outside-click or Escape (no Alpine on public pages).
document.addEventListener('click', function (e) {
    document.querySelectorAll('details[data-profile-menu][open]').forEach(function (d) {
        if (!d.contains(e.target)) d.removeAttribute('open');
    });
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details[data-profile-menu][open]').forEach(function (d) { d.removeAttribute('open'); });
});
</script>
@endPushOnce
```

- [ ] **Step 6: Run to verify pass**

Run: `php artisan test tests/Feature/Nav/NavbarActionsAuthedTest.php`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git add app/View/Components/Public/NavbarActions.php resources/views/components/public/navbar-actions.blade.php resources/views/components/public/profile-menu.blade.php tests/Feature/Nav/NavbarActionsAuthedTest.php
git commit -m "feat(nav): desktop authed profile dropdown (no Alpine)"
```

---

## Task 7: Full-suite gate + manual browser verify

- [ ] **Step 1: Run the whole suite**

Run: `composer test`
Expected: green (new tests + no regressions).

- [ ] **Step 2: Manual/browser verify** (per repo convention — real tenant host)

Load a tenant locally (see `reference_run_tenant_site_locally`), then verify on both widths:
- Mobile: bottom-nav **You** → `/you` shows hero (cover/gradient + overlapping avatar + name + status) + 3-up shortcut grid; guest → login card.
- Desktop: top-right avatar → dropdown opens, lists the shortcuts + logout, closes on outside-click/Esc; guest → Register/Login unchanged.
- Toggle a module off for the tenant → its tile + dropdown row disappear.
- Switch locale en/ne → labels translate.

- [ ] **Step 3: Push branch + open PR** (confirm at the merge/deploy gate — do not deploy without approval)

```bash
[ "$(git branch --show-current)" = "feature/you-page-facebook-redesign" ] || { echo ABORT; exit 1; }
git push -u origin feature/you-page-facebook-redesign
```

---

## Self-Review (completed by planner)

- **Spec coverage:** Hero on /you (T4/T5) ✓ · shortcut grid SSOT (T2/T3) ✓ · desktop dropdown (T6) ✓ · member support page = route existing TicketCenter (T1) ✓ · module gating reuse (T2) ✓ · no migration ✓ · bilingual (T2 labels) ✓ · tests (each task) ✓.
- **Types:** `MemberShortcuts::for(?User): array` with `key/route/params/icon/label/badge` used identically in T3 grid + T6 dropdown. Hero component exposes the same 7 vars the moved markup already reads. `NavbarActions` gains `mode='authed'`, `$userName`, `$userAvatarUrl` — consumed by the `authed` view branch.
- **Placeholders:** none — the only deferred item is the notification `badge` count (explicitly reserved `null`, not required for v1).
- **Open risk flagged for implementers:** the tenant-context test harness (`makeMemberUser`, `disableModuleForTenant`) must be copied from the nearest existing member-dashboard feature test, not invented.
