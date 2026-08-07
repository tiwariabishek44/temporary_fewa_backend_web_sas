# Facebook-Style Public Detail Pages — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesign the public business and member detail pages into a Facebook-profile-style layout (cover, avatar, header, content cards) and fix the SEO, breadcrumb, and image-rendering gaps.

**Architecture:** A new shared anonymous Blade component `<x-public.profile-header>` renders the cover + avatar + name + meta + actions for both pages. Each controller resolves cover/avatar image URLs, builds page-specific SEO data and a JSON-LD array, and passes them to its view. The public layout's `<x-seo.meta>` is wired to accept per-page overrides. The two views are rewritten to consume the header component and stack themed content cards.

**Tech Stack:** Laravel 12, Blade, Tailwind CSS 4, PHPUnit.

**Branch:** `feature/public-pages-fb-redesign` (worktree already created off `main`).

---

## File Structure

- **Create** `resources/views/components/public/profile-header.blade.php` — shared FB-style header.
- **Modify** `resources/views/layouts/public.blade.php` — per-page SEO override.
- **Modify** `app/Http/Controllers/Web/PublicBusinessShowController.php` — cover/avatar resolution, SEO, JSON-LD.
- **Modify** `app/Http/Controllers/Web/PublicMemberShowController.php` — SEO, JSON-LD.
- **Rewrite** `resources/views/public/businesses/show.blade.php`.
- **Rewrite** `resources/views/public/members/show.blade.php`.
- **Modify** `lang/en/business_directory.php`, `lang/ne/business_directory.php`.
- **Modify** `lang/en/members.php`, `lang/ne/members.php`.
- **Modify** `tests/Feature/BusinessDirectory/PublicBusinessShowTest.php`, `tests/Feature/Public/PublicMemberShowTest.php`.

---

### Task 0: Worktree setup

**Files:** none.

- [ ] **Step 1: Install dependencies**

The worktree is already created. A fresh worktree has no `vendor/`. Copy it from the main checkout (identical `composer.lock`) and regenerate the autoloader:

Run:
```bash
cp -a ../../vendor ./vendor 2>/dev/null || composer install --ignore-platform-reqs
composer dump-autoload
```
Expected: `vendor/` present, autoload files generated.

- [ ] **Step 2: Confirm the test databases exist**

`phpunit.xml` uses `lak_101` (tenant) + `lak_100` (central). Confirm both exist; create `lak_101` if missing:
```bash
mysql -udatabase_user -p'Suxen++' -h127.0.0.1 -e "CREATE DATABASE IF NOT EXISTS lak_101 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```
Expected: no error. `RefreshTwoDatabases` migrates them fresh per run.

No commit for this task.

---

### Task 1: Translation strings

**Files:**
- Modify: `lang/en/business_directory.php`, `lang/ne/business_directory.php`
- Modify: `lang/en/members.php`, `lang/ne/members.php`

- [ ] **Step 1: Add business directory strings**

In `lang/en/business_directory.php`, inside the existing `'public'` sub-array, add:

```php
        'breadcrumb_home' => 'Home',
        'breadcrumb_directory' => 'Business Directory',
        'call' => 'Call',
        'get_directions' => 'Get Directions',
        'about' => 'About',
        'details' => 'Details',
        'category' => 'Category',
        'location' => 'Location',
```

In `lang/ne/business_directory.php`, inside its `'public'` sub-array, add:

```php
        'breadcrumb_home' => 'गृह',
        'breadcrumb_directory' => 'व्यवसाय निर्देशिका',
        'call' => 'कल गर्नुहोस्',
        'get_directions' => 'बाटो हेर्नुहोस्',
        'about' => 'परिचय',
        'details' => 'विवरण',
        'category' => 'श्रेणी',
        'location' => 'स्थान',
```

- [ ] **Step 2: Add member strings**

In `lang/en/members.php`, inside the existing `'public'` sub-array, add:

```php
        'breadcrumb_home' => 'Home',
        'breadcrumb_members' => 'Members',
        'view_business' => 'View Business',
        'membership' => 'Membership',
        'membership_type' => 'Membership type',
```

In `lang/ne/members.php`, inside its `'public'` sub-array, add:

```php
        'breadcrumb_home' => 'गृह',
        'breadcrumb_members' => 'सदस्यहरू',
        'view_business' => 'व्यवसाय हेर्नुहोस्',
        'membership' => 'सदस्यता',
        'membership_type' => 'सदस्यता प्रकार',
```

- [ ] **Step 3: Lint and commit**

Run: `php -l lang/en/business_directory.php && php -l lang/ne/business_directory.php && php -l lang/en/members.php && php -l lang/ne/members.php`
Expected: "No syntax errors detected" for all four.

```bash
[ "$(git branch --show-current)" = "feature/public-pages-fb-redesign" ] || { echo "ABORT"; exit 1; }
git add lang/en/business_directory.php lang/ne/business_directory.php lang/en/members.php lang/ne/members.php
git commit -m "i18n(public): add strings for profile-style detail pages"
```

---

### Task 2: Shared profile-header component

**Files:**
- Create: `resources/views/components/public/profile-header.blade.php`

This is a presentational anonymous Blade component. It is exercised by the page feature tests in Tasks 4 and 5 (which assert breadcrumb + structure on the real pages), so it has no standalone test.

- [ ] **Step 1: Create the component**

```blade
@props([
    'cover' => null,
    'avatar' => null,
    'avatarShape' => 'circle',
    'name' => '',
    'breadcrumbs' => [],
])

@php
    $avatarRadius = $avatarShape === 'circle' ? 'rounded-full' : 'rounded-2xl';
    $initial = \Illuminate\Support\Str::of((string) $name)->trim()->substr(0, 1)->upper();
@endphp

<div class="mx-auto max-w-4xl px-4">
    @if (! empty($breadcrumbs))
        <nav aria-label="Breadcrumb" class="py-4">
            <ol class="flex flex-wrap items-center gap-2 text-sm text-text-muted">
                @foreach ($breadcrumbs as $crumb)
                    <li class="flex items-center gap-2">
                        @if (! empty($crumb['url']) && ! $loop->last)
                            <a href="{{ $crumb['url'] }}" class="transition hover:text-brand-primary">{{ $crumb['label'] }}</a>
                            <span aria-hidden="true" class="text-text-muted/60">/</span>
                        @else
                            <span class="font-medium text-text" aria-current="page">{{ $crumb['label'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
    @endif

    <div class="card overflow-hidden border border-border">
        <div class="h-44 w-full sm:h-60 @if (! $cover) bg-gradient-to-br from-brand-primary to-brand-secondary @else bg-cover bg-center @endif"
             @if ($cover) style="background-image: url('{{ $cover }}')" @endif
             role="img" aria-label="{{ $name }}"></div>

        <div class="px-5 pb-5 sm:px-7 sm:pb-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-end">
                    @if ($avatar)
                        <img src="{{ $avatar }}" alt="{{ $name }}"
                             class="-mt-14 h-28 w-28 border-4 border-white bg-white object-cover shadow-md sm:-mt-16 sm:h-32 sm:w-32 {{ $avatarRadius }}">
                    @else
                        <div class="-mt-14 flex h-28 w-28 items-center justify-center border-4 border-white bg-brand-primary text-4xl font-bold text-white shadow-md sm:-mt-16 sm:h-32 sm:w-32 {{ $avatarRadius }}">
                            {{ $initial }}
                        </div>
                    @endif
                    <div class="pb-1">
                        <h1 class="text-2xl font-bold text-text sm:text-3xl">{{ $name }}</h1>
                        @isset($subtitle)
                            <div class="mt-1 text-sm">{{ $subtitle }}</div>
                        @endisset
                    </div>
                </div>
                @isset($actions)
                    <div class="flex flex-wrap gap-2 pb-1">{{ $actions }}</div>
                @endisset
            </div>
            @isset($meta)
                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-border pt-4 text-sm text-text-muted">{{ $meta }}</div>
            @endisset
        </div>
    </div>
</div>
```

- [ ] **Step 2: Lint the Blade file compiles**

Run: `php artisan view:cache && php artisan view:clear`
Expected: `view:cache` completes with no compile error (it compiles every Blade file, including the new component).

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-pages-fb-redesign" ] || { echo "ABORT"; exit 1; }
git add resources/views/components/public/profile-header.blade.php
git commit -m "feat(public): add shared profile-header component"
```

---

### Task 3: Per-page SEO override in the layout

**Files:**
- Modify: `resources/views/layouts/public.blade.php` (the `<x-seo.meta />` line, ~line 28)

The layout currently renders `<x-seo.meta />` with no arguments, so every page gets route-default SEO. The `<x-seo.meta>` component already accepts `title`, `description`, `image` props. Wire them to optional view variables so pages that pass them override, and all other pages are unaffected.

- [ ] **Step 1: Replace the component call**

Change the line `<x-seo.meta />` to:

```blade
    <x-seo.meta :title="$seoTitle ?? null" :description="$seoDescription ?? null" :image="$seoImage ?? null" />
```

Because `$seoTitle`/`$seoDescription`/`$seoImage` are referenced with `?? null`, pages that do not pass them keep the current behaviour exactly.

- [ ] **Step 2: Verify the whole view layer still compiles**

Run: `php artisan view:cache && php artisan view:clear`
Expected: no compile errors.

- [ ] **Step 3: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-pages-fb-redesign" ] || { echo "ABORT"; exit 1; }
git add resources/views/layouts/public.blade.php
git commit -m "feat(public): let pages override SEO meta via view data"
```

---

### Task 4: Business detail page — controller + view

**Files:**
- Modify: `app/Http/Controllers/Web/PublicBusinessShowController.php`
- Rewrite: `resources/views/public/businesses/show.blade.php`
- Test: `tests/Feature/BusinessDirectory/PublicBusinessShowTest.php`

- [ ] **Step 1: Write the failing assertions**

Append these two methods to `tests/Feature/BusinessDirectory/PublicBusinessShowTest.php` (inside the class):

```php
    public function test_business_page_has_breadcrumb_and_seo(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $response = $this->get(route('public.business-directory.show', $listing));

        $response->assertOk()
            ->assertSee(__('business_directory.public.breadcrumb_directory'), false)
            ->assertSee('<meta name="description" content="', false);

        // Page-specific meta description must contain the business name.
        $this->assertMatchesRegularExpression(
            '/<meta name="description" content="[^"]*Everest Store[^"]*"/',
            $response->getContent(),
        );
    }

    public function test_business_page_emits_localbusiness_json_ld(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.business-directory.show', $listing))
            ->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"LocalBusiness"', false);
    }
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/BusinessDirectory/PublicBusinessShowTest.php --filter='breadcrumb_and_seo|json_ld'`
Expected: both FAIL — no breadcrumb text, no JSON-LD yet.

- [ ] **Step 3: Rewrite the controller**

Replace the body of `app/Http/Controllers/Web/PublicBusinessShowController.php` with:

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public per-business detail page at /businesses/{slug}.
 *
 * Read-only. 404 unless the listing is active AND the
 * business_directory.public_enabled kill switch is not explicitly false.
 * The module:business_directory middleware handles module gating.
 */
class PublicBusinessShowController extends Controller
{
    public function __invoke(BusinessListing $listing): View
    {
        abort_unless($listing->isActive(), Response::HTTP_NOT_FOUND);

        $directory = Settings::getArray('business_directory', []);
        if (array_key_exists('public_enabled', $directory) && $directory['public_enabled'] === false) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $listing->load([
            'category',
            'province',
            'district',
            'localLevel',
            'fieldValues.definition',
        ]);

        $locale = app()->getLocale();
        $localeKey = $locale === 'ne' ? 'name_ne' : 'name_en';

        // Public image custom-field values, keyed for cover/avatar resolution.
        $imageValues = $listing->fieldValues->filter(
            fn ($fv) => $fv->definition !== null
                && $fv->definition->is_public
                && $fv->definition->type === BusinessListingFieldDefinition::TYPE_IMAGE
                && $fv->value_image_path,
        );

        $matchImage = function (string ...$needles) use ($imageValues) {
            foreach ($imageValues as $fv) {
                $label = Str::lower((string) $fv->definition->label_en);
                foreach ($needles as $needle) {
                    if (Str::contains($label, $needle)) {
                        return $fv;
                    }
                }
            }

            return null;
        };

        $coverValue = $matchImage('banner', 'cover');
        $avatarValue = $matchImage('profile', 'logo');

        $coverUrl = $listing->banner_path
            ? Storage::disk('public')->url($listing->banner_path)
            : ($coverValue ? Storage::disk('public')->url($coverValue->value_image_path) : null);

        $avatarUrl = $avatarValue
            ? Storage::disk('public')->url($avatarValue->value_image_path)
            : null;

        // Custom fields consumed by the header are excluded from the Details card.
        $consumedIds = collect([$coverValue, $avatarValue])
            ->filter()
            ->pluck('id')
            ->all();

        $category = $listing->category
            ? ($listing->category->{$localeKey} ?: $listing->category->name_en)
            : null;
        $locationParts = array_filter([
            $listing->localLevel?->{$localeKey} ?: $listing->localLevel?->name_en,
            $listing->district?->{$localeKey} ?: $listing->district?->name_en,
            $listing->province?->{$localeKey} ?: $listing->province?->name_en,
        ]);
        $location = implode(', ', $locationParts);

        $description = trim(implode(' ', array_filter([
            $listing->business_name.($category ? ' — '.$category : '').'.',
            $location ? 'Located in '.$location.'.' : '',
            $listing->phone_primary ? 'Contact '.$listing->phone_primary.'.' : '',
        ])));

        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $listing->business_name,
            'telephone' => $listing->phone_primary ?: null,
            'address' => $location ? [
                '@type' => 'PostalAddress',
                'addressLocality' => $listing->localLevel?->name_en,
                'addressRegion' => $listing->province?->name_en,
                'addressCountry' => 'NP',
            ] : null,
            'geo' => ($listing->gps_lat && $listing->gps_lng) ? [
                '@type' => 'GeoCoordinates',
                'latitude' => (string) $listing->gps_lat,
                'longitude' => (string) $listing->gps_lng,
            ] : null,
        ], fn ($v) => $v !== null);

        return view('public.businesses.show', [
            'listing' => $listing,
            'category' => $category,
            'location' => $location,
            'coverUrl' => $coverUrl,
            'avatarUrl' => $avatarUrl,
            'consumedFieldValueIds' => $consumedIds,
            'seoTitle' => $listing->business_name,
            'seoDescription' => $description,
            'seoImage' => $coverUrl ?: $avatarUrl,
            'jsonLd' => $jsonLd,
        ]);
    }
}
```

- [ ] **Step 4: Rewrite the business view**

Replace `resources/views/public/businesses/show.blade.php` entirely with:

```blade
@extends('layouts.public')

@section('title', $listing->business_name)

@php
    use App\Models\BusinessListingFieldDefinition;
    use Illuminate\Support\Facades\Storage;

    $locale = app()->getLocale();
    $localeKey = $locale === 'ne' ? 'name_ne' : 'name_en';

    $detailFields = $listing->fieldValues
        ->filter(fn ($fv) => $fv->definition !== null
            && $fv->definition->is_public
            && ! in_array($fv->id, $consumedFieldValueIds, true));
@endphp

@push('head')
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="bg-surface py-6">
    <x-public.profile-header
        :cover="$coverUrl"
        :avatar="$avatarUrl"
        avatar-shape="rounded"
        :name="$listing->business_name"
        :breadcrumbs="[
            ['label' => __('business_directory.public.breadcrumb_home'), 'url' => route('public.home')],
            ['label' => __('business_directory.public.breadcrumb_directory'), 'url' => route('public.business-directory.index')],
            ['label' => $listing->business_name],
        ]">
        <x-slot:subtitle>
            @if ($category)
                <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">{{ $category }}</span>
            @endif
        </x-slot:subtitle>
        <x-slot:meta>
            @if ($location)
                <span class="inline-flex items-center gap-1">{{ $location }}</span>
            @endif
            @if ($listing->phone_primary)
                <span class="inline-flex items-center gap-1">{{ $listing->phone_primary }}</span>
            @endif
        </x-slot:meta>
        <x-slot:actions>
            @if ($listing->phone_primary)
                <a href="tel:{{ $listing->phone_primary }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">
                    {{ __('business_directory.public.call') }}
                </a>
            @endif
            @if ($listing->gps_lat && $listing->gps_lng)
                <a href="https://www.google.com/maps/search/?api=1&query={{ $listing->gps_lat }},{{ $listing->gps_lng }}"
                   target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 rounded-lg border border-border bg-white px-4 py-2 text-sm font-semibold text-text transition hover:border-brand-primary hover:text-brand-primary">
                    {{ __('business_directory.public.get_directions') }}
                </a>
            @endif
        </x-slot:actions>
    </x-public.profile-header>

    <div class="mx-auto mt-6 max-w-4xl space-y-6 px-4">
        <section class="card border border-border p-6">
            <h2 class="text-lg font-bold text-text">{{ __('business_directory.public.about') }}</h2>
            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                @if ($listing->phone_primary)
                    <div><dt class="text-text-muted">{{ __('business_directory.public.phone') }}</dt><dd class="text-text">{{ $listing->phone_primary }}</dd></div>
                @endif
                @if ($category)
                    <div><dt class="text-text-muted">{{ __('business_directory.public.category') }}</dt><dd class="text-text">{{ $category }}</dd></div>
                @endif
                @if ($location)
                    <div class="sm:col-span-2"><dt class="text-text-muted">{{ __('business_directory.public.location') }}</dt><dd class="text-text">{{ $location }}</dd></div>
                @endif
            </dl>
        </section>

        @if ($detailFields->isNotEmpty())
            <section class="card border border-border p-6">
                <h2 class="text-lg font-bold text-text">{{ __('business_directory.public.details') }}</h2>
                <dl class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @foreach ($detailFields as $fieldValue)
                        @php
                            $definition = $fieldValue->definition;
                            $label = $locale === 'ne' && $definition->label_ne ? $definition->label_ne : $definition->label_en;
                            $value = match ($definition->type) {
                                BusinessListingFieldDefinition::TYPE_NUMBER => $fieldValue->value_number !== null ? (float) $fieldValue->value_number : null,
                                BusinessListingFieldDefinition::TYPE_IMAGE => $fieldValue->value_image_path
                                    ? Storage::disk('public')->url($fieldValue->value_image_path) : null,
                                default => $fieldValue->value_text,
                            };
                        @endphp
                        @if (filled($value))
                            <div>
                                <dt class="text-sm text-text-muted">{{ $label }}</dt>
                                <dd class="mt-1 text-sm text-text">
                                    @if ($definition->type === BusinessListingFieldDefinition::TYPE_IMAGE)
                                        <img src="{{ $value }}" alt="{{ $label }}"
                                             class="aspect-video w-full max-w-xs rounded-lg border border-border object-cover">
                                    @else
                                        {{ $value }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            </section>
        @endif
    </div>
</div>
@endsection
```

- [ ] **Step 5: Run the full business test file**

Run: `php artisan test tests/Feature/BusinessDirectory/PublicBusinessShowTest.php`
Expected: all tests PASS (the original 4 + the 2 new). If `BusinessListingFactory` does not seed `banner_path`, the cover falls back to gradient — that is expected and the tests do not depend on a cover image.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-pages-fb-redesign" ] || { echo "ABORT"; exit 1; }
git add app/Http/Controllers/Web/PublicBusinessShowController.php resources/views/public/businesses/show.blade.php tests/Feature/BusinessDirectory/PublicBusinessShowTest.php
git commit -m "feat(business-directory): Facebook-style detail page with SEO + JSON-LD"
```

---

### Task 5: Member detail page — controller + view

**Files:**
- Modify: `app/Http/Controllers/Web/PublicMemberShowController.php`
- Rewrite: `resources/views/public/members/show.blade.php`
- Test: `tests/Feature/Public/PublicMemberShowTest.php`

- [ ] **Step 1: Write the failing assertions**

Append these methods to `tests/Feature/Public/PublicMemberShowTest.php` (inside the class — `publicMember()` helper already exists):

```php
    public function test_member_page_has_breadcrumb_and_seo(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $response = $this->get(route('public.members.show', $member->id));

        $response->assertOk()
            ->assertSee(__('members.public.breadcrumb_members'), false);

        $this->assertMatchesRegularExpression(
            '/<meta name="description" content="[^"]*Asha Sharma[^"]*"/',
            $response->getContent(),
        );
    }

    public function test_member_page_emits_person_json_ld(): void
    {
        $member = $this->publicMember(['name' => 'Asha Sharma']);

        $this->get(route('public.members.show', $member->id))
            ->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"Person"', false);
    }
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/Public/PublicMemberShowTest.php --filter='breadcrumb_and_seo|person_json_ld'`
Expected: both FAIL.

- [ ] **Step 3: Rewrite the controller**

Replace the body of `app/Http/Controllers/Web/PublicMemberShowController.php` with:

```php
<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;

class PublicMemberShowController extends Controller
{
    public function __invoke(int $id): View
    {
        $member = Member::publiclyListed()
            ->with(['user.businessListing', 'membershipType'])
            ->findOrFail($id);

        $name = $member->user?->name ?? __('members.directory.not_provided');
        $type = $member->membershipType?->name_en;
        $orgName = Settings::get('org.name_en', config('app.name'));

        $description = trim(
            $name.($type ? ', '.$type : '').' member of '.$orgName.'.'
        );

        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => $name,
            'jobTitle' => $type ?: null,
            'memberOf' => ['@type' => 'Organization', 'name' => $orgName],
            'image' => $member->profilePhotoUrl(),
        ], fn ($v) => $v !== null);

        return view('public.members.show', [
            'member' => $member,
            'seoTitle' => $name,
            'seoDescription' => $description,
            'seoImage' => $member->profilePhotoUrl(),
            'jsonLd' => $jsonLd,
        ]);
    }
}
```

- [ ] **Step 4: Rewrite the member view**

Replace `resources/views/public/members/show.blade.php` entirely with:

```blade
@extends('layouts.public')

@section('title', $member->user?->name ?? __('members.public.member'))

@php
    $locale = app()->getLocale();
    $name = $member->user?->name ?? __('members.directory.not_provided');
    $type = $member->membershipType
        ? ($locale === 'ne' && $member->membershipType->name_ne ? $member->membershipType->name_ne : $member->membershipType->name_en)
        : null;
    $listing = $member->user?->businessListing;
    $hasBusiness = $listing && $listing->status === \App\Models\BusinessListing::STATUS_ACTIVE;
@endphp

@push('head')
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="bg-surface py-6">
    <x-public.profile-header
        :cover="null"
        :avatar="$member->profilePhotoUrl()"
        avatar-shape="circle"
        :name="$name"
        :breadcrumbs="[
            ['label' => __('members.public.breadcrumb_home'), 'url' => route('public.home')],
            ['label' => __('members.public.breadcrumb_members'), 'url' => route('public.members')],
            ['label' => $name],
        ]">
        <x-slot:subtitle>
            @if ($type)
                <span class="text-sm font-medium text-brand-primary">{{ $type }}</span>
            @endif
        </x-slot:subtitle>
        <x-slot:meta>
            @if ($member->member_code)
                <span>{{ __('members.public.member_code') }}: <span class="text-text">{{ $member->member_code }}</span></span>
            @endif
            <span>{{ $member->is_active ? __('members.public.active') : __('members.public.inactive') }}</span>
            @if ($member->created_at)
                <span>{{ __('members.public.member_since') }} {{ $member->created_at->format('Y') }}</span>
            @endif
        </x-slot:meta>
        <x-slot:actions>
            @if ($hasBusiness && \Illuminate\Support\Facades\Route::has('public.business-directory.show'))
                <a href="{{ route('public.business-directory.show', $listing) }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">
                    {{ __('members.public.view_business') }}
                </a>
            @endif
        </x-slot:actions>
    </x-public.profile-header>

    <div class="mx-auto mt-6 max-w-4xl space-y-6 px-4">
        <section class="card border border-border p-6">
            <h2 class="text-lg font-bold text-text">{{ __('members.public.membership') }}</h2>
            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-text-muted">{{ __('members.public.member_code') }}</dt>
                    <dd class="text-text">{{ $member->member_code ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted">{{ __('members.public.status') }}</dt>
                    <dd class="text-text">{{ $member->is_active ? __('members.public.active') : __('members.public.inactive') }}</dd>
                </div>
                @if ($type)
                    <div>
                        <dt class="text-text-muted">{{ __('members.public.membership_type') }}</dt>
                        <dd class="text-text">{{ $type }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-text-muted">{{ __('members.public.member_since') }}</dt>
                    <dd class="text-text">{{ $member->created_at?->format('Y') ?? '—' }}</dd>
                </div>
            </dl>
        </section>

        @if ($hasBusiness)
            <section class="card border border-border p-6">
                <h2 class="text-lg font-bold text-text">{{ __('members.public.business') }}</h2>
                <p class="mt-3 text-sm">
                    @if (\Illuminate\Support\Facades\Route::has('public.business-directory.show'))
                        <a href="{{ route('public.business-directory.show', $listing) }}"
                           class="font-semibold text-brand-primary hover:underline">{{ $listing->business_name }}</a>
                    @else
                        <span class="font-semibold text-text">{{ $listing->business_name }}</span>
                    @endif
                </p>
            </section>
        @endif
    </div>
</div>
@endsection
```

- [ ] **Step 5: Run the full member test file**

Run: `php artisan test tests/Feature/Public/PublicMemberShowTest.php`
Expected: all tests PASS — the original 4 (including `test_member_page_hides_pii`) plus the 2 new. The PII test must still pass: the redesigned view renders no phone/email/address.

- [ ] **Step 6: Commit**

```bash
[ "$(git branch --show-current)" = "feature/public-pages-fb-redesign" ] || { echo "ABORT"; exit 1; }
git add app/Http/Controllers/Web/PublicMemberShowController.php resources/views/public/members/show.blade.php tests/Feature/Public/PublicMemberShowTest.php
git commit -m "feat(members): Facebook-style detail page with SEO + JSON-LD"
```

---

### Task 6: Full verification

**Files:** none.

- [ ] **Step 1: Run all five affected test files**

Run:
```bash
php artisan test tests/Feature/BusinessDirectory/PublicBusinessShowTest.php tests/Feature/Public/PublicMemberShowTest.php tests/Feature/Web/PublicNavDiscoveryTest.php tests/Unit/Models/MemberPublicScopeTest.php tests/Unit/Services/PublicSite/MembersDirectoryIdTest.php
```
Expected: all PASS.

- [ ] **Step 2: Confirm no Blade compile regressions**

Run: `php artisan view:cache && php artisan view:clear`
Expected: no errors.

---

## Self-Review

- **Spec coverage:**
  - Facebook-style layout (cover/avatar/header/cards) → Task 2 (component) + Tasks 4, 5 (views).
  - SEO meta description + OG → Task 3 (layout wiring) + controller `seoTitle/seoDescription/seoImage` in Tasks 4, 5.
  - JSON-LD `LocalBusiness` / `Person` → Tasks 4, 5.
  - Breadcrumb → component (Task 2), passed by both views.
  - Dynamic image fields constrained (`aspect-video object-cover`) → Task 4 view.
  - Member stays public-safe → Task 5 keeps the PII-absence test; new view renders no phone/email/address.
  - Tests for breadcrumb / page-specific description / JSON-LD → Tasks 4, 5.
- **Placeholder scan:** none — all code blocks are complete; Task 0 resolves the environment.
- **Type consistency:** `seoTitle/seoDescription/seoImage/jsonLd` view variables match between each controller, the layout (`?? null`), and the views. `BusinessListingFieldDefinition::TYPE_IMAGE/TYPE_NUMBER` constants match the existing view's usage. `<x-public.profile-header>` prop names (`cover`, `avatar`, `avatarShape`→`avatar-shape`, `name`, `breadcrumbs`) and slots (`subtitle`, `meta`, `actions`) match between Task 2 and the consumers in Tasks 4, 5.
