# Business Listing Image Fix — Implementation

**Date:** 2026-05-21
**Branch:** `feature/api-updates` (web) · `main` (ncda Flutter)
**Scope:** Backend API + tests · NCDA Flutter app · Web Livewire forms
**Decision:** Banner/profile images are **fixed first-class listing fields** (not dynamic EAV fields), accepted as top-level multipart uploads and returned in every business-listing response.

---

## 1. Important correction to the brief

The handoff brief assumed `business_listings.banner_path` still existed. It does **not**.

Migration `2026_05_10_160000_extend_business_listings_for_moderation` **dropped** `banner_path` and `profile_path`. Consequences in the pre-fix code:

- The live `business_listings` table had **no image columns** at all.
- `NearbyBusinessResource.cover_image_url` read `$this->banner_path`, which always resolved to `null` → cover image was *always null*.
- `BusinessListing::$fillable` still listed `banner_path` (a dead reference).
- The Flutter app uploaded the banner separately to `/api/v1/files` (private disk) and sent `banner_file_id`, which the backend **silently ignored**.

So this change **re-introduces** the fixed columns (`banner_path` restored, `profile_image_path` added) rather than reusing existing ones.

---

## 2. Final API contract

### 2.1 Create — `POST /api/v1/me/business-listing`
`Content-Type: multipart/form-data` · `Authorization: Bearer <token>`

| Field | Type | Notes |
|---|---|---|
| `business_name` | string | required |
| `phone_primary` | string | required |
| `category_id` | int | required |
| `province_id` / `district_id` / `local_level_id` | int | depth per `app_settings.business_directory.location_required_depth` |
| `gps_lat` / `gps_lng` | float | only when `gps_enabled` |
| **`banner_image`** | file (jpg/png/webp, ≤5 MB) | optional, fixed cover image |
| **`profile_image`** | file (jpg/png/webp, ≤5 MB) | optional, fixed profile/logo |
| `fields[n][field_definition_id]` + `value_text\|value_number\|value_image` | mixed | optional dynamic custom fields (unchanged) |

### 2.2 Update — `PATCH /api/v1/me/business-listing`
Same body, all fields optional. Send as `multipart/form-data` with `_method=PATCH` spoofing when uploading an image.

- Image **sent** → replaces the old file (old file deleted).
- Image **omitted** → existing image preserved.
- Status behaviour unchanged (`active`/`pending` auto-publishing edit, `rejected` → resubmit, `unlisted` → 403).

### 2.3 Shared response model (`BusinessListingResource`)

Returned by `GET /me/business-listing` (`data.listing`), `POST`/`PATCH` responses, `GET /businesses` (`data.items[]`), and `GET /businesses/{id}` (`data.listing`).

```jsonc
{
  "id": 12,
  "slug": "abc-gold-shop",
  "business_name": "ABC Gold Shop",
  "phone_primary": "9800000000",
  "status": "active",
  "cover_image_url":   "https://tenant.example/storage/business-directory/12/banner.jpg",
  "banner_image_url":  "https://tenant.example/storage/business-directory/12/banner.jpg",
  "profile_image_url": "https://tenant.example/storage/business-directory/12/profile.png",
  "category": { "id": 1, "name": "General", "slug": "general" },
  "location": {
    "province_id": 1, "district_id": 10, "local_level_id": 100,
    "province": "…", "district": "…", "local_level": "…"
  },
  "gps": { "lat": 27.7001234, "lng": 83.4501234 },
  "fields": [ { "key": "…", "label": "…", "type": "…", "value": "…" } ],
  "submitted_at": "2026-05-21T10:00:00+05:45",
  "approved_at": null,
  "rejected_at": null,
  "reject_reason": null,
  "unlisted_at": null
}
```

- `cover_image_url` and `banner_image_url` are **aliases of the same banner file** (cover_* kept for nearby-API parity; banner_* is the canonical name).
- `profile_image_url` is the square avatar/logo.
- All three are `null` when no image is stored.

### 2.4 Nearby — `GET /api/v1/business-directory/nearby/gps`

`NearbyBusinessResource` now returns all three image keys (previously only `cover_image_url`):

```jsonc
{
  "id": 12, "slug": "…", "business_name": "…", "phone_primary": "…",
  "gps": { "lat": 27.71, "lng": 85.32 },
  "distance_m": 90,
  "location": { "province": "…", "district": "…", "local_level": "…" },
  "cover_image_url":   "https://…/banner.jpg",
  "banner_image_url":  "https://…/banner.jpg",
  "profile_image_url": "https://…/profile.png"
}
```

---

## 3. Backend changes (`feature/api-updates`)

| File | Change |
|---|---|
| `database/migrations/tenant/2026_05_21_120000_add_image_paths_to_business_listings.php` | **New.** Adds `banner_path` + `profile_image_path` (nullable, `hasColumn`-guarded for idempotency). |
| `app/Models/BusinessListing.php` | Added `profile_image_path` to `$fillable` (`banner_path` already present). |
| `app/Http/Requests/Api/V1/BusinessDirectory/StoreMyBusinessListingRequest.php` | Added `banner_image` / `profile_image` rules (`nullable, file, image, max:5120`) + `fixedImageInputs()` accessor (pulls `UploadedFile`s from the request). |
| `app/Services/BusinessDirectory/ListingService.php` | Added `array $fixedImages = []` param to `submit`, `createByAdmin`, `update`, `resubmit`. New `storeFixedImages()` private method — stores via `ListingImageStore::storeBanner/storeProfile`, deletes the prior file on replace, leaves the column untouched when no file is sent. |
| `app/Http/Controllers/Api/V1/BusinessDirectory/MyBusinessListingController.php` | Passes `$request->fixedImageInputs()` into `submit`/`update`/`resubmit`. |
| `app/Http/Resources/BusinessListingResource.php` | Emits `cover_image_url`, `banner_image_url`, `profile_image_url` (via a `publicUrl()` helper). |
| `app/Http/Resources/NearbyBusinessResource.php` | Added `banner_image_url` + `profile_image_url` alongside the existing `cover_image_url`. |
| `database/seeders/ApiEndpointDescriptionsSeeder.php` | Updated descriptions for `GET/POST/PATCH /me/business-listing`, `GET /businesses`, `GET /businesses/{id}`, `GET nearby/gps` to document the new fields. |

Storage layout (unchanged helper): `storage/app/public/business-directory/<listing_id>/{banner,profile}.<ext>` → served via `php artisan storage:link`.

---

## 4. Web Livewire changes (`feature/api-updates`)

| File | Change |
|---|---|
| `app/Livewire/User/BusinessListing/Form.php` | Added `$banner_image` / `$profile_image` uploads (`WithFileUploads`), validation rules, `fixedImages()` helper; passes them into `submit`/`resubmit`/`update`. |
| `app/Livewire/Admin/BusinessDirectory/Create.php` | Same wiring into `createByAdmin`. |
| `resources/views/livewire/user/business-listing/form.blade.php` | Banner + profile pickers with current-image previews, upload spinners, error display. |
| `resources/views/livewire/admin/business-directory/create.blade.php` | Banner + profile pickers (admin tokens). |
| `lang/en/business_directory.php`, `lang/ne/business_directory.php` | New keys: `member.banner_image_label`, `member.profile_image_label`, `member.image_uploading`. |

---

## 5. NCDA Flutter changes (`main`)

| File | Change |
|---|---|
| `lib/features/businesses/models/business_listing.dart` | Added `coverImageUrl`, `bannerImageUrl`, `profileImagePath`, `profileImageUrl` + `displayBannerUrl` / `displayProfileUrl` getters. |
| `lib/features/businesses/models/business_form_input.dart` | Dropped `bannerFileId`; added `bannerImage` / `profileImage` (`BusinessImageUpload` records), `hasImages`, `multipartFields()`, `multipartFiles()`. |
| `lib/features/businesses/data/http_my_business_repository.dart` | `submitListing`/`updateListing` now send **multipart** when images are attached (update uses `_method=PATCH` spoofing); removed the `/api/v1/files` `uploadBanner` flow. |
| `lib/features/businesses/data/my_business_repository.dart` | Removed `uploadBanner` from the interface. |
| `lib/features/businesses/bloc/my_business_cubit.dart` | Removed `uploadBanner`. |
| `lib/features/businesses/view/business_form_page.dart` | Added a profile-image picker; both images are read to bytes and attached to `BusinessFormInput` (no separate upload round-trip). |
| `lib/l10n/arb/app_en.arb`, `app_ne.arb` | New `bizFieldProfile` key. |

> **Note (pre-existing, out of scope):** the app sends dynamic custom fields as a `field_values` map while the backend expects a `fields[]` array — that mismatch predates this change and is untouched here.

---

## 6. Tests & verification

**Backend (PHPUnit, run against the working test env):**
- `MyBusinessListingApiTest` — +7 image tests (store returns URLs, show keys, PATCH replace-banner-keep-profile, PATCH-no-image-keeps-existing, resubmit stores banner, non-image rejected 422). **All 52 pass.**
- `NearbyBusinessApiTest` — structure + populated/null image-URL cases. **All pass.**
- `BusinessDirectoryApiTest` — index item now asserts image keys. **All pass.**
- Regression: `ListingServiceTest`, `ListingServiceNotificationTest`, `Admin/BusinessDirectory/CreateTest`, `User/BusinessListing/FormTest` (+1 Livewire image test), `BusinessListingTest` — **all pass (96 total).**
- `vendor/bin/pint` clean.

**Flutter (`flutter test` + `flutter analyze`):**
- `business_listing_test`, `business_form_input_test`, `http_my_business_repository_test` (+ multipart submit/update tests), `my_business_cubit_test` — **29 pass.**
- `businesses_page_test` + goldens — **8 pass.**
- `flutter analyze lib test` — **No issues found.**

---

## 7. Deploy / QA checklist

- [ ] Run tenant migrations: `php artisan tenants:migrate` (adds `banner_path`, `profile_image_path`).
- [ ] Confirm `php artisan storage:link` so public-disk URLs resolve.
- [ ] Re-seed API tester: `php artisan apis:sync && php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.
- [ ] Create a listing from the app with banner + profile → fetch own listing, verify both URLs render.
- [ ] PATCH only the profile → banner unchanged. PATCH text only → both images retained.
- [ ] Old listings without images return `null` (not broken URLs).
- [ ] Dynamic custom image fields still work inside `fields[]`.

---

## 8. Acceptance criteria mapping (from the brief)

| Brief criterion | Status |
|---|---|
| POST with banner_image + profile_image → non-null `cover/banner/profile_image_url` | ✅ test |
| `GET /me/business-listing` includes fixed URLs | ✅ test |
| `GET /businesses` items include URL fields | ✅ test |
| `GET /businesses/{id}` includes URL fields | ✅ (shared resource) |
| PATCH new banner only → profile unchanged | ✅ test |
| PATCH without image → images unchanged | ✅ test |
| Nearby GPS still returns `cover_image_url` (+ now profile) | ✅ test |
| Invalid upload type → validation error | ✅ test |
| Over-size image → validation error | ✅ (`max:5120` rule) |
