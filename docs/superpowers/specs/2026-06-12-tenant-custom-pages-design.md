# Tenant Custom Pages — Design

**Date:** 2026-06-12
**Status:** Approved
**Branch:** `feature/tenant-custom-pages`

## Summary

Superadmin can author arbitrary rich-text pages for any tenant from a new
**Pages** tab on the superadmin Tenant Detail screen. Each page renders
publicly on that tenant's domain at `/pages/{slug}` and can be added to the
tenant's public navigation through the existing tenant-admin menu builder,
listed alongside all other public pages.

Generalizes the existing Legal-tab pattern (`tenant_legal_documents`): central
DB storage keyed by `tenant_id`, Trix editor in superadmin, Purifier-sanitized
HTML, public rendering on the tenant domain.

## Decisions (locked)

- **Authoring:** superadmin only. Tenant admins see pages publicly and can link
  them in their menu, but cannot edit content.
- **Storage:** central DB (NOT per-tenant DBs). No tenant migrations, no
  `tenant-schema.sql` regeneration, no `$tenant->run()` for CRUD.
- **Visibility:** public on the tenant domain; draft pages 404 publicly.
- **Per-page controls:** title, editable slug (auto-slugged from title),
  published/draft toggle, rich-text body **with image uploads** (Trix
  attachments).
- **Menu:** published custom pages appear in the tenant-admin menu-builder page
  picker alongside existing public pages.
- **Out of scope (YAGNI):** bilingual bodies (English-only, same as Legal tab),
  tenant-admin editing, page ordering/hierarchy, SEO meta fields.

## Data model

Central migration `create_tenant_custom_pages_table`:

| column        | type                          | notes                                  |
|---------------|-------------------------------|----------------------------------------|
| id            | bigint pk                     |                                        |
| tenant_id     | string, indexed               | FK → tenants.id (cascade on delete)    |
| title         | string                        |                                        |
| slug          | string                        | unique per tenant: `unique(tenant_id, slug)` |
| body          | longtext nullable             | sanitized HTML (Purifier `richtext`)   |
| is_published  | boolean default false         |                                        |
| updated_by    | bigint nullable               | superadmin_users.id                    |
| timestamps    |                               |                                        |

Model `App\Models\TenantCustomPage`:
- `protected $connection = 'central';` (mirrors `TenantLegalDocument`).
- Slug rules: lowercase kebab, `[a-z0-9-]+`, max 100; reserved-slug blocklist
  rejecting collisions with existing first-segment public paths on the tenant
  domain is NOT needed because pages live under the dedicated `/pages/` prefix.
- Scope helper `publishedFor(string $tenantId)`.

## Superadmin UI — "Pages" tab

New tab in `App\Livewire\Superadmin\Tenants\TenantDetail` (after **Legal**),
following the existing tab conventions (`switchTab`, eager hydrate on
`?tab=pages` deep-link, theme tokens, sharp edges, no `dark:` variants).

**List view:** table of the tenant's pages — title, `/pages/{slug}`, published
badge, updated-at — with New Page / Edit / Delete (wire:confirm) actions.

**Create/edit form (inline pane within the tab, like Legal):**
- Title (required). On title input, slug auto-fills via `Str::slug` ONLY while
  the slug field is untouched/empty; once the operator edits the slug it stops
  auto-following.
- Slug (required, validated `[a-z0-9-]+`, unique per tenant, max 100).
- Published toggle.
- Body: `x-superadmin.trix-editor` (same component as Legal) extended with
  attachment support (below).
- Save → sanitize via `Purifier::clean($body, 'richtext')` → persist →
  reflect sanitized HTML back into the editor (same pattern as
  `saveLegalDocument`). Empty body saves as null.

**Trix image uploads:**
- JS `trix-attachment-add` handler POSTs the file to a new superadmin-auth'd
  endpoint `POST /superadmin/tenants/{tenant}/pages/uploads` (route in
  `routes/superadmin.php`, same middleware group as the rest of superadmin).
- Validation: image mime (jpeg/png/webp/gif), max 5 MB.
- Storage: `public` disk under `custom-pages/{tenant_id}/{random}.{ext}`;
  response returns the absolute public URL; handler sets attachment URL +
  removes the progress state. Images are public by design (they render on a
  public page).
- The Purifier `richtext` profile must allow `img[src|alt|width|height]`;
  extend `config/purifier.php` if it currently strips `img`.
- Orphan cleanup (image uploaded then page never saved) is accepted as-is —
  same trade-off every Trix integration makes; not worth a GC job now.

## Public rendering

- Route in `routes/tenant-web.php`:
  `GET /pages/{slug}` → `TenantCustomPageController@show`, name
  `public.custom-page`. No module gate (superadmin-authored, like legal pages).
- Controller: resolve by `tenant('id') + slug`, abort 404 unless
  `is_published`. Render a public-layout view (mirroring the legal page view):
  page title heading + `{!! $page->body !!}` (safe — sanitized at save time).
- Tenant isolation: lookup is always scoped by the current tenant id; a slug
  existing for tenant A must 404 on tenant B.

## Menu-builder integration

Custom pages join the page picker as page nodes with
`page_key = 'custom:{slug}'`:

- `MenuTree::knownPages()` stays static. Add a new
  `MenuTree::customPagesForCurrentTenant(): array` returning the current
  tenant's **published** custom pages as picker entries:
  `page_key: 'custom:{slug}'`, `label_en: title`, `label_ne: title` (no
  translation available), `module: null`. Queried via `TenantCustomPage` on
  the central connection using `tenant('id')`; returns `[]` outside tenant
  context. The MenuBuilder picker concatenates
  `knownPages() + customPagesForCurrentTenant()`.
- `MenuTree::pageKeyRoute()` / `NavLinkResolver::resolvePageNode()` learn the
  `custom:` prefix: resolve to `route('public.custom-page', ['slug' => …])`,
  active pattern `public.custom-page` + matching slug.
- **Stale-link safety:** if the referenced page is unpublished or deleted, the
  resolver returns null and the navbar/footer silently omits the link (same
  mechanism as module-gated pages). Menu config is NOT rewritten — republishing
  the page restores the link.
- Per-request caching: resolve the tenant's published custom pages once per
  request (static/memo) so navbar + footer + picker don't triple-query.

## Error handling

- Slug collision → validation error on the form (unique rule scoped to
  tenant_id).
- Upload failures → Trix attachment removed + toast error.
- Public route: 404 for unknown/unpublished/wrong-tenant slugs.
- Central-DB write failures surface via session flash, same as Legal tab.

## Testing

Feature tests (central context — superadmin Livewire tests work normally;
remember tenant-API/web feature tests 404 without tenant context, so public
rendering is tested at controller/service level plus live verification):

1. CRUD via Livewire: create/edit/delete, slug auto-generation + manual
   override, unique-per-tenant validation, publish toggle.
2. Sanitization: script/iframe/on* stripped on save; `img` preserved.
3. Upload endpoint: auth required, image-only, size cap, stored path shape.
4. Public show: 200 published, 404 draft, 404 wrong tenant (isolation), body
   rendered.
5. MenuTree/NavLinkResolver: custom pages appear in picker; `custom:` resolves
   to the right URL; unpublished/deleted page yields no link; existing static
   pages unaffected.

**Real-browser verification required** (Trix attachments are JS; per project
lessons, tests cannot catch Vite/Alpine/public-page JS issues): create a page
with an image for a test tenant, verify editor upload, public render, and
menu-builder pick + navbar link end-to-end.

## Deploy notes

- One central migration; `deploy.sh` auto-runs migrations. No tenant schema
  changes, no module/permission seeding (not a module).
- nginx: uploaded images live on the `public` disk (`/storage/...`) — already
  served; no new nginx blocks needed.
