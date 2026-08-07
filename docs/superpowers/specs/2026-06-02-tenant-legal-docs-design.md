# Per-tenant Legal Documents — Superadmin authoring + public Play-Store links

**Date:** 2026-06-02
**Branch:** `feature/tenant-legal-docs`
**Status:** Approved (design)

## Goal

Let a **superadmin** author a **Privacy Policy** and **Terms & Conditions** for each tenant,
and expose each as a **guaranteed public HTTPS link** suitable for the Google Play Store
console. The link must resolve even when the tenant has never set up their public website CMS
("no frontend URL needed"). English only.

## Decisions (locked with user)

1. **Public URL strategy: dedicated, coexisting URLs.** Do **NOT** touch the existing
   `/privacy-policy` and `/terms-and-conditions` routes (those are the tenant-admin *website CMS*
   pages driven by `PrivacyPolicyPage` and may 404 if unpublished). New routes:
   - `GET /legal/privacy-policy`
   - `GET /legal/terms-and-conditions`
2. **Language: English only.** One rich-text body per document (no `_ne`).
3. **Editor: Trix**, self-hosted as static assets in `public/vendor/trix/` (no npm / no Vite
   rebuild / no manifest dependency). Loaded only on the superadmin tenant-detail page via a
   `@push` stack.
4. **Storage: CENTRAL DB, keyed by `tenant_id`** (deviates from the usual `$tenant->run()`
   tenant-DB pattern on purpose). Rationale: superadmin-owned metadata; one central migration
   covers all existing tenants instantly with **no `tenants:migrate` fan-out and no
   `tenants:dump-schema` regeneration** (a fragile step per prior incidents).
5. **Authoring: superadmin-only** (existing `middleware('superadmin')` group). No tenant-admin
   surface and **no `/api/v1/*` route** — so **no `ApiEndpointDescriptionsSeeder` change needed**.

## Data model

Table `tenant_legal_documents` on the **central** connection (mirror `SuperadminUser`'s
connection handling and the `superadmin_users` migration location):

| column      | type                         | notes                              |
|-------------|------------------------------|------------------------------------|
| id          | bigint PK                    |                                    |
| tenant_id   | string/uuid FK → tenants.id  | match the `tenants` PK type        |
| type        | string                       | `privacy` \| `terms`               |
| body        | longText, nullable           | sanitized HTML                     |
| updated_by  | nullable (superadmin user id)|                                    |
| timestamps  |                              |                                    |

Unique index on `(tenant_id, type)`. Model `App\Models\TenantLegalDocument` on the central
connection.

## Components

- **Superadmin tab "Legal"** in `App\Livewire\Superadmin\Tenants\TenantDetail` — added to the
  `mount()` validation array and the blade tab `foreach`, positioned **immediately after
  "Settings"**. Pane: two Trix editors (Privacy, Terms), a Save action per document, and a
  read-only public-link card per document (Copy button + Open ↗), URL built from the tenant's
  **primary domain** (`$tenant->domains()->where('is_primary', true)->first()`, fallback first).
- **Sanitize on save** with `Mews\Purifier\Facades\Purifier::clean($html, 'richtext')`.
- **Public controller** (new, under `app/Http/Controllers/Web/`) reads the doc for the current
  tenant (`TenantLegalDocument::on(<central>)->where('tenant_id', tenant()->getKey())->where('type', …)`)
  and renders a minimal blade using the existing tenant-aware `layouts.public`. **Empty/missing
  doc still returns HTTP 200** with a "not published yet" placeholder so the Play-Store link never
  404s. Stored HTML is pre-sanitized → render with `{!! $body !!}`.
- **Routes** added to `routes/tenant-web.php` (tenant-domain context).

## Trix integration (Livewire-safe)

- Static `public/vendor/trix/trix.umd.min.js` + `trix.css`, pushed onto the superadmin layout's
  script/style stack only for this page.
- `<trix-editor>` wrapped in `wire:ignore`; an Alpine wrapper listens for `trix-change` and writes
  the HTML into a hidden input bound with `wire:model` (so Livewire re-renders don't clobber the
  editor). Degrades to the bound textarea/input if JS is unavailable.

## Testing (TDD)

- Superadmin save persists sanitized HTML (a `<script>` payload is stripped).
- Public route renders saved content for the correct tenant.
- Empty doc → HTTP 200 placeholder (never 404).
- Link builder uses the tenant's primary domain.

## Out of scope / guardrails

- Do not modify existing `/privacy-policy` `/terms-and-conditions` CMS routes/controllers.
- Do not run `composer dump-autoload` from the worktree (shared/hardlinked vendor hazard).
- Reuse existing superadmin design-token classes so prebuilt CSS covers styling.
