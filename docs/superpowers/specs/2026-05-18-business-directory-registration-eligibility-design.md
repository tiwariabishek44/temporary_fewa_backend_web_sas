# Business Directory — Registration Eligibility Setting

**Date:** 2026-05-18
**Status:** Approved design — ready for implementation planning
**Scope:** `web` (Laravel API + admin + web user form) and `fewaoms_clients_apps/ncda` (Flutter mobile)

## Problem

Any authenticated user can currently create a business listing. The gate in
`StoreMyBusinessListingRequest::authorize()` only checks `$this->user() !== null`.
Tenants need to control **who** may register a business: members only, any
registered user, or both — configured per tenant by the tenant admin.

## Goal

Add a tenant-admin-level setting that gates **creation** of a business listing,
defaulting to current behavior so no existing tenant or sibling app is affected
until its own admin opts in.

## The setting

A new key inside the existing per-tenant `app_settings.business_directory.value_json`
blob (the same row managed by `Livewire/Admin/BusinessDirectory/Settings.php`):

```
registration_eligibility: "members" | "registered" | "both"   (default: "both")
```

Resolved behavior (two distinct outcomes, three labels):

| Value        | Who may create a listing            |
|--------------|-------------------------------------|
| `members`    | `users.is_member === true` only     |
| `registered` | Any authenticated user              |
| `both`       | Any authenticated user (same as `registered`) |

`registered` and `both` resolve identically. Both labels are kept in the admin
dropdown to match the tenant admin's mental model ("registered users, or members,
or both"); the resolver collapses them.

**Default `both`** preserves the current open behavior. Shipping to `main` and
`production` changes nothing for any tenant until an admin changes the setting.

## Scope decision: creation only

The eligibility gate applies to **listing creation only** (`POST /api/v1/me/business-listing`
and the new-listing path of the web user form). A user who already owns a listing
keeps full edit / resubmit / delete rights even if:

- the tenant later tightens the policy, or
- the user's membership lapses (`is_member` flips to false).

Rationale: no user should lose access to data they already own because of a
later policy change. `update`, `resubmit`, and `destroy` are **not** gated.

## Web changes (`web`)

### New: `App\Support\BusinessDirectory\RegistrationEligibilityResolver`

Single source of truth, mirroring the existing `App\Support\BusinessDirectory\AutoApproveResolver`.

- `policy(): string` — reads `registration_eligibility` from the
  `business_directory` app setting, defaults to `both`.
- `userCanRegister(?User $user): bool` — `false` for guests; when policy is
  `members`, requires `$user->is_member`; otherwise `true`.
- `reasonCode(?User $user): ?string` — `members_only` when blocked by the
  members policy, otherwise `null`.

All consumers (API request, web form, admin picker, API response) call this
resolver — the `is_member` check is never duplicated.

### `Livewire/Admin/BusinessDirectory/Settings.php` + blade

- Add `public string $registrationEligibility = 'both';`.
- Load it in `mount()` from the settings JSON.
- Validate in `save()`: `['required', 'in:members,registered,both']`.
- Persist it inside the existing `value_json` blob alongside the four current keys.
- Blade: add a `<select>` control bound via `wire:model`, styled with the tenant
  admin design tokens (`text-text`, `border-border`, sharp edges, no `dark:`).

### `StoreMyBusinessListingRequest::authorize()`

Change from `return $this->user() !== null;` to also consult the resolver.
On a POST (create) where `userCanRegister()` is false → request fails
authorization. The controller / exception handler returns the standard error
envelope with code `REGISTRATION_NOT_ELIGIBLE` and HTTP `403`.

PATCH (update / resubmit) requests are **not** gated by eligibility — only by the
existing `BusinessListingPolicy` ownership checks.

### `MyBusinessListingController::show()`

Add an `eligibility` block to the success payload so mobile and web can render
the gated state without a separate request:

```json
"eligibility": {
  "policy": "members",
  "can_register": false,
  "reason_code": "members_only"
}
```

`policy` is the resolved value (`members` or `open` — `registered`/`both`
collapse to `open` in the API surface). `can_register` is the current user's
computed result. `reason_code` is `members_only` or `null`.

### `Livewire/User/BusinessListing/Form.php`

On `mount()`, for the **new-listing** path only: if `userCanRegister()` is false,
render the form in a disabled state with an explanatory message
("Business listings are a member benefit") and an **Apply for membership** CTA
linking to the existing membership application route. Editing an existing
listing is unaffected.

### `Livewire/Admin/BusinessDirectory/Create.php`

The admin create-on-behalf owner-picker respects the setting. Today the
picker is **hardcoded** to members only (`render()` filters
`->where('is_member', true)`). This becomes conditional on the resolver:

- policy `members` → owner-picker lists members without an existing listing
  (current behavior).
- policy `registered` / `both` → owner-picker lists **all** users without an
  existing listing (admin gains the ability to create for non-members,
  consistent with non-members being allowed to self-register).

(Admin create still publishes as `active` immediately — unchanged.)

### Localization + API tester sync

- Add bilingual (`_en` / `_ne`) strings for: the admin select labels, the web
  form blocked message + CTA, and the API error message.
- Update `database/seeders/ApiEndpointDescriptionsSeeder.php` for the changed
  `me/business-listing` response shape (the `show` endpoint now returns an
  `eligibility` block; `store` can now return `403 REGISTRATION_NOT_ELIGIBLE`).
  No new routes are added.

## API surface for mobile

No new route. `GET /api/v1/me/business-listing` — already called before the
"my business" screen renders — carries the new `eligibility` block. The field
is additive: older app builds ignore unknown JSON keys.

`POST /api/v1/me/business-listing` may now return `403` with
`error.code = REGISTRATION_NOT_ELIGIBLE`.

## NCDA mobile changes (`fewaoms_clients_apps/ncda`)

Scope is the `lib/features/businesses/` feature (the user's own business listing
/ register flow).

- **Repository / model**: parse the new `eligibility` block from the
  `me/business-listing` response into a value object (`policy`, `canRegister`,
  `reasonCode`).
- **Cubit / state**: hold `canRegister` and `reasonCode` on the businesses state.
- **UI**: the "Register your business" entry point stays **visible but disabled**
  when `canRegister == false`. The disabled state shows the message
  *"You need to become a member to get listed"* and an **Apply for membership**
  button that routes into the existing membership application flow.
- **Localization**: add en/ne ARB keys for the message and button.
- **Tests**: cubit/repo parsing tests for the eligibility block; widget test for
  the disabled entry point + CTA visibility.

## "Other apps unaffected" guarantee

- `app_settings` is per-tenant; the setting defaults to `both`. NAMF, sanakishan,
  and every other tenant behave exactly as today until their own admin changes it.
- The `eligibility` API field is additive and backward-compatible.
- The `403` only occurs when a tenant deliberately selects members-only.
- NAMF / sanakishan **mobile** repositories are separate and are not touched.
  Only NCDA's app gains the disabled-entry + CTA experience; other apps would
  surface a generic error on a `403` — acceptable, since the policy is opt-in.

## Branch & worktree isolation

Two isolated worktrees, neither touching `fix/ncda-notifications` nor the
five NCDA mobile-fix branches from `2026-05-18-ncda-mobile-fixes-design.md`:

- **Web**: new worktree → branch `feature/biz-directory-eligibility` off
  `web` `main`.
- **NCDA mobile**: new worktree → branch
  `feature/business-directory-eligibility` off NCDA `main`.

Sequencing: web ships first (setting + API), NCDA mobile second (consumes the
API). Each branch is committed with explicit file paths only and a branch-name
check immediately before each commit.

## Testing

### Web
- `RegistrationEligibilityResolver` unit test — each policy, guest, member,
  non-member.
- `StoreMyBusinessListingRequest` authorization — create blocked / allowed under
  each policy; update never blocked by eligibility.
- `Settings` Livewire component — loads and persists `registrationEligibility`;
  rejects an invalid value.
- Admin `Create` owner-picker — returns members only under the `members` policy.
- `MyBusinessListingController::show()` — response contains a correct
  `eligibility` block for member and non-member callers.

### NCDA mobile
- Repository / cubit — parses the `eligibility` block; defaults safely when the
  field is absent.
- Widget — disabled "Register your business" entry point and visible
  "Apply for membership" CTA when `canRegister == false`.

## Edge cases

- **Membership applicant** (`userType() === 'applicant'`): `is_member` is false,
  so under the `members` policy they cannot create a listing and see the
  membership CTA. Acceptable — no special handling.
- **Existing listing owner who becomes ineligible**: keeps edit / delete rights
  (gate is create-only).
- **`auto_approve` setting**: independent; no interaction.

## Out of scope

- Changing who may *browse* / discover the directory (governed separately by
  `AudienceScope`).
- Per-category or per-membership-type eligibility.
- Retroactively unlisting businesses owned by users who became ineligible.
