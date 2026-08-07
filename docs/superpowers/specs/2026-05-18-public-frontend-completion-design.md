# Public Frontend Completion — Design

**Date:** 2026-05-18
**Scope:** The public-facing web frontend only. Logged-in member self-service
area (profile build-out, orphaned `User\*` Livewire components) is explicitly
out of scope.

## Problem

The public website has list pages that dead-end, and fully-built public pages
that no visitor can reach because they are absent from the navigation menu.

Audit findings:

- `/businesses` (public business directory index) exists, but there is **no
  public business detail page** — a visitor can browse the list and click
  nowhere.
- `/members` (public members directory) exists, but there is **no public
  member detail page** — same dead-end.
- `/recalls` and `/professionals` are fully built with list **and** detail
  pages, but are **absent from the public navigation menu**
  (`app/View/Components/Public/Navigation.php`), so they are undiscoverable.

The admin navigation is complete and is **not** in scope.

## Goals

1. Add a public business detail page.
2. Add a public member detail page, showing public-safe fields only.
3. Surface Business Directory, Professionals, and Recalls in the public nav.

## Non-Goals

- Member self-service profile build-out.
- Wiring the orphaned `User\Invoices|Documents|Downloads|Notifications|Support`
  Livewire components.
- Any admin-side change beyond the menu-config key registration in Goal 3.

## Delivery — three independent branches / worktrees

Each branch is independently shippable. Branch 3 is the smallest and lowest
risk; merge it first. Branches 1 and 2 touch disjoint files and parallelize
cleanly in separate worktrees. None of the three collide with the in-flight
business-directory-UI-overhaul or NCDA mobile work.

| Branch | Name | Risk |
| ------ | ---- | ---- |
| 1 | `feature/public-business-detail` | Medium — new page |
| 2 | `feature/public-member-detail` | Medium — new page + privacy boundary |
| 3 | `feature/public-nav-discovery` | Low — nav config only |

---

## Branch 1 — Public business detail page

### Route

`GET /businesses/{listing}` → name `public.business-directory.show`.

Registered inside the existing `module:business_directory` group in
`routes/tenant-web.php` (alongside the `/businesses` index at line ~186).

### Controller

`app/Http/Controllers/Web/PublicBusinessShowController.php` — single
`__invoke(BusinessListing $listing)`.

Returns 404 unless **all** hold:

- `$listing->status === 'active'`.
- The `business_directory.public_enabled` kill-switch is not `false`
  (same check the API's `BusinessDirectoryController` performs:
  `array_key_exists('public_enabled', $settings) && $settings['public_enabled'] === false` → blocked).

Eager-loads `category`, the location relations, the listing owner, and the
dynamic `BusinessListingFieldValue` rows (with their `BusinessListingFieldDefinition`).

### View

`resources/views/public/businesses/show.blade.php`, using `layouts/public`:

- Business name, category badge, status.
- Province / district / local level.
- Primary phone.
- Dynamic custom-field values (text / number / image), rendered per field
  definition type.
- Optional GPS map block when latitude/longitude are present.
- Bilingual; theme tokens; sharp edges — matches existing public detail pages
  (news/events/professionals show).

### Wire-up

The `Public\BusinessDirectory\Index` Livewire view: each business card links to
`route('public.business-directory.show', $listing)`.

### Tests (`tests/Feature`)

- Active listing → 200, renders business name.
- Pending / rejected / unlisted listing → 404.
- `business_directory` module disabled → 404 (middleware).
- `public_enabled = false` → 404.

---

## Branch 2 — Public member detail page

### Route

`GET /members/{member}` → name `public.members.show`.

Registered in the public route group (gated by the `cms_pages` module, matching
the `/members` index).

Route-model binding by `Member` id (consistent with `/notices/{notice}`).

### Controller

`app/Http/Controllers/Web/PublicMemberShowController.php` — single
`__invoke(Member $member)`.

**Visibility rule:** a member gets a public page **only if** they appear in the
same directory the `/members` list renders. The list is built by
`App\Services\PublicSite\MembersDirectory::fullDirectory($locale)`, which
returns board members, founding members, and membership groups. The controller
must reuse this scope (extend `MembersDirectory` with an `isPublic(Member)` /
`findPublic($id)` method rather than duplicating the query). Members not in that
set → 404.

### View

`resources/views/public/members/show.blade.php`, using `layouts/public`.

**Public-safe fields only:**

- Name, profile photo.
- Member type / category.
- Member code.
- Membership status.
- Join year (year only, not full date).
- Their business listing — only if one exists and its `status === 'active'` —
  linked to `public.business-directory.show` (from Branch 1; degrade gracefully
  if Branch 1 not yet merged — link is conditional on the route existing).

**Must NOT render:** phone, email, address, full date of birth, document data,
or any other PII.

### Wire-up

Member cards in `resources/views/public/members.blade.php` link to
`route('public.members.show', $member)`.

### Tests (`tests/Feature`)

- A board / founding / active member → 200, renders name + member code.
- The rendered HTML **does not contain** the member's phone, email, or address
  (assert absence — this is the privacy guarantee).
- A non-public member (e.g. pending, or a plain user) → 404.

---

## Branch 3 — Public nav discovery

### Change

In `app/View/Components/Public/Navigation.php`:

1. Add three entries to `$allNavLinks`:
   - Business Directory → `route('public.business-directory.index')`,
     `module => 'business_directory'`, position ~45.
   - Professionals → `route('public.professionals.index')`,
     `module => 'professionals'`, position ~46.
   - Recalls → `route('public.recalls.index')`,
     `module => 'recall_reporting'`, position ~48.
   (Confirm exact route names with `php artisan route:list` during
   implementation.)

2. Add matching keys to the `navKeyFromRoute()` map (`businesses`,
   `professionals`, `recalls`) so the admin menu-config editor
   (`cms.menu_config`) can reorder / hide them. If that editor enumerates a
   hardcoded key list, register the three new keys there too.

3. Add `nav.public.*` translation strings for all three labels in **both**
   `lang/en` and `lang/ne`.

The existing `$allNavLinks` filter already drops links whose module is
disabled, so module gating is automatic once the `module` key is set.

### Tests (`tests/Feature`)

- With each module enabled, the public nav contains the corresponding link.
- With a module disabled, its link is absent.

---

## Cross-cutting conventions

- Controller + Blade for the two new pages (read-only) — matches every other
  public detail page (news/events/professionals).
- Bilingual: all new strings in `lang/en` and `lang/ne`.
- Theme tokens, sharp edges — match existing public views.
- Branch naming: `feature/<slug>` per repo convention.
- Each branch: implement with tests, run `composer test`, then PR.

## Risks

- **Privacy regression on the member page.** Mitigation: the test asserting
  phone/email/address are absent from the HTML fails loudly if a future edit
  adds PII to the view.
- **Member route binding ambiguity.** `{member}` by id is unambiguous; if a
  prettier `member_code` slug is wanted later, that is a follow-up.
- **menu-config key list.** If the admin menu-config UI has a hardcoded key
  enumeration, the three new keys must be added there or admins cannot toggle
  them — verify during Branch 3.
