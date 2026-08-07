# API Conventions

This document captures the cross-cutting conventions every `/api/v1/*` endpoint
must follow. Per-module specs live in `docs/30-modules/`; this file is the
short reference for envelope, auth, pagination, and locale negotiation.

## Base Path

All API routes live under `/api/v1/*` and are registered in
`routes/tenant-api.php` (tenant-scoped) and `routes/api.php` (central /
cross-tenant). There is no `v2` yet — when one is added, the prefix changes
and the route file gets a sibling.

## Authentication

- Public endpoints: no auth required.
- Protected endpoints: Laravel Sanctum bearer tokens via the `Authorization`
  header: `Authorization: Bearer <token>`.
- Guards: `sanctum` for API, `web` for browser sessions, `admin` for the
  admin panel.

## Response Envelope

All API responses follow this shape (built via `App\Support\Api\ApiResponse`):

```json
{
  "success": true,
  "data": { ... },
  "meta": { ... },
  "errors": []
}
```

- Singles: `data` is an object (always `->resolve()` a `JsonResource`).
- Lists: `data.items` is an array and `meta.cursors` carries `next` / `prev`.
- Errors: `success: false`, `data: null`, populated `errors` array.

## Localization (canonical: `?lang=`)

**Canonical:** clients select locale per-request with the `?lang=` query
string. Supported values come from `Settings::supportedLocales()` and
currently are `en` and `ne`.

```
GET /api/v1/training?lang=ne
GET /api/v1/news/{slug}?lang=en
```

**Server behaviour:** controllers and API Resources resolve the locale via
`App\Support\I18n\ApiLocale::resolve($request)` before serialising bilingual
fields (`_en` / `_ne` suffixed columns), calling `app()->setLocale($locale)`
where translation strings are also involved. See
`app/Http/Controllers/Api/V1/NcdaBusinessDirectory/*` for a representative
example.

> **Migration note:** older controllers still read
> `$request->input('lang', app()->getLocale())` inline. Those endpoints ignore
> `Accept-Language` and are being moved onto `ApiLocale::resolve()`; prefer the
> helper in all new code.

**Why `?lang=` stays canonical:**
- Cache friendliness: the locale is part of the URL, so CDN / HTTP caches
  segment naturally with no `Vary` foot-gun.
- Debuggability: a copy-pasted curl reproduces the exact response the mobile
  app got.

**`Accept-Language` IS honoured — but only as a fallback.** (Spec change,
2026-07-13. It supersedes the earlier "intentionally NOT honoured" rule.)

**Fallback order** — implemented once in `App\Support\I18n\ApiLocale::resolve()`,
which controllers and API Resources call instead of reading the request themselves:

1. `?lang=` query string, if present and in `Settings::supportedLocales()`.
2. `Accept-Language` header, reduced to its primary subtag — `ne`, `ne-NP`,
   and `ne-NP,ne;q=0.9,en;q=0.8` all resolve to `ne`.
3. `Settings::defaultLocaleApp()` (the tenant's configured app default).

### Why the earlier ban was reversed

The old rule rested on the claim that *"the Flutter mobile app already sends
`?lang=` on every request"*. **That was false.** The app's shared Dio
interceptor attaches `Accept-Language` to every request, but individual
repositories decide whether to add `?lang=` — and the business-directory calls
(`/directory/categories`, `/directory`, `/directory/nearby/gps`) send **no query
string at all**. The locale was therefore dropped on the floor and Nepali users
saw English category names ("Importer" rather than "आयातकर्ता") even though
`name_ne` was populated.

Honouring the header fixes that class of bug for **every client at once**,
rather than shipping a release of each app and waiting for users to update.

### The cache concern, and why it is contained

The original objection — that reading the header silently changes cache keys —
is real, but only for responses a **shared** cache may store. Two properties
contain it:

- **`?lang=` still wins.** Any URL that carries it returns exactly what it
  returned before, so existing cache entries keep their meaning. Locale becomes
  header-dependent only for requests that previously could not express a locale
  at all.
- **Publicly cacheable responses advertise `Vary: Accept-Language`.**
  `App\Http\Middleware\PublicCacheControl` (the `cache.public` route
  middleware) sets it, so a proxy/CDN segments by the header instead of serving
  one locale's body to the other locale's clients.

**When adding a locale-aware endpoint:** call `ApiLocale::resolve($request)` —
never re-read `?lang=` by hand, and never use `$request->input('lang')` (it also
reads the request *body*, so a POST field can shadow the query string).

## Pagination

- Cursor-based (no offset / page numbers). Cursors live under `meta.cursors`
  with `next` and `prev` opaque strings.
- Page size defaults to 20 and is capped per endpoint (see the module spec
  for each list).

## Errors

- Validation errors: `422` with `errors[].field` + `errors[].message`.
- Auth failures: `401` (unauthenticated) or `403` (unauthorised).
- Module-disabled: `404` from `CheckModuleEnabled` middleware (plan ∧
  `tenant_module` mismatch).
- Always return the envelope — never raw exception JSON.

## Related Files

- Envelope helpers: `app/Support/Api/ApiResponse.php`
- Locale resolution: `app/Support/I18n/ApiLocale.php` (`resolve`)
- Locale settings: `app/Support/Settings/Settings.php` (`supportedLocales`,
  `defaultLocaleWeb`, `defaultLocaleApp`)
- Sanctum config: `config/sanctum.php`
- Route definitions: `routes/api.php`, `routes/tenant-api.php`

## Changelog

- 2026-07-13 — **`Accept-Language` is now honoured as a fallback** (supersedes
  the 2026-05-25 ban). The ban's premise — "the mobile app already sends
  `?lang=` on every request" — was false: the business-directory calls send no
  query string, so Nepali users saw English category names. Locale resolution
  is now centralised in `App\Support\I18n\ApiLocale::resolve()`; `?lang=` still
  wins, and `cache.public` responses now emit `Vary: Accept-Language`. Applied
  to the business-directory endpoints; other controllers still reading
  `$request->input('lang')` are pending migration.
- 2026-05-25 — Documented `?lang=` as the canonical locale negotiation
  mechanism after web↔mobile parity audit (T10-013). No code change; this
  formalises pre-existing controller behaviour and clarifies why
  `Accept-Language` is ignored.
