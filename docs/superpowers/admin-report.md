# Activities Module Admin Surface — Implementation Report

**Branch:** `feature/activities-admin`  
**Worktree:** `.worktrees/feat-act-admin`  
**Date:** 2026-06-19  
**Status:** All tasks COMPLETE — 25/25 tests passing

---

## Summary

Tasks 7, 8, 9 of the Activities module admin surface are implemented and
fully tested. Foundation components (models, migrations, ActivityService,
StoresActivityImages, routes) were pre-shipped in the foundation phase.

---

## Task 7: ActivitiesPage + CategoriesPage

### Files created/replaced
- `app/Livewire/Admin/Activities/ActivitiesPage.php` — replaced stub
- `app/Livewire/Admin/Activities/CategoriesPage.php` — replaced stub
- `resources/views/livewire/admin/activities/activities-page.blade.php` — new
- `resources/views/livewire/admin/activities/categories-page.blade.php` — new
- `tests/Feature/Activities/Admin/ActivitiesPageTest.php` — new (7 tests)
- `tests/Feature/Activities/Admin/CategoriesPageTest.php` — new (6 tests)
- `lang/en/activities.php` — extended with all view keys

### Test results
- RED before implementation: 13 failed (view not found)
- GREEN after: **13/13 passing**

### Implementation notes
- `ActivitiesPage` mirrors `ServicesPage`: `WithPagination`, `mount()` 403-gates
  on `activities.view`, `delete()` and `togglePublished()` gate on
  `activities.manage`. Added `categoryFilter` property + `updatedCategoryFilter`
  for live category filtering.
- `CategoriesPage` is a direct clone of `Services/CategoriesPage` adapted for
  `ActivityCategory` model. Added `generateSlug()` (unique slug from name_en)
  for `create` path since `activity_categories.slug` is `unique()` and required.
- Design tokens: `text-text`, `text-text-muted`, `border-border`,
  `bg-brand-primary` — sharp edges, no `dark:` variants.
- Commit SHA: `067d4389`

---

## Task 8: ActivityForm

### Files created/replaced
- `app/Livewire/Admin/Activities/ActivityForm.php` — replaced stub
- `resources/views/livewire/admin/activities/activity-form.blade.php` — new
- `tests/Feature/Activities/Admin/ActivityFormTest.php` — new (8 tests)

### Test results
- RED before implementation: 8 failed (view not found)
- GREEN after: **8/8 passing**

### Implementation notes
- `ActivityForm` uses `WithFileUploads` + `StoresActivityImages` trait from
  the foundation (`app/Support/Activities/StoresActivityImages.php`).
- Banner: single `$bannerUpload`, validated 8 MB max via `updatedBannerUpload`.
- Gallery: `$galleryUploads[]` array, stored via `storeGalleryUploads()`, merged
  with existing `$galleryRows` on save. Per-row caption_en/ne + remove button.
- Member tagger: `$tags[]` array with `['member_id', 'name', 'sort_order']`.
  Member search via `getSearchedMembersProperty()` — debounced 300ms, minimum
  2 chars, uses `Member::whereHas('user', ...)` with `->with('user')`.
  `selectMember()` sets `member_id` + `name` on the tag row.
  Free-text entry when no member selected.
- `save()`: calls `ActivityService::save()` with `photos` (from `$galleryRows`)
  and `members` (filtered tags, skipping empty rows).
- Edit hydration: `mount(?int $activityId)` loads `Activity::with(['photos',
  'members.member.user'])`, populates all scalar fields, gallery rows, and tags.
- Commit SHA: `4c01a2a8`

---

## Task 9: HTTP Smoke Tests

### Files created
- `tests/Feature/Activities/Admin/ActivitiesAdminSmokeTest.php` — new (4 tests)

### Test results
- First run: 3 failed (404 — module middleware blocked non-tenant context)
- Fix: added `CheckModuleEnabled::class` to `withoutMiddleware` array
- GREEN after: **4/4 passing**

### Implementation notes
- Pattern mirrors `AdminCreateRoutesTest` and `AdminPageTitlesTest`:
  bypass `PreventAccessFromCentralDomains`, `InitializeTenancyByDomainOrSubdomain`,
  and `CheckModuleEnabled` since test environment has no tenant context.
- Seeds `RolesAndPermissionsSeeder` so superadmin role exists.
- Tests: index, create, edit (with real activity), categories — all return HTTP 200.
- Catches layout-500 and mount-param 404 that `Livewire::test()` misses
  (per `livewire_fullpage_testing_gap` memory note).
- Commit SHA: `0684f46f`

---

## Combined test run

```
Tests: 25 passed (41 assertions)
Duration: ~34s (first run ~32s migrate:fresh)
```

- Task 7: 13/13
- Task 8: 8/8
- Task 9: 4/4

---

## Reference-file deviations

1. **CategoriesPage.save() generates slug** — `activity_categories.slug` is NOT
   NULL unique (per migration), but the Services equivalent (`service_categories`)
   has no slug column. Added `generateSlug()` to CategoriesPage to auto-generate
   slugs on create. This is required by the schema; not a deviation from spec but
   not called out in the brief since briefs only mentioned the Services pattern.

2. **ActivityForm uses `getSearchedMembersProperty()`** — computed property pattern
   instead of a separate `searchMembers(string $term)` action. Both work the same
   way in Livewire 3; the computed property approach avoids a separate action call.

3. **Smoke tests bypass CheckModuleEnabled** — the briefs said "module enabled,
   admin has all 3 perms" but the `CheckModuleEnabled` middleware calls `tenant()`
   which is `null` in the test environment (no tenancy context).  Bypassing the
   middleware is the correct pattern (confirmed by `AdminCreateRoutesTest`,
   `MedicineMetaTest`, etc.) and still achieves the goal of catching layout/mount
   failures.

---

## Concerns

- None blocking. The member search `selectMember()` uses string interpolation
  in the view (`'{{ addslashes($m['name']) }}'`) — this is sufficient for
  admin-only forms but a Livewire action with parameters would be cleaner in
  production. Functional for the current scope.
- Gallery drag-reorder is not wired in the Livewire component yet (the view
  shows sort_order fields). Full drag-reorder would need a JS sort + Livewire
  `dispatch` or `wire:sortable`. This is consistent with ServicesPage which also
  uses simple up/down buttons; drag-reorder can be added as a follow-up.

---

## Addendum — adversarial review fixes (follow-up)

A code-review pass flagged three real defects. All fixed in the same worktree;
full admin suite re-run GREEN (28/28).

### Fix #1 (CRITICAL) — linked-member dropdown was a no-op
`selectMember()` previously took `(int $tagIndex, int $memberId, string
$memberName)` and guarded `if (isset($this->tags[$tagIndex]))`. The Blade
dropdown passed `count($tags)` as the index — a slot that never exists — so
clicking a searched member did **nothing**. The original linked-member test
passed only because it `->set('tags', ...)` directly, bypassing the UI.

Now `selectMember(int $memberId)`:
- Resolves the `Member` (with `user`) server-side by id — names with `&`/`<`/`>`
  are never corrupted through a JS string argument (addslashes removed).
- APPENDS a new tag slot `['member_id' => id, 'name' => '', 'sort_order' => n]`.
- Blade dropdown updated to `wire:click="selectMember({{ $m['id'] }})"`.
- Display name resolves later via the linked member's user.

### Fix #2 (IMPORTANT) — banner aspect-ratio rule added
`updatedBannerUpload()` now validates `['image', 'max:8192', new
ApproximateAspectRatio(16 / 9)]` (same rule + signature used by
`ProfessionalCreate::coverUpload` and `AdBannerManagerPage`).

### Fix #3 (IMPORTANT) — gallery + member tag reorder
Added `moveGalleryRow(int $index, int $direction)` and `moveTag(int $index, int
$direction)`, both delegating to a private `swapAndRenumber()` that swaps the
adjacent entry and renumbers `sort_order` to stay 0..n-1. Up/down controls
added per gallery row and per member tag in the view (boundary buttons hidden
via `invisible`).

### New tests (3) — all GREEN
- `test_select_member_via_ui_path_adds_and_persists_linked_tag` — exercises the
  REAL path (`->set('memberSearch','Sita')->call('selectMember', $member->id)`),
  asserts `tags.0.member_id` set, `memberSearch` cleared, and the saved tag
  carries the member_id + resolved display name. Does NOT set `$tags` directly.
- `test_move_tag_reorders_and_persists_sort_order` — reorder two tags, save,
  assert persisted order `['Beta','Alpha']` + sort_order 0/1.
- `test_move_gallery_row_reorders_and_persists_sort_order` — reorder two gallery
  rows, save, assert persisted `file_id` order swapped + sort_order 0/1.

**Test counts after fixes:** Task 7 = 13/13, Task 8 = 11/11 (was 8, +3 new),
Task 9 = 4/4 → **28/28 passing** on the isolated DB.
