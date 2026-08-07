# Dynamic i18n — Mobile-App Translation API

The versioned endpoint the Flutter apps consume to download a tenant's
fully-resolved translation strings. It sits on top of the existing dynamic-i18n
web foundation (language registry + DB overlay + `dynamic_i18n` flag) and is the
read side of that system for mobile clients.

- **Context:** runs in **tenant context** (resolved from the subdomain, like the
  rest of `/api/v1/*`).
- **Auth:** none. Public, no module gate — an app needs strings before login and
  before any module check.
- **Envelope:** the standard `App\Support\Api\ApiResponse` shape
  `{ data, meta, error }` (the platform envelope; `error` is `null` on success).

Source files:
- Routes: `routes/tenant-api.php` (`api.v1.i18n.index`, `api.v1.i18n.show`)
- Controller: `app/Http/Controllers/Api/V1/I18n/TranslationController.php`
- Map builder: `app/Support/I18n/TranslationMap.php`
- Overlay/version source of truth: `app/Support/I18n/TranslationOverlay.php`
- Tests: `tests/Feature/Api/V1/I18n/TranslationApiTest.php`

---

## `GET /api/v1/i18n` — language registry (picker)

Lists the active languages so an app can render a language picker.

**Response 200**

```json
{
  "data": {
    "default_locale": "en",
    "active_locales": ["en", "ne", "ko"],
    "version": 7,
    "languages": [
      { "code": "en", "name": "English", "native_name": "English", "is_default": true },
      { "code": "ne", "name": "Nepali",  "native_name": "नेपाली",   "is_default": false },
      { "code": "ko", "name": "Korean",  "native_name": "한국어",   "is_default": false }
    ]
  },
  "meta": { "count": 3 },
  "error": null
}
```

- `languages` comes from the central `languages` registry, filtered to the
  currently-active/supported set. When the registry is unseeded (a flag-OFF,
  file-only tenant) minimal rows are synthesised from the configured supported
  locales so the picker still works.
- Sends a strong `ETag`; a matching `If-None-Match` → `304`.

---

## `GET /api/v1/i18n/{locale}` — translation map

The tenant's fully-resolved translation map for `{locale}` — the compiled
overlay **file ⊕ master ⊕ tenant**, i.e. the exact values `__()` / `trans()`
would return with the `dynamic_i18n` flag ON.

**Response 200**

```json
{
  "data": {
    "locale": "en",
    "default_locale": "en",
    "version": 7,
    "active_locales": ["en", "ne", "ko"],
    "translations": {
      "common.save": "Save",
      "common.cancel": "Cancel",
      "auth.failed": "These credentials do not match our records."
    }
  },
  "meta": { "count": 1873, "dynamic": true },
  "error": null
}
```

Headers: `ETag: "<sha1>"`, `Cache-Control: private, no-cache, must-revalidate`.

### Payload shape

`translations` is a **FLAT** map keyed `"<group>.<dot.key>" => "value"`
(e.g. `"common.save"`, `"membership.status.active"`). This is the shape a
Flutter i18n client indexes directly — the key passed to `context.tr('common.save')`
is the map key verbatim.

> Note for consumers: because the keys contain literal dots, do **not** re-nest
> the map. Look strings up by the whole `"group.key"` string.

Only PHP-array group files (`lang/<locale>/<group>.php`) are included. Natural-
language JSON keys (`lang/<locale>.json`) are intentionally **excluded** — that
is the P3 layer, and such keys can contain dots/sentences that do not flatten
cleanly.

### Fallback

A key missing in `{locale}` falls back to the **default-locale** value (the
default-locale group is loaded first, then the requested locale is overlaid on
top), mirroring Laravel's `fallback_locale` chaining that `__()` performs at read
time. So a sparse locale like `ko` (no `lang/ko/*` files yet) still returns a
complete map, filled from `en` until master/tenant `ko` overrides are added.

### Flag behaviour (explicit)

The map is served **regardless** of the `dynamic_i18n` flag:

| Flag | What `translations` contains |
|------|------------------------------|
| **OFF** | Bundled `lang/*.php` file values only. Zero translation-table reads. Apps can adopt the endpoint before the flag flips. |
| **ON**  | File values overlaid with the compiled DB overrides — master (central, platform-wide) then tenant (this tenant's DB) on top. |

`meta.dynamic` reflects the current flag so a client can tell which mode it is in.

### Locale validation

`{locale}` must be in the active/supported set (`Settings::supportedLocales()` —
the registry's active codes when the flag is ON, else the configured supported
list). An unsupported/inactive locale returns:

**Response 404**

```json
{ "data": null, "meta": { "request_id": null }, "error": { "code": "locale_not_supported", "message": "Locale 'xx' is not supported or not active.", "details": { "supported": ["en", "ne", "ko"] } } }
```

---

## Versioning & caching (ETag / 304)

`version` is the global overlay counter (`TranslationOverlay::version()`). It is
bumped whenever a superadmin edits a master string or a tenant edits an override
(`TranslationOverlay::set()` / `bumpVersion()` / `flush()`), which invalidates
every compiled overlay at once.

The strong **ETag** is `"sha1(scope : locale : v<version> : on|off : active_locales)"`,
where `scope` is the tenant cache scope. It therefore changes on any of: a
version bump, the flag flipping, the active-locale set changing, or a different
tenant/locale.

Client flow:

1. First fetch of a locale → store its **per-locale** `ETag`.
2. Subsequent fetches of the SAME locale → send `If-None-Match: "<etag>"`.
   - Unchanged → **304 Not Modified**, empty body (re-use the cached map).
   - Changed → **200** with the new map + new `ETag`.

> A `304` is only ever returned in response to a matching `If-None-Match`. The
> bare `?v=<version>` short-circuit was **removed**: `version` is a single global
> counter with no locale term, so echoing it back could not prove the client had
> already downloaded the requested locale. It would 304-with-empty-body a locale
> the client had never fetched — e.g. a client that stored `version` from
> `GET /en` and then requested `GET /ko?v=<that version>` would receive an empty
> body and render raw untranslated keys. The client must therefore key its cache
> (and its `If-None-Match`) **per locale**; a `?v=` query param is now ignored
> for caching purposes.

The 304 path returns before the (potentially large) map is compiled.

---

## Tests

`tests/Feature/Api/V1/I18n/TranslationApiTest.php` (isolated tenant DBs):

```
DB_DATABASE=fewaoms_test_api_tenant DB_CENTRAL_DATABASE=fewaoms_test_api \
  php artisan test tests/Feature/Api/V1/I18n
```

Covers: file values with flag OFF (and master row ignored); master+tenant
overrides appear with flag ON (tenant wins); ETag present; `If-None-Match` → 304;
a bare `?v=` never 304s (it must return the full map, even cross-locale); a
same-locale repeat at the same version still 304s via `If-None-Match`; version
bump changes the ETag, invalidates the stale ETag, and surfaces the new value;
unsupported locale → 404; the registry endpoint returns active languages with
native names + default.
