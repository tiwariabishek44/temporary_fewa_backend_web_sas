# Compliance & Regulation Module — Completion Design Spec

- **Date:** 2026-05-18
- **Module slug:** `legal_documents` (unchanged — internal identifier)
- **Display name:** Compliance & Regulation
- **Surfaces affected:** fewaoms-saas web (admin — done; API V1 — new; public tenant pages — new), NCDA Flutter app (new feature)
- **Type:** Port completion. The web admin surface already exists; this spec covers the remaining consumer-facing surfaces.

## 1. Goal

Finish porting the "Law, Policies & Compliance" module (originally built in the `fngsgja` demo app, web-admin only) into fewaoms-saas as a universal, installable module named **Compliance & Regulation**, and consume it in the NCDA mobile app.

A tenant admin publishes regulatory/legal documents under admin-defined categories. Each document has bilingual rich-text bodies (English + Nepali) and zero or more ordered PDF attachments. Members read these documents on the tenant's public website and inside the mobile app.

## 2. Current state (already implemented — do NOT rebuild)

The web **admin** surface is complete in fewaoms-saas:

- Models: `LegalCategory`, `LegalDocument`, `LegalDocumentAttachment` (`web/app/Models/`)
- Livewire admin: `Admin/Legal/LegalPage`, `LegalCategoryForm`, `LegalCategoryTable`, `LegalDocumentForm`, `LegalDocumentTable`
- Tenant migrations (already applied): `legal_categories`, `legal_documents`, `legal_document_attachments`
- Admin routes in `routes/tenant-web.php`, gated by `module:legal_documents` + `admin.permission:legal.view|legal.manage`
- Permissions seeded: `legal.view`, `legal.manage` (`RolesAndPermissionsSeeder`)
- Module entry `legal_documents` in `config/modules.php`

**Architecture note.** `fngsgja` uses a single shared DB with `sub_org_id` columns and "master-scoped content". fewaoms-saas gives each tenant its own database, so the ported `legal_*` tables correctly have no `sub_org_id` — each tenant owns its own rows. Module gating is done by the existing `module:` middleware (`CheckModuleEnabled`) reading `config/modules.php`, not by `fngsgja`'s `EnsureSubOrgModuleEnabled`.

## 3. Data model (already migrated — reference only)

### 3.1 `legal_categories`
`id`, `slug` (unique), `name_en`, `name_ne`, `description_en?`, `description_ne?`, `sort_order` (default 0), `is_active` (default true), timestamps. Indexes: `is_active`, `sort_order`.

### 3.2 `legal_documents`
`id`, `legal_category_id` (FK → restrictOnDelete), `slug` (unique), `title_en`, `title_ne`, `body_en?` (longtext, sanitized HTML), `body_ne?`, `status` enum(`draft`,`published`) default `draft`, `effective_from?` (date), `published_at?` (timestamp), `created_by?`/`updated_by?` (FK → admin_users), timestamps. Indexes: `status`, `published_at`, `effective_from`. `LegalDocument::scopePublished()` already exists.

### 3.3 `legal_document_attachments`
`id`, `legal_document_id` (FK → cascade), `file_id` (FK → `files`, cascade), `caption_en?`, `caption_ne?`, `order_index` (default 0), timestamps. Index `[legal_document_id, order_index]`.

## 4. Work item 1 — Make the module universal & rebrand

Edit the `legal_documents` entry in `config/modules.php`:

- `name` → `'Compliance & Regulation'`
- `description` → short sentence describing regulatory document publishing
- `icon` → `'shield-check'`
- `category` → `'Compliance'`
- `default_sectors` → `['*']`
- Keep `default_install => false`, `plan_capability => 'documents'`, slug `legal_documents`, permissions unchanged.

Add localization files:
- `lang/en/legal.php` — display strings: nav label "Compliance & Regulation", section titles, empty states, "Effective from", "Attached documents", "Download PDF".
- `lang/ne/legal.php` — Nepali equivalents.

Update any admin page title / nav group label that currently reads "Legal Documents" to use the new lang key. The internal slug, route names (`admin.legal.*`), table names, model names, and permission names all stay as-is.

## 5. Work item 2 — API V1 (new)

New controller `app/Http/Controllers/Api/V1/Legal/LegalController.php`, mounted in `routes/tenant-api.php` inside a `Route::middleware('module:legal_documents')` group, alongside the existing authenticated tenant API routes.

### 5.1 Endpoints

```
GET /api/v1/legal/categories
    → active categories (sort_order, then name), each with published_document_count
    → envelope: ApiResponse::success(['items' => [...]])

GET /api/v1/legal/categories/{category:slug}/documents?cursor=&page_size=&lang=
    → cursor-paginated PUBLISHED document summaries for the category
    → envelope: ApiResponse::success(['items' => [...]], ['next_cursor','prev_cursor','page_size'])

GET /api/v1/legal/documents/{document:slug}?lang=
    → single PUBLISHED document: bilingual title + body, effective_from,
      published_at, category summary, ordered attachments [{id,name,url,size_bytes,caption}]
    → envelope: ApiResponse::success($resource->resolve())
```

Mirror the existing `Api/V1/Downloads/DownloadController` for pagination/envelope conventions: `page_size` clamped to a sane range, `cursor` query param, `lang` query param defaulting to `app()->getLocale()`. Only `status = published` documents are ever returned; `{document:slug}` route-model-binding must additionally enforce the published scope (404 on draft).

### 5.2 API Resources

- `app/Http/Resources/Legal/LegalCategoryResource.php` — id, slug, name (both locales), description, published_document_count.
- `app/Http/Resources/Legal/LegalDocumentSummaryResource.php` — id, slug, title (both locales), effective_from, published_at, has_attachments.
- `app/Http/Resources/Legal/LegalDocumentResource.php` — adds body (both locales), category summary, attachments array.

Resources expose both `_en` and `_ne` fields; the mobile client picks the locale (consistent with other fewaoms-saas APIs). Attachment `url` resolves through the existing `files` table / file URL accessor.

### 5.3 API tester sync (mandatory)

Add the three endpoints to `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit as the route changes (project rule: every `/api/v1/*` change updates the seeder).

## 6. Work item 3 — Public tenant web pages (new)

Mirror the existing News public pattern (`PublicNewsController` + `PublicNewsShowController`, single-action invokable controllers).

### 6.1 Controllers & routes

- `app/Http/Controllers/Web/PublicLegalController.php` — index: lists active categories, each with its published documents.
- `app/Http/Controllers/Web/PublicLegalShowController.php` — document detail.

Routes in `routes/tenant-web.php`, in the public (non-admin) group, gated by `module:legal_documents`:

```
GET /legal                     PublicLegalController        name: public.legal
GET /legal/{document:slug}      PublicLegalShowController    name: public.legal.show
```

Route-model binding enforces the published scope. Module-disabled → 404 (handled by the `module:` middleware).

### 6.2 Views

- `resources/views/web/legal/index.blade.php` — categories with grouped document lists.
- `resources/views/web/legal/show.blade.php` — breadcrumb, locale-aware title, "Effective from {date}" line, sanitized RTE body, "Attached documents" section rendering each PDF with an inline `<embed type="application/pdf">` plus a download link.

Locale-aware field selection based on `app()->getLocale()`. Published-only; drafts never reachable.

### 6.3 Nav / footer

Add a conditional "Compliance & Regulation" link to the public site nav and footer components, rendered only when the tenant has the `legal_documents` module enabled (same conditional pattern other module-gated links already use). Label from `lang/*/legal.php`.

## 7. Work item 4 — NCDA mobile feature (new)

New feature directory `lib/features/legal/` in `fewaoms_clients_apps/ncda`, structured to mirror the existing `downloads` feature.

### 7.1 Structure

```
lib/features/legal/
  legal.dart                       (barrel export)
  data/
    legal_repository.dart          (abstract)
    legal_repository_impl.dart     (Dio-backed)
  models/
    legal_category.dart
    legal_document.dart
    legal_attachment.dart
  bloc/
    legal_categories_cubit.dart    + state
    legal_documents_cubit.dart     + state (cursor pagination)
    legal_document_detail_cubit.dart + state
  view/
    legal_categories_page.dart     (entry: list of categories)
    legal_documents_page.dart      (documents within a category)
    legal_document_detail_page.dart
```

### 7.2 Rendering

- HTML body rendered via `flutter_widget_from_html_core` — **new dependency**, add to `pubspec.yaml`.
- PDF attachments rendered via `pdfx` (already in `pubspec.yaml`): a card per attachment with first-page preview, filename/caption, and an "Open externally" action (`url_launcher`, add if missing).
- Models carry both `_en`/`_ne` fields with a `displayTitle(BuildContext)` / `displayBody(BuildContext)` helper that selects by current app locale.

### 7.3 Navigation entry

Add a "Compliance & Regulation" entry to the NCDA Resources page (`lib/features/resources/view/resources_page.dart`), opening `LegalCategoriesPage`. NCDA has no dynamic mobile module gating — the entry is static; the server-side `module:legal_documents` middleware is the real gate. Add bilingual l10n strings to the NCDA `.arb` files (`app_en.arb`, `app_ne.arb`) and regenerate localizations.

## 8. Testing strategy

### 8.1 Web (PHPUnit, `web/tests/Feature/`)

1. `Api/V1/LegalApiTest` — categories list returns published counts; documents list paginates by cursor; document detail includes attachments; draft document → 404; module disabled → 404; `lang` param respected.
2. `Web/LegalPublicAccessTest` — module enabled → 200; disabled → 404; draft never visible; locale switch picks correct fields; nav link conditionally rendered.

(The existing admin Livewire surface is already covered / out of scope for new tests here unless gaps are found.)

### 8.2 Mobile (`fewaoms_clients_apps/ncda/test/features/legal/`)

1. `legal_categories_cubit_test.dart` — load success / failure / empty.
2. `legal_documents_cubit_test.dart` — first page, loadMore (cursor), error retry.
3. `legal_document_detail_cubit_test.dart` — loads document, parses attachments.
4. `legal_repository_impl_test.dart` — Dio mocks for all three endpoints incl. 404 paths.
5. `legal_categories_page_widget_test.dart` — renders list, tap navigates.
6. `legal_document_detail_page_widget_test.dart` — renders HTML body, renders attachment cards.

### 8.3 Manual smoke checklist (recorded in PR)

- [ ] Admin: create category, create draft document, attach 2 PDFs, publish.
- [ ] API: `/api/v1/legal/categories` returns the category with count 1; documents list paginates; detail returns body + 2 attachments; draft slug → 404.
- [ ] Public web: `/legal` lists the category + published document; document page renders body + inline PDFs + download links; locale switch toggles language; draft not reachable.
- [ ] Module disabled on a tenant: `/legal` → 404, `/api/v1/legal/*` → 404, nav link hidden.
- [ ] NCDA app: Resources → "Compliance & Regulation" → categories → documents → detail renders HTML body + PDF cards; "Open externally" launches.

## 9. Out of scope (explicit non-goals)

- Document versioning / history.
- Acceptance / acknowledgement flow ("user must accept latest policy").
- Full-text search across documents.
- Push notification on publish.
- Document expiry (`expires_at`) auto-hide.
- Per-document download analytics.
- NAMF and sanakishan mobile apps — the web module is universal (`['*']`); those apps can adopt the same `legal` Flutter feature later by copying it.
- Changes to the existing web admin surface (it is already complete).

## 10. Implementation sequencing (high level)

To be detailed by `superpowers:writing-plans`.

1. Module config rebrand + universal sectors + `lang/*/legal.php`.
2. API V1: resources → controller → routes → `ApiEndpointDescriptionsSeeder` → `LegalApiTest`.
3. Public web: controllers → routes → views → nav/footer → `LegalPublicAccessTest`.
4. NCDA mobile: `pubspec.yaml` deps → models → repository → cubits → pages → Resources entry → l10n → tests.
5. Manual smoke checklist + PRs (web + NCDA).
