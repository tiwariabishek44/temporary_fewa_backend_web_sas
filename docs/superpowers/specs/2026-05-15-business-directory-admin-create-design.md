# Business Directory — Admin "Add Business" (create-on-behalf)

**Date:** 2026-05-15
**Module:** business_directory
**Branch:** `feature/business-directory-admin-create`

## Motivation

Today only members can create a business listing (`/you/my-business-listing`). Admins
have a moderation queue and a detail page but no way to enter a listing on behalf of
a member who can't or won't use the member UI (walk-ins, phone intake, data entry).

This adds an "Add Business" affordance to the admin business-directory index, opening
a dedicated create page that obeys the tenant's configured form rules (location depth,
GPS toggle, custom EAV fields) and writes the listing as `active` with the admin as
the approver of record.

## Scope

In scope:
- New admin route `/admin/business-directory/create` (Livewire).
- "Add business" button on the admin index header.
- Owner picker restricted to members without an existing listing.
- Listing publishes as `active` (skips moderation; admin authority implies approval).
- Parity with member form on validation (location depth, GPS, EAV required fields).
- Audit log entry attributing the create action to the admin.
- Shared blade partial so member + admin forms render the same field set.

Out of scope:
- Schema changes (`user_id` stays `NOT NULL` and `UNIQUE`).
- API endpoint for admin-create (admin panel does not expose REST per project rule).
- New permission (reuses `business_directory.moderate`).
- Bulk import / CSV ingestion (separate feature if needed later).
- Notification to the member that a listing was created on their behalf. (Silent;
  member sees it on their next visit to `/you/my-business-listing`.)

## Decisions (locked)

| # | Decision | Rationale |
|---|---|---|
| 1 | Admin can only create for users **without** an existing listing | DB enforces `unique(user_id)`; replacing a member's submission silently is a footgun. |
| 2 | Admin-created listings are **always `active`** | Admin authority implies approval; queuing a row the same admin must approve is busywork. |
| 3 | Form rules match member form exactly | One source of truth (`app_settings.business_directory` + `BusinessListingFieldDefinition::resolveAll()`); admin shortcuts erode data quality. |
| 4 | Dedicated route + Livewire component (not modal, not shared) | Image uploads + cascading location pickers belong on a full page; mirrors Recall/Loans patterns. |
| 5 | Reuse `business_directory.moderate` permission | Creating-on-behalf is the same authority class as approving; avoids seeder migration churn. |
| 6 | Shared blade partial for inputs + EAV loop | Field additions touch one file instead of two. |
| 7 | No member notification on admin-create | Surprising "your listing was approved" push when the member never submitted is wrong. |

## Architecture

### Routing

`routes/tenant-web.php`, inside the existing `module:business_directory` group:

```php
Route::get('/admin/business-directory/create', \App\Livewire\Admin\BusinessDirectory\Create::class)
    ->middleware('admin.permission:business_directory.moderate')
    ->name('admin.business-directory.create');
```

Placement: above `…/{listing}` so the `create` literal isn't shadowed by the
`whereNumber('listing')` model binding (defensive — `whereNumber` already prevents
this, but ordering keeps intent obvious).

### Livewire component

`app/Livewire/Admin/BusinessDirectory/Create.php`:

Public state:
```php
public ?int $userId = null;
public string $business_name = '';
public string $phone_primary = '';
public ?int $province_id = null;
public ?int $district_id = null;
public ?int $local_level_id = null;
public ?string $gps_lat = null;
public ?string $gps_lng = null;
public array $fieldValues = [];   // keyed by field_definition.id
public array $fieldImages = [];   // keyed by field_definition.id
```

Lifecycle:
- `mount()` — abort 403 unless `PermissionHelper::adminCan($admin, 'business_directory.moderate')`.
- `render()` — loads `BusinessListingFieldDefinition::query()->orderBy('sort_order')->get()`,
  exposes `gpsEnabled`/`locationDepth` from settings, plus the eligible-owner list:
  ```php
  $eligibleUsers = User::query()
      ->where('is_member', true)
      ->whereDoesntHave('businessListing')
      ->orderBy('name')
      ->get(['id', 'name', 'email']);
  ```
- `submit(ListingService $service)` —
  1. Re-check `business_directory.moderate` (defense in depth).
  2. Validate (rules below).
  3. Resolve `$owner = User::findOrFail($this->userId)`.
  4. Call `$service->createByAdmin($owner, $admin, $attrs, $fieldInputs)`.
  5. `session()->flash('ok', __('business_directory.admin.created_ok'))` and
     `redirect()->route('admin.business-directory.show', $listing)`.

Validation rules (built from settings exactly like `User\BusinessListing\Form::validateForm`):

```php
$rules = [
    'userId'        => ['required', 'integer', 'exists:users,id', 'unique:business_listings,user_id'],
    'business_name' => ['required', 'string', 'max:160'],
    'phone_primary' => ['required', 'string', 'max:32'],
];

if (in_array($depth, ['province','district','local_level'], true)) {
    $rules['province_id'] = ['required','integer','exists:provinces,id'];
}
if (in_array($depth, ['district','local_level'], true)) {
    $rules['district_id'] = ['required','integer','exists:districts,id'];
}
if ($depth === 'local_level') {
    $rules['local_level_id'] = ['required','integer','exists:local_levels,id'];
}
if ($gpsEnabled) {
    $rules['gps_lat'] = ['nullable','numeric','between:-90,90'];
    $rules['gps_lng'] = ['nullable','numeric','between:-180,180'];
}
```

Required EAV fields (those with `is_required = true`) are enforced inside
`collectFieldInputs()` by adding a `required` rule on `fieldValues.{id}` or
`fieldImages.{id}` per definition. This matches how the member form handles
required fields (today implicitly — member form does not enforce required on the
EAV side; if we want strict parity we **fix both forms in this spec**).

> **Parity fix:** The member form currently does not enforce `is_required` on
> EAV fields (only label-level `*` indicator in the blade). Since the user asked
> for "respecting form per configs and settings", the admin form will enforce
> `is_required` and the same enforcement will be added to the member form
> validator. One-line consistency fix that hardens data quality.

### Service layer

Add to `app/Services/BusinessDirectory/ListingService`:

```php
public function createByAdmin(
    User $owner,
    AdminUser $admin,
    array $attributes,
    array $fieldInputs = [],
): BusinessListing
```

Behavior: identical to `submit()` but:
- `status` is always `BusinessListing::STATUS_ACTIVE` (ignores `AutoApproveResolver`).
- `approved_at = now()`, `approved_by = $admin->id`.
- Single audit log row: `action = BusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN`,
  `actor_admin_id = $admin->id`, `meta_json = ['owner_user_id' => $owner->id]`.
- No notification dispatched.

### Audit log

Add constant to `BusinessDirectoryAuditLog`:

```php
public const ACTION_CREATED_BY_ADMIN = 'created_by_admin';
```

### Model addition

`User` model gets a `HasOne` relationship for the picker's `whereDoesntHave`:

```php
public function businessListing(): HasOne
{
    return $this->hasOne(BusinessListing::class);
}
```

### View structure

Extract a shared partial:

`resources/views/components/business-directory/listing-form-fields.blade.php`
- Props: `:locationDepth`, `:gpsEnabled`, `:definitions`, `:readonly` (default false).
- Holds: fixed columns (business_name, phone_primary, province/district/local_level),
  conditional GPS block, EAV loop.
- Does NOT hold: state banners (member-only), submit button, the owner picker
  (admin-only), the outer `<form>` wrapper.

Member form (`livewire/user/business-listing/form.blade.php`) refactored to:
```blade
<form wire:submit.prevent="submit" class="space-y-4">
    <fieldset @disabled($readonly) class="space-y-4">
        <x-business-directory.listing-form-fields
            :locationDepth="$locationDepth"
            :gpsEnabled="$gpsEnabled"
            :definitions="$definitions"
            :readonly="$readonly" />
    </fieldset>
    {{-- submit button --}}
</form>
```

Admin create form (`livewire/admin/business-directory/create.blade.php`):
```blade
<form wire:submit.prevent="submit" class="space-y-6">
    {{-- Owner picker (admin-only) --}}
    <div>
        <label for="userId">{{ __('business_directory.admin.create_owner_label') }}</label>
        <select id="userId" wire:model.live="userId" class="…">
            <option value="">{{ __('business_directory.admin.create_owner_placeholder') }}</option>
            @foreach ($eligibleUsers as $u)
                <option value="{{ $u->id }}">{{ $u->name }} — {{ $u->email }}</option>
            @endforeach
        </select>
        @error('userId') <p class="…">{{ $message }}</p> @enderror
    </div>

    <x-business-directory.listing-form-fields
        :locationDepth="$locationDepth"
        :gpsEnabled="$gpsEnabled"
        :definitions="$definitions" />

    <button type="submit">{{ __('business_directory.admin.create_button') }}</button>
</form>
```

Index header gets a button (only when the admin has the permission):

```blade
@can('business_directory.moderate', auth('admin')->user())
    <a href="{{ route('admin.business-directory.create') }}" class="…btn-primary">
        <i class="ph ph-plus"></i>
        {{ __('business_directory.admin.add_business_button') }}
    </a>
@endcan
```

> The codebase uses `PermissionHelper::adminCan(...)` rather than Gates;
> the blade equivalent will use that helper directly.

### i18n keys

Add to `lang/en/business_directory.php` and `lang/ne/business_directory.php`
under the existing `admin.*` group:

| Key | English (illustrative) |
|---|---|
| `admin.add_business_button` | "Add business" |
| `admin.create_title` | "Add a business listing" |
| `admin.create_subtitle` | "Create a listing on behalf of a member." |
| `admin.create_owner_label` | "Listing owner" |
| `admin.create_owner_placeholder` | "Select a member…" |
| `admin.create_owner_help` | "Only members without an existing listing are shown." |
| `admin.create_button` | "Create listing" |
| `admin.created_ok` | "Listing created and published." |
| `admin.create_no_eligible_users` | "No members are eligible — all current members already have a listing." |

## Authorization

| Action | Check |
|---|---|
| View "Add business" button | `PermissionHelper::adminCan($admin, 'business_directory.moderate')` |
| `GET /admin/business-directory/create` | Route middleware `admin.permission:business_directory.moderate` + `mount()` defense |
| `Create::submit()` | Re-check `business_directory.moderate` |

## Data flow (create)

```
Admin clicks "Add business"
  → GET /admin/business-directory/create  (gated by business_directory.moderate)
  → Livewire Create renders form (owner picker + shared fields partial)
  → Admin selects owner + fills fields
  → submit() validates against settings (depth, gps, required EAV)
  → ListingService::createByAdmin($owner, $admin, $attrs, $fields)
       ↳ INSERT business_listing (status=active, approved_at, approved_by)
       ↳ Upsert EAV field values
       ↳ INSERT business_directory_audit_logs (action=created_by_admin, actor_admin_id)
  → flash ok + redirect to admin.business-directory.show
```

## Testing

`tests/Feature/Admin/BusinessDirectory/CreateTest.php`:

1. `admin without business_directory.moderate gets 403 on GET and POST`
2. `owner picker excludes users with an existing listing`
3. `validation requires province when depth=province`
4. `validation requires district when depth=district`
5. `validation requires local_level when depth=local_level`
6. `gps fields are accepted within bounds and rejected out of bounds when gps_enabled`
   (gps remains nullable per the member-form contract; only bounds are checked)
7. `required EAV field rejected when missing`
8. `successful submit creates active listing with approved_by=admin.id`
9. `successful submit writes a single audit log row action=created_by_admin`
10. `cannot create second listing for same user (422 unique:business_listings,user_id)`
11. `no notification is dispatched on admin-create`
    (mock NotificationDispatcher and assert never called)

`tests/Unit/Services/BusinessDirectory/ListingServiceTest.php` — add:
- `createByAdmin forces active status regardless of auto_approve setting`
- `createByAdmin writes created_by_admin audit log with admin actor`

## Migration story

None. No schema changes. New permission row not needed (reusing `moderate`).

## Rollback

Pure additive change. To revert: drop the route + component + partial + tests +
i18n keys + service method. No data migration to reverse.

## Resolved: is_required parity

Both admin and member forms enforce `is_required` on EAV fields. One-line
addition to each form's validator. "Respecting form per configs and settings"
is the explicit intent of this work, so the asymmetry would defeat the goal.
