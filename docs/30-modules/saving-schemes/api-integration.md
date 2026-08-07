# Saving Schemes — App Integration Guide

Public, read-only API for the **Saving Schemes** (बचत किसिम) module. Use it to show a cooperative's savings-scheme catalogue in the mobile app.

## Base & gating

- Base URL: `https://<tenant>.fewaoms.com/api/v1`
- **No authentication** — all endpoints are public.
- **Module-gated:** if the tenant has not enabled the `saving_schemes` module, every endpoint returns **404**. Treat 404 on the list endpoint as "module not available for this organization" and hide the feature.
- Bilingual: every text field has `_en` and `_ne` variants; both are always returned. Optional `?lang=en|ne` is accepted for parity but does not change which fields are present — render the variant you need.

## Envelope

Every response uses:

```json
{ "data": ..., "meta": { ... }, "error": null }
```

On error, `data` is `null` and `error` is `{ "code": "...", "message": "...", "details": [] }`.

## Endpoints

### GET /api/v1/saving-schemes

List published, active schemes (cursor-paginated).

Query params:
- `category` (int, optional) — filter by category id.
- `q` (string, optional) — case-insensitive match on `name_en`/`name_ne`.
- `limit` (int, optional, 1–50, default 20) — page size.

Response:

```json
{
  "data": {
    "items": [
      {
        "id": 12,
        "name_en": "Daily Saving",
        "name_ne": "दैनिक बचत",
        "category": { "id": 3, "name_en": "Regular Saving", "name_ne": "नियमित बचत" },
        "interest_rate": 8.5,
        "deposit_terms_en": "5 years",
        "deposit_terms_ne": "५ वर्ष",
        "description_en": "…",
        "description_ne": "…",
        "status": "active"
      }
    ]
  },
  "meta": { "next_cursor": "eyJpZCI6MTJ9", "prev_cursor": null },
  "error": null
}
```

Pagination: pass `meta.next_cursor` back as `?cursor=<value>` to fetch the next page. A `null` `next_cursor` means the last page.

### GET /api/v1/saving-schemes/{id}

One scheme (published + active only).

```json
{ "data": { "id": 12, "name_en": "…", "category": { … }, "interest_rate": 8.5, "deposit_terms_en": "…", "deposit_terms_ne": "…", "description_en": "…", "description_ne": "…", "status": "active" }, "meta": {}, "error": null }
```

Returns **404** if the scheme is missing, draft, unpublished, or closed.

### GET /api/v1/saving-scheme-categories

Active categories — use for the filter chips.

```json
{ "data": { "items": [ { "id": 3, "name_en": "Regular Saving", "name_ne": "नियमित बचत", "description_en": null, "description_ne": null } ] }, "meta": {}, "error": null }
```

## Field dictionary

| Field | Type | Notes |
|---|---|---|
| `id` | int | scheme id |
| `name_en` / `name_ne` | string | scheme name |
| `category` | object \| absent | `{ id, name_en, name_ne }` (present on list + show) |
| `interest_rate` | number | annual %, e.g. `8.5` |
| `deposit_terms_en` / `deposit_terms_ne` | string \| null | free-text deposit/maturity duration (पुगिकरण अवधि) |
| `description_en` / `description_ne` | string \| null | free text; render with line breaks preserved |
| `status` | string | always `active` on public endpoints |

## Errors

| HTTP | Meaning |
|---|---|
| 404 | Module disabled for tenant, or scheme not found / not public |
