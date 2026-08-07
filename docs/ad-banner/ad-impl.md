# Ad Banner Module — Mobile App Integration Plan

**Status:** Backend complete. This document is the Flutter integration plan.
**Date:** 2026-05-19
**Module key:** `ad_banner` (config/modules.php)

---

## 1. Summary

The Ad Banner module shows **promotional banners** in two forms:

1. **Inline banners** — page-targeted images embedded inside app screens
   (home, members, news, notice, events). Up to N per page.
2. **First-visit overlay** — a single full-screen/modal banner shown once per
   device until the user dismisses it.

Every banner has an image, a `redirect_url` (always `https://`), an optional
schedule window, and analytics (impression / click / dismiss).

**Nothing needs to be built on the backend.** All endpoints, models, the admin
panel, and API-tester entries already exist and are live. This plan is entirely
the Flutter client.

---

## 2. Backend contract (already shipped — reference only)

All routes are **public** (no auth token required), throttled at **60 req/min**,
and gated by the `ad_banner` module. If the module is not installed for the
tenant, every endpoint returns **HTTP 404** — the client must treat 404 as
"feature off" and render nothing (no error UI).

Base path: `/api/v1`
Response envelope (all endpoints): `{ "data": {...}, "meta": {...}, "error": null }`

### 2.1 Banner item shape

```json
{
  "id": 12,
  "title": "Spring Membership Drive",
  "image_url": "https://.../storage/ad-banners/abc.jpg",
  "redirect_url": "https://example.com.np/offer",
  "show_from": "2026-05-19T10:00:00+05:45",
  "show_until": "2026-06-01T10:00:00+05:45",
  "target_pages": ["home", "news"],
  "show_as_overlay": false,
  "aspect_ratio": "3:2"
}
```

`title` is an internal label — **do not render it as user-facing copy**; it is
useful only for accessibility (`Semantics(label: ...)`). Images are designed at
a **3:2 aspect ratio** — always lay them out in a `3:2` box to avoid CLS/jank.

### 2.2 Endpoints

| # | Method & Path | Purpose | Params |
|---|---|---|---|
| 1 | `GET /api/v1/ad-banners` | Inline banners for a page | `page` *(required: home\|members\|news\|notice\|events)*, `limit` *(opt, default 5, max 20)* |
| 2 | `GET /api/v1/ad-banners/overlay` | First-visit overlay banner | `device_id` *(required)* |
| 3 | `POST /api/v1/ad-banners/{id}/impression` | Record a view | body: `device_id` *(opt)*, `page` *(opt)* |
| 4 | `POST /api/v1/ad-banners/{id}/click` | Record click, get redirect URL | body: `device_id` *(opt)*, `page` *(opt)* |
| 5 | `POST /api/v1/ad-banners/{id}/dismiss` | Dismiss overlay for this device | body: `device_id` *(required)* |

**Endpoint 1 — list**
`data: { page, items: [...] }`, `meta: { count }`.
Server filters: `is_active = true`, now ∈ `[show_from, show_until]`,
`show_on_mobile = true`, `target_pages ∋ page`. Ordered by `updated_at` desc.

**Endpoint 2 — overlay**
`data: { item: <banner|null> }`. Returns the newest overlay banner the device
has **not** dismissed. `null` ⇒ render nothing.

**Endpoint 4 — click**
`data: { recorded: true, redirect_url: "https://..." }`. Always use the
`redirect_url` from this response to navigate (it is the canonical, normalised
URL), not the one cached from the list.

**Endpoint 5 — dismiss**
Idempotent. After a successful dismiss, endpoint 2 will never return that banner
to the same `device_id` again.

### 2.3 device_id

- The client generates **one stable per-install identifier** and reuses it for
  all 5 endpoints.
- Send the **raw** value — the server SHA-256-hashes it (salted with the app
  key) before storage. Do not hash it on the client.
- Max length 128 chars.
- It is the dedup key for overlay dismissals, so it **must survive app restarts**
  (persist it; regenerate only on reinstall).

### 2.4 Errors

| HTTP | Meaning | Client behaviour |
|---|---|---|
| 200 | OK | render |
| 404 | Module not installed | feature off — render nothing, no error |
| 422 | Invalid `page` / missing `device_id` | log; render nothing |
| 429 | Rate limited (60/min) | back off, do not retry aggressively |
| 5xx / network | Transient | render nothing; banners are non-critical |

---

## 3. Flutter architecture

Mirror the structure already used by other modules in the app (the loan module
integration is the reference pattern).

```
lib/features/ad_banner/
├── data/
│   ├── models/
│   │   └── ad_banner.dart            # AdBanner model + fromJson
│   ├── ad_banner_api.dart            # raw HTTP calls (5 endpoints)
│   └── ad_banner_repository.dart     # caching, device_id, dedup
├── domain/
│   └── ad_banner_page.dart           # enum: home/members/news/notice/events
├── presentation/
│   ├── widgets/
│   │   ├── ad_banner_strip.dart      # inline banner widget for a page
│   │   └── ad_banner_overlay.dart    # first-visit overlay dialog
│   └── ad_banner_controller.dart     # state (provider/riverpod/bloc — match app)
└── ad_banner.dart                    # barrel export
```

### 3.1 Model (`AdBanner`)

```dart
class AdBanner {
  final int id;
  final String? title;            // internal label — a11y only
  final String? imageUrl;
  final String redirectUrl;
  final DateTime? showFrom;
  final DateTime? showUntil;
  final List<String> targetPages;
  final bool showAsOverlay;
  final String aspectRatio;       // "3:2"

  factory AdBanner.fromJson(Map<String, dynamic> json) => AdBanner(
    id: json['id'] as int,
    title: json['title'] as String?,
    imageUrl: json['image_url'] as String?,
    redirectUrl: json['redirect_url'] as String? ?? '',
    showFrom: _parseDate(json['show_from']),
    showUntil: _parseDate(json['show_until']),
    targetPages: (json['target_pages'] as List?)?.cast<String>() ?? const [],
    showAsOverlay: json['show_as_overlay'] as bool? ?? false,
    aspectRatio: json['aspect_ratio'] as String? ?? '3:2',
  );

  double get aspectRatioValue {
    final parts = aspectRatio.split(':');
    if (parts.length == 2) {
      final w = double.tryParse(parts[0]) ?? 3;
      final h = double.tryParse(parts[1]) ?? 2;
      return h == 0 ? 1.5 : w / h;
    }
    return 1.5;
  }
}
```

Skip any banner whose `imageUrl` is null or whose `redirectUrl` is empty.

### 3.2 API client (`AdBannerApi`)

- Reuse the app's existing `Dio`/`http` client, base URL, and the standard
  envelope unwrapper (read `data`, surface `error`).
- Five thin methods: `list(page, limit)`, `overlay(deviceId)`,
  `impression(id, deviceId, page)`, `click(id, deviceId, page)`,
  `dismiss(id, deviceId)`.
- Treat **404 as a typed "module disabled" result**, not an exception, so the UI
  can silently no-op.
- No auth header is required; if the app already attaches a Sanctum token
  globally that is fine (the server reads `user_id` opportunistically for
  analytics) — but do not *require* login.

### 3.3 device_id provisioning

- On first launch, generate a UUID v4 and persist it (`SharedPreferences` or
  `flutter_secure_storage`).
- Expose it synchronously via the repository after a one-time async init.
- Do **not** use `device_info_plus` hardware IDs — they are unstable across OS
  versions and a privacy concern. A random per-install UUID is correct and is
  what the server expects.

### 3.4 Repository responsibilities

- Own the `device_id`.
- **In-memory cache** of list results per page with a short TTL (e.g. 5 min) so
  navigating between tabs does not refetch every time.
- Track which `(bannerId, page)` impressions were already fired **this session**
  to avoid double-counting on rebuilds.
- Remember overlay state for the session so the overlay is attempted at most
  once per app launch.

---

## 4. UI integration

### 4.1 Inline banner strip

`AdBannerStrip(page: AdBannerPage.home)` — a self-contained widget dropped into
each target screen:

- On mount, calls `repository.list(page)`.
- Renders nothing while loading, on error, on 404, or on empty list (zero
  layout footprint — never a spinner or placeholder box).
- For each banner: an `AspectRatio(3/2)` box with a cached network image
  (`cached_network_image`), wrapped in a tap handler.
- If the page returns multiple banners and `limit > 1`, render them in a
  `PageView`/carousel (auto-advance optional) or a single column — match the
  app's existing slider/`app_slider` UX.
- Fire an **impression** when the banner becomes visible (use
  `visibility_detector` so impressions count actual views, not just builds).

Placement (suggested — confirm with design):
- `home` → below the hero / app slider section
- `members` → top of the members list screen
- `news` / `notice` → between the header and the list, or inline every N items
- `events` → top of the events screen

### 4.2 First-visit overlay

- Trigger from the **home screen** `initState`/post-first-frame, once per launch.
- Call `overlay(deviceId)`; if `item == null` → do nothing.
- Otherwise show a dismissible modal dialog: the 3:2 image, a close (✕) button,
  and tap-to-open behaviour.
- **Close (✕)** → call `dismiss(id, deviceId)` → banner never shown again on
  this device.
- **Tap image** → treat as a click (see §5), then optionally also dismiss so it
  does not reappear.
- Fire an **impression** with `page = "overlay"` when the dialog is shown.
- Guard against showing the overlay on top of other startup modals (force
  update, onboarding, etc.) — queue it after those.

### 4.3 Tap / navigation behaviour

When a banner (inline or overlay) is tapped:

1. Call `POST .../{id}/click` — **do not await blocking the UI**; fire it and
   read the response.
2. Navigate using the `redirect_url` **from the click response** (canonical).
3. Open the URL with `url_launcher` in an external browser / in-app webview per
   app convention. All URLs are `https://` and TLD-validated server-side, but
   still call `canLaunchUrl` and fail gracefully.
4. If the click call fails, still navigate using the cached `redirect_url` — a
   missed analytics event must not break the user action.

---

## 5. Analytics rules

| Event | When to fire | device_id | page |
|---|---|---|---|
| impression | Banner ≥50% visible for ~1s | send | page slug or `overlay` |
| click | User taps the banner | send | page slug or `overlay` |
| dismiss | User closes the overlay | **required** | (server forces `overlay`) |

- Impressions/clicks are **fire-and-forget**; never block UI or show errors.
- De-dupe impressions per `(bannerId, page)` per session.
- Always pass `device_id` so web/app analytics are consistent and dismissals
  work.

---

## 6. Edge cases

- **Module disabled (404):** every entry point silently no-ops. No error toast,
  no empty-state card.
- **Schedule window:** the server already filters by `show_from/show_until`; the
  client does not need to re-check, but if a banner is cached past `show_until`,
  drop it (cache TTL ≤ a few minutes keeps this rare).
- **Image fails to load:** `cached_network_image` `errorWidget` → collapse to
  zero size; do not fire an impression for a banner that never rendered.
- **Offline:** list/overlay calls fail → render nothing. Cached banners may
  still display; their analytics calls will fail silently and that is fine.
- **Rate limit (429):** banners are non-critical — back off, do not retry within
  the same screen visit.
- **Localisation:** banners have no `_en/_ne` fields; the image itself carries
  the language. No `lang` param needed.
- **App slider vs ad banner:** these are *separate* modules
  (`app_slider` vs `ad_banner`). Keep their widgets and gating independent.

---

## 7. Implementation steps

1. **Scaffold** `lib/features/ad_banner/` with the structure in §3.
2. **device_id** — UUID generation + persistence + repository init wired into
   app bootstrap.
3. **Model + API client** — `AdBanner.fromJson`, 5 endpoint methods, envelope
   unwrap, typed 404 handling.
4. **Repository** — caching, session impression dedup, overlay-once guard.
5. **`AdBannerStrip` widget** — load, 3:2 layout, carousel, visibility-based
   impressions, tap → click → launch URL.
6. **`AdBannerOverlay`** — post-first-frame trigger on home, modal, dismiss/tap
   wiring, startup-modal ordering.
7. **Place** `AdBannerStrip` on the 5 target screens; mount the overlay trigger
   on home.
8. **Analytics QA** — verify impression/click/dismiss rows land in
   `ad_banner_events` and counters increment in the admin panel.
9. **Test** — see §8.
10. **Release** — feature is self-gating via 404, so it can ship dark and be
    activated per tenant from superadmin with no app update.

---

## 8. Testing

**Backend (manual, via API tester or curl):**
- `GET /api/v1/ad-banners?page=home` → 200, envelope, `meta.count`.
- `GET /api/v1/ad-banners/overlay?device_id=test-uuid` → 200, `item` null/object.
- `POST .../{id}/click` → `recorded:true` + `redirect_url`.
- `POST .../{id}/dismiss` then re-call overlay with same `device_id` → that
  banner is gone.
- Uninstall the module → all endpoints return 404.

**Flutter:**
- Unit: `AdBanner.fromJson` (incl. null image, missing dates, bad aspect ratio).
- Unit: repository impression dedup + overlay-once guard.
- Widget: `AdBannerStrip` renders zero-size on empty/404/error.
- Widget: overlay shows once, dismiss persists across relaunch (mock device_id).
- Integration: tap fires click and launches the redirect URL.

---

## 9. Open questions for design / product

1. Exact placement and max count (`limit`) per page.
2. Inline multi-banner UX — carousel with auto-advance, or static stack?
3. Overlay tap — also auto-dismiss after click, or allow it to reappear next
   launch until explicitly closed?
4. Should the overlay be skippable for logged-out users, or shown to everyone?
