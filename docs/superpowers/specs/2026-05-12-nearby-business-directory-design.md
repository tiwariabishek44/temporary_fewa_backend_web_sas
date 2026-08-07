# Nearby Business Directory — Design Spec
**Date:** 2026-05-12
**Status:** Approved

---

## Overview

Add a "Near Me" public business discovery feature to the FewaOMS platform.

- **Backend:** One new API endpoint on the Laravel tenant API — `GET /api/v1/business-directory/nearby/gps` — returning businesses sorted by straight-line (Haversine) distance from a GPS coordinate.
- **Mobile:** A new `public_directory` Flutter feature with a list view (default) and a map view (toggle), behind a location-permission gate.

This is entirely separate from the existing member-CRUD `businesses` feature and the existing paginated `GET /api/v1/businesses` endpoint (which filters by province/district, no distance).

---

## Decisions

| Question | Decision | Reason |
|---|---|---|
| Distance algorithm | MySQL Haversine | No extra infra, one DB query, sufficient accuracy for Nepal scale |
| Road distance (OSRM) | Rejected | Requires N routing calls per page load — unacceptably slow |
| Radius cutoff | None — sort by nearest, all results visible | User chose option A |
| Pagination | Cursor-based (`{distance_m, id}`) | Stable across concurrent inserts; standard for distance-sorted feeds |
| Location denied UX | Empty prompt screen | User chose option B — no fallback listing |
| View modes | List (default) + Map toggle | User chose option C |
| "Open in Maps" | `geo:lat,lng` deep link via url_launcher | Hands off road navigation to native maps app (free, no infra) |

---

## API Contract

### `GET /api/v1/business-directory/nearby/gps`

**Middleware:** `module:business_directory` + public kill-switch (`business_directory.public_enabled`)
**Auth:** Public — no Sanctum token required

#### Query Parameters

| Param | Type | Required | Constraints |
|---|---|---|---|
| `lat` | float | ✅ | -90 to 90 |
| `lng` | float | ✅ | -180 to 180 |
| `limit` | int | ❌ | 5–50, default 20 |
| `cursor` | string | ❌ | Opaque base64 cursor |

Only businesses where `gps_lat IS NOT NULL AND gps_lng IS NOT NULL` and `status = 'active'` are included. (`active` is the post-approval public status — the enum is `pending | active | rejected | unlisted`.)

#### Haversine Expression (MySQL)

```sql
(6371000 * acos(
    cos(radians(:lat)) * cos(radians(gps_lat))
    * cos(radians(gps_lng) - radians(:lng))
    + sin(radians(:lat)) * sin(radians(gps_lat))
)) AS distance_m
```

#### Cursor Encoding

Cursor is base64 of JSON: `{"d": <distance_m_float>, "id": <int>}`

WHERE clause for cursor page:
```sql
distance_m > :last_distance
OR (distance_m = :last_distance AND id > :last_id)
```

#### Success Response

```json
{
  "data": {
    "items": [
      {
        "id": 17,
        "slug": "bhattarai-trading",
        "business_name": "Bhattarai Trading",
        "phone_primary": "9800001005",
        "gps": { "lat": 27.7180, "lng": 85.3242 },
        "distance_m": 142,
        "location": {
          "province": "Bagmati",
          "district": "Kathmandu",
          "local_level": "Kathmandu Metropolitan"
        },
        "cover_image_url": "https://xyz.fewaoms.com/storage/business/17/banner.jpg"
      }
    ]
  },
  "meta": {
    "count": 1,
    "centre": { "lat": 27.7172, "lng": 85.3240 },
    "next_cursor": null,
    "prev_cursor": null
  },
  "error": null
}
```

`cover_image_url` maps to `banner_path` via `Storage::disk('public')->url()`. Null when no banner uploaded.

`prev_cursor` is always `null` — cursor pagination is forward-only.

#### Error Responses

| Condition | Status | Code |
|---|---|---|
| Missing `lat` or `lng` | 422 | Validation error |
| Module disabled | 404 | (middleware) |
| Kill-switch off | 404 | (controller check) |

---

## Backend Shape

### New Files

#### `app/Http/Controllers/Api/V1/BusinessDirectory/NearbyBusinessController.php`
Single `__invoke` method. Responsibilities:
- Check public kill-switch
- Validate request via `NearbyBusinessCursorRequest`
- Build Haversine `selectRaw` + `orderByRaw` query
- Apply cursor WHERE clause if `cursor` param present
- Paginate with `limit + 1` trick to detect next page
- Return `NearbyBusinessResource` collection

#### `app/Http/Resources/NearbyBusinessResource.php`
Slimmer than `BusinessListingResource` — no `fields` array, no audit timestamps, no reject fields. Returns exactly the response shape above.

#### `app/Http/Requests/Api/V1/BusinessDirectory/NearbyBusinessCursorRequest.php`
Validates: `lat` (numeric, -90–90), `lng` (numeric, -180–180), `limit` (integer, 5–50), `cursor` (nullable string).

### Route Addition (`routes/tenant-api.php`)

```php
// Nearby GPS — public discovery (module-gated)
Route::middleware('module:business_directory')->prefix('business-directory')->group(function (): void {
    Route::get('nearby/gps', \App\Http\Controllers\Api\V1\BusinessDirectory\NearbyBusinessController::class)
        ->name('api.v1.business-directory.nearby.gps');
});
```

### No Schema Changes
`gps_lat` and `gps_lng` already exist on `business_listings` as `decimal(10,7)`. No migration needed.

---

## Flutter Feature

### Location: `lib/features/public_directory/`

Completely separate from `lib/features/businesses/` (member CRUD).

### File Structure

```
lib/features/public_directory/
  data/
    nearby_business_repository.dart
  models/
    nearby_business.dart
  bloc/
    public_directory_cubit.dart
    public_directory_state.dart
  view/
    public_directory_page.dart
  widgets/
    nearby_business_tile.dart
    nearby_business_map_view.dart
    location_prompt_view.dart
```

### Model: `NearbyBusiness`

```dart
class NearbyBusiness extends Equatable {
  final int id;
  final String slug;
  final String businessName;
  final String phonePrimary;
  final double gpsLat;
  final double gpsLng;
  final int distanceM;
  final String? province;
  final String? district;
  final String? localLevel;
  final String? coverImageUrl;
}
```

### State

```dart
enum PublicDirectoryStatus { locationPrompt, loading, loaded, error }
enum ViewMode { list, map }

class PublicDirectoryState extends Equatable {
  final PublicDirectoryStatus status;
  final ViewMode viewMode;
  final List<NearbyBusiness> items;
  final String? nextCursor;
  final bool isLoadingMore;
  final String? errorMessage;
}
```

### Cubit Permission Flow

```
init()
  → geolocator.checkPermission()
      denied / permanentlyDenied  → emit(locationPrompt)
      whileInUse / always         → _fetchNearby()
      denied (not asked yet)      → requestPermission()
          denied                  → emit(locationPrompt)
          granted                 → _fetchNearby()

_fetchNearby()
  → geolocator.getCurrentPosition(desiredAccuracy: LocationAccuracy.high)
  → repository.fetchNearby(lat, lng, cursor: null)
  → emit(loaded, items, nextCursor)

loadMore()
  → if nextCursor == null → return
  → emit(isLoadingMore: true)
  → repository.fetchNearby(lat, lng, cursor: nextCursor)
  → emit(items: [...existing, ...new], nextCursor: newCursor)
```

### View: `PublicDirectoryPage`

- **AppBar:** Title "Nearby Businesses" + toggle icon button (list ↔ map), calls `cubit.toggleView()`
- **Body:** switches on `state.status`:
  - `locationPrompt` → `LocationPromptView` (icon + text + "Enable Location" button that calls `cubit.init()`)
  - `loading` → `CircularProgressIndicator`
  - `loaded, viewMode=list` → `ListView.builder` of `NearbyBusinessTile` + load-more trigger at bottom
  - `loaded, viewMode=map` → `NearbyBusinessMapView`
  - `error` → error view with retry

### Widget: `NearbyBusinessTile`

Card with: cover image thumbnail (or placeholder icon), business name, distance badge (e.g. "142 m" / "1.4 km"), location line (district · local level), phone number.

### Widget: `NearbyBusinessMapView`

`FlutterMap` centred on user's current position with:
- User location marker (blue dot)
- `MarkerLayer` with one pin per business that has GPS coords
- Tap pin → `showModalBottomSheet` with business name, distance, phone, "Open in Maps" button

### "Open in Maps" Deep Link

```dart
final uri = Uri.parse('geo:$lat,$lng?q=$lat,$lng($businessName)');
launchUrl(uri, mode: LaunchMode.externalApplication);
```

Falls back gracefully on iOS (opens Apple Maps via `geo:` scheme or user's default maps app).

---

## Out of Scope

- Road distance / OSRM routing (rejected — N API calls per page load)
- Radius slider or radius cutoff (user chose sort-only)
- Business detail page (existing `GET /api/v1/businesses/{id}` can be used if needed later)
- `category` field (no category column exists in schema — custom field definitions only)
- Web public directory "Near Me" (mobile-only for now)
- Admin controls for this feature beyond the existing kill-switch
