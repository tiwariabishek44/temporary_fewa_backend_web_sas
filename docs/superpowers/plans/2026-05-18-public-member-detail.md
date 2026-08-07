# Public Member Detail Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a public per-member detail page at `/members/{id}` showing public-safe profile fields only, linked from the `/members` directory list.

**Architecture:** Read-only page following the public-page pattern (`Public*Controller` + Blade extending `layouts.public`). A `Member::scopePubliclyListed()` query scope encodes "who gets a public page" — mirroring the visibility filter `MembersDirectory::membershipGroups()` already uses (active member, active non-excluded membership type, has a user or membership request). The controller resolves the member through that scope or 404s. The view renders only public-safe fields; a test asserts PII is absent. Board and founding members are out of scope — they are separate models shown inline on the list.

**Tech Stack:** Laravel 12, Blade, Tailwind 4, PHPUnit.

**Branch:** `feature/public-member-detail`

**Worktree:** This plan runs in its own git worktree off `main`. Create it with the `superpowers:using-git-worktrees` skill before starting.

---

### Task 0: Confirm Member model shape

**Files:**
- Inspect only: `app/Models/Member.php`, `app/Models/User.php`, `app/Services/PublicSite/MembersDirectory.php`

- [ ] **Step 1: Record the facts**

Confirm and note: `Member` has `membershipType()`, `user()`, `latestMembershipRequest()` relations, a `member_code` column, an `is_active` boolean, and a `profilePhotoUrl(): string` method. Confirm `User` has `businessListing(): HasOne` (it does — `app/Models/User.php:96`). Confirm the `membershipGroups()` filter in `MembersDirectory` excludes membership types whose `code_numeric` is in `['33', '_DF_']`. These facts drive Tasks 1-3. No commit.

---

### Task 1: `publiclyListed` query scope on Member

**Files:**
- Modify: `app/Models/Member.php`
- Test: `tests/Unit/Models/MemberPublicScopeTest.php` (create)

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit\Models;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberPublicScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_member_with_user_is_publicly_listed(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => true,
        ]);

        $this->assertTrue(Member::publiclyListed()->whereKey($member->id)->exists());
    }

    public function test_inactive_member_is_not_publicly_listed(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => false,
        ]);

        $this->assertFalse(Member::publiclyListed()->whereKey($member->id)->exists());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=MemberPublicScopeTest`
Expected: FAIL — `publiclyListed` scope does not exist.

- [ ] **Step 3: Add the scope**

Add to `app/Models/Member.php` (ensure `use Illuminate\Database\Eloquent\Builder;` is imported):

```php
    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereHas('membershipType', function (Builder $type): void {
                $type->where('is_active', true)
                    ->where(function (Builder $inner): void {
                        $inner->whereNull('code_numeric')
                            ->orWhereNotIn('code_numeric', ['33', '_DF_']);
                    });
            })
            ->where(function (Builder $has): void {
                $has->whereHas('user', fn (Builder $u) => $u->where('is_active', true))
                    ->orWhereHas('latestMembershipRequest');
            });
    }
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=MemberPublicScopeTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-member-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Models/Member.php tests/Unit/Models/MemberPublicScopeTest.php
git commit -m "feat(members): add publiclyListed query scope"
```

---

### Task 2: Expose member id in the directory output

**Files:**
- Modify: `app/Services/PublicSite/MembersDirectory.php` (the `membershipGroups()` member `->map()` closure)

- [ ] **Step 1: Write the failing test**

`tests/Unit/Services/PublicSite/MembersDirectoryIdTest.php` (create):

```php
<?php

namespace Tests\Unit\Services\PublicSite;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\PublicSite\MembersDirectory;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembersDirectoryIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_group_members_carry_their_id(): void
    {
        Cache::flush();
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true, 'name' => 'Asha Sharma']);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => true,
        ]);

        $directory = app(MembersDirectory::class)->fullDirectory('en');
        $allMembers = collect($directory['membership_groups'])->flatMap(fn ($g) => $g['members']);

        $this->assertTrue($allMembers->contains(fn ($m) => ($m['id'] ?? null) === $member->id));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=MembersDirectoryIdTest`
Expected: FAIL — member arrays have no `id` key.

- [ ] **Step 3: Add `id` to the member array**

In `MembersDirectory::membershipGroups()`, inside the `->map(function (Member $member) ...)` closure that returns the per-member array, add `'id' => $member->id,` as the first key:

```php
                            return [
                                'id' => $member->id,
                                'name' => $member->user?->name ?? $latestRequest?->name,
                                // ... existing keys unchanged ...
                            ];
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=MembersDirectoryIdTest`
Expected: PASS.

- [ ] **Step 5: Run the existing directory test for regressions**

Run: `php artisan test --filter=MembersDirectoryTest`
Expected: PASS. If a test does an exact-array assertion that now fails on the extra key, update that assertion to include `id`.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-member-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add app/Services/PublicSite/MembersDirectory.php tests/Unit/Services/PublicSite/MembersDirectoryIdTest.php
git commit -m "feat(members): expose member id in public directory output"
```

---

### Task 3: Route + controller

**Files:**
- Create: `app/Http/Controllers/Web/PublicMemberShowController.php`
- Modify: `routes/tenant-web.php` (public route group, near the `/members` route ~line 107)
- Test: `tests/Feature/Public/PublicMemberShowTest.php` (create)

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature\Public;

use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicMemberShowTest extends TestCase
{
    use RefreshDatabase;

    private function publicMember(array $userAttrs = []): Member
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(array_merge(['is_active' => true], $userAttrs));

        return Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => true,
            'member_code' => 'OMS-2026-001',
        ]);
    }

    public function test_public_member_page_renders(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $this->get(route('public.members.show', $member->id))
            ->assertOk()
            ->assertSee('Asha Sharma', false)
            ->assertSee('OMS-2026-001', false);
    }

    public function test_member_page_hides_pii(): void
    {
        $member = $this->publicMember([
            'name' => 'Asha Sharma',
            'email' => 'asha.secret@example.com',
            'phone' => '9800000001',
            'user_address' => 'Secret House 42',
        ]);

        $this->get(route('public.members.show', $member->id))
            ->assertOk()
            ->assertDontSee('asha.secret@example.com', false)
            ->assertDontSee('9800000001', false)
            ->assertDontSee('Secret House 42', false);
    }

    public function test_inactive_member_returns_404(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_active' => false,
        ]);

        $this->get(route('public.members.show', $member->id))->assertNotFound();
    }
}
```

> Confirm `User` has `email`, `phone`, and `user_address` columns; if the phone column is named differently, set whatever the real column is and assert on that value.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=PublicMemberShowTest`
Expected: FAIL — route `public.members.show` not defined.

- [ ] **Step 3: Add the route**

In `routes/tenant-web.php`, in the same public group as `public.members` (the `cms_pages`-gated group around line 107), after the `/members` route add:

```php
    Route::get('/members/{id}', \App\Http\Controllers\Web\PublicMemberShowController::class)
        ->whereNumber('id')->name('public.members.show');
```

- [ ] **Step 4: Write the controller**

`app/Http/Controllers/Web/PublicMemberShowController.php`:

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Contracts\View\View;

class PublicMemberShowController extends Controller
{
    public function __invoke(int $id): View
    {
        $member = Member::publiclyListed()
            ->with(['user.businessListing', 'membershipType'])
            ->findOrFail($id);

        return view('public.members.show', ['member' => $member]);
    }
}
```

- [ ] **Step 5: Run test to verify status checks pass**

Run: `php artisan test --filter=PublicMemberShowTest`
Expected: `test_inactive_member_returns_404` PASSES. The render/PII tests still FAIL — no view yet.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-member-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add routes/tenant-web.php app/Http/Controllers/Web/PublicMemberShowController.php tests/Feature/Public/PublicMemberShowTest.php
git commit -m "feat(members): add public member show route + controller"
```

---

### Task 4: The detail view

**Files:**
- Create: `resources/views/public/members/show.blade.php`
- Modify: `lang/en/members.php`, `lang/ne/members.php`

- [ ] **Step 1: Write the view**

Public-safe fields only — name, photo, membership type, member code, status, join year, and the member's active business listing if any. **No phone, email, or address.** Follow `resources/views/public/members.blade.php` styling (theme tokens, `card`, sharp edges).

```blade
@extends('layouts.public')

@section('title', $member->user?->name ?? __('members.public.member'))

@section('content')
<div class="mx-auto max-w-2xl px-4 py-10 space-y-6">
    <a href="{{ route('public.members') }}" class="text-sm font-semibold text-brand-primary">&larr; {{ __('members.public.back_to_members') }}</a>

    <article class="card border border-border p-6">
        <div class="flex items-center gap-5">
            <img src="{{ $member->profilePhotoUrl() }}" alt="{{ $member->user?->name }}"
                 class="h-24 w-24 object-cover border border-border">
            <div>
                <h1 class="text-2xl font-bold text-text">{{ $member->user?->name ?? __('members.directory.not_provided') }}</h1>
                @if ($member->membershipType)
                    <p class="mt-1 text-sm text-brand-primary">{{ $member->membershipType->name_en }}</p>
                @endif
            </div>
        </div>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm mt-6 border-t border-border pt-5">
            <div>
                <dt class="text-text-muted">{{ __('members.public.member_code') }}</dt>
                <dd class="text-text">{{ $member->member_code ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-text-muted">{{ __('members.public.status') }}</dt>
                <dd class="text-text">{{ $member->is_active ? __('members.public.active') : __('members.public.inactive') }}</dd>
            </div>
            <div>
                <dt class="text-text-muted">{{ __('members.public.member_since') }}</dt>
                <dd class="text-text">{{ $member->created_at?->format('Y') }}</dd>
            </div>
        </dl>

        @php $listing = $member->user?->businessListing; @endphp
        @if ($listing && $listing->status === \App\Models\BusinessListing::STATUS_ACTIVE)
            <div class="border-t border-border pt-5 mt-5">
                <dt class="text-text-muted text-sm">{{ __('members.public.business') }}</dt>
                <dd class="text-text">
                    @if (\Illuminate\Support\Facades\Route::has('public.business-directory.show'))
                        <a href="{{ route('public.business-directory.show', $listing) }}"
                           class="font-semibold text-brand-primary">{{ $listing->business_name }}</a>
                    @else
                        <span class="font-semibold">{{ $listing->business_name }}</span>
                    @endif
                </dd>
            </div>
        @endif
    </article>
</div>
@endsection
```

> The `Route::has()` guard lets this page work whether or not the `feature/public-business-detail` branch has merged yet.

- [ ] **Step 2: Add translation strings**

In `lang/en/members.php`, add a `'public'` sub-array (create if absent):

```php
    'public' => [
        'member' => 'Member',
        'back_to_members' => 'Back to members',
        'member_code' => 'Member code',
        'status' => 'Status',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'member_since' => 'Member since',
        'business' => 'Business',
    ],
```

Nepali equivalents in `lang/ne/members.php`:

```php
    'public' => [
        'member' => 'सदस्य',
        'back_to_members' => 'सदस्यहरूमा फर्कनुहोस्',
        'member_code' => 'सदस्य कोड',
        'status' => 'स्थिति',
        'active' => 'सक्रिय',
        'inactive' => 'निष्क्रिय',
        'member_since' => 'सदस्य भएको',
        'business' => 'व्यवसाय',
    ],
```

- [ ] **Step 3: Run test to verify it passes**

Run: `php artisan test --filter=PublicMemberShowTest`
Expected: all tests PASS — including `test_member_page_hides_pii`.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-member-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add resources/views/public/members/show.blade.php lang/en/members.php lang/ne/members.php
git commit -m "feat(members): add public member detail view"
```

---

### Task 5: Link from the members directory list

**Files:**
- Modify: `resources/views/public/members.blade.php` (the membership-group member loop, `@foreach ($items as $member)` ~line 178)

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/Public/PublicMemberShowTest.php`:

```php
    public function test_members_list_links_to_member_page(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $this->get(route('public.members'))
            ->assertOk()
            ->assertSee(route('public.members.show', $member->id), false);
    }
```

Run: `php artisan test --filter=test_members_list_links_to_member_page`
Expected: FAIL.

- [ ] **Step 2: Make membership-group member cards link**

In `resources/views/public/members.blade.php`, inside `@foreach ($items as $member)` (~line 178), wrap the per-member card block in an anchor, guarded so a missing id degrades gracefully:

```blade
@if (isset($member['id']))
    <a href="{{ route('public.members.show', $member['id']) }}" class="block">
        {{-- existing per-member card markup --}}
    </a>
@else
    {{-- existing per-member card markup --}}
@endif
```

Do **not** add links to the board (`$boardMembers`, ~line 33) or founding (`$foundingMembers`, ~line 72) loops — those are out of scope.

- [ ] **Step 3: Run test to verify it passes**

Run: `php artisan test --filter=PublicMemberShowTest`
Expected: all tests PASS.

- [ ] **Step 4: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-member-detail" ] || { echo "ABORT: wrong branch"; exit 1; }
git add resources/views/public/members.blade.php tests/Feature/Public/PublicMemberShowTest.php
git commit -m "feat(members): link directory list cards to member detail page"
```

---

### Task 6: Full test run

- [ ] **Step 1: Run the suite**

Run: `composer test`
Expected: PASS. Fix any failure before opening a PR.

---

## Self-Review

- **Spec coverage:** Branch 2 — public member route + controller, `publiclyListed` visibility scope mirroring the directory filter, public-safe view, the PII-absence test (the privacy guarantee), 404 for non-public members, and list linking are all covered. The directory-output `id` exposure (Task 2) is the prerequisite the spec called out as "extend `MembersDirectory`".
- **Placeholders:** none. Task 0 confirms model shape before later tasks depend on it.
- **Type consistency:** `Member::publiclyListed()` scope, `public.members.show` route name, and `User::businessListing` relation are referenced consistently across scope, controller, view, and tests. The view's business-listing link uses `Route::has()` so it is independent of the `feature/public-business-detail` merge order.
