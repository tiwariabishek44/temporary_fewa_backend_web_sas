# Implementation — 2026-06-02 12:14 — tenant-legal-docs

Per-tenant Privacy Policy + Terms & Conditions authored by superadmin, exposed
on guaranteed-public HTTPS links for the Google Play Store console.

Spec: `docs/superpowers/specs/2026-06-02-tenant-legal-docs-design.md` (approved).
Branch: `feature/tenant-legal-docs`.

## What shipped

- **Central storage.** New table `tenant_legal_documents` on the **central**
  connection, keyed by `tenant_id` (string FK → `tenants.id`) + `type`
  (`privacy` | `terms`), `longText body` (sanitized HTML, nullable),
  `updated_by` (superadmin user id). Unique index `(tenant_id, type)`, FK with
  `cascadeOnDelete`. One central migration covers every tenant — no
  `tenants:migrate` fan-out, no `tenants:dump-schema` regeneration.
- **Model** `App\Models\TenantLegalDocument` pinned to `central` (mirrors
  `SuperadminUser`), with `TYPE_PRIVACY` / `TYPE_TERMS` constants and a
  `bodyFor(tenantId, type)` helper.
- **Superadmin "Legal" tab** added immediately after "Settings" in
  `TenantDetail`:
  - `legalPrivacyBody` / `legalTermsBody` string props, `legalLoaded` flag.
  - `'legal'` added to `mount()` deep-link validation array + `switchTab()`
    lazy-load + eager hydrate on `?tab=legal`.
  - `loadLegalTab()` reads both bodies from the central table directly (NO
    `$tenant->run()` — storage is central).
  - `savePrivacy()` / `saveTerms()` → `saveLegalDocument()` sanitizes with
    `Purifier::clean($html, 'richtext')` and `updateOrCreate`s, stamping
    `updated_by = auth('superadmin')->id()`. The sanitized result is reflected
    back into the editor-bound prop.
  - `getLegalLinksProperty()` computed prop exposes store-ready URLs.
- **Public-link builder** `App\Support\Legal\LegalDocumentLink::urlFor()` builds
  `https://<primary-domain>/legal/<path>` from the tenant's primary domain
  (`is_primary` first, else first domain), null when no domain exists.
- **Trix editors** (self-hosted static, no npm/Vite):
  - `public/vendor/trix/trix.umd.min.js` + `trix.css` (Trix 2.1.15, MIT).
  - Loaded only on this page via `@once @push('head')`/`@push('scripts')` onto
    the superadmin layout's existing `@stack('head')`/`@stack('scripts')`.
  - Reusable component `resources/views/components/superadmin/trix-editor.blade.php`:
    `<trix-editor>` + paired hidden input inside `wire:ignore`; Alpine wrapper
    `@entangle`s the Livewire prop, seeds the editor on init, writes
    `trix-change` HTML back, and `$watch`es for server-pushed changes with a
    `syncing` guard against feedback loops. Degrades to a `wire:model` textarea
    under `<noscript>`.
  - Public-link card per doc: `<code>` URL + Copy (Alpine `navigator.clipboard`)
    + Open ↗. Placeholder shown when the tenant has no domain yet.
- **Public routes + controller + view** (coexist with existing CMS routes):
  - `GET /legal/privacy-policy` → `public.legal.privacy-policy`
  - `GET /legal/terms-and-conditions` → `public.legal.terms-and-conditions`
  - Registered in `routes/tenant-web.php` **before** the `module:legal_documents`
    `/legal/{document:slug}` catch-all so the literal paths win (verified via
    route dump). Ungated — never 404s.
  - `App\Http\Controllers\Web\TenantLegalController` reads the central doc for
    the current `tenant('id')`, re-sanitizes on render (defense in depth), and
    renders `public.legal-document` on `layouts.public`. Empty/blank/missing →
    **HTTP 200** with a "not been published yet" placeholder.
  - `resources/views/public/legal-document.blade.php` — minimal centered prose
    container; `{!! $body !!}` (body is pre-sanitized).

## Did NOT touch (per guardrails)

- Existing `/privacy-policy`, `/terms-and-conditions` CMS routes/controllers/views.
- The `legal_documents` module's `/legal`, `/legal/{document:slug}` routes.
- No `composer dump-autoload`, no `npm`/Vite build.
- No `/api/v1/*` route → no `ApiEndpointDescriptionsSeeder` change.

## Migrations

- `2026_06_02_120000_create_tenant_legal_documents_table` (CENTRAL connection;
  reversible `down()` drops the table).

## Routes added

- `GET /legal/privacy-policy`        → `public.legal.privacy-policy`
- `GET /legal/terms-and-conditions`  → `public.legal.terms-and-conditions`

## Files touched

Created:
- `database/migrations/2026_06_02_120000_create_tenant_legal_documents_table.php`
- `app/Models/TenantLegalDocument.php`
- `app/Support/Legal/LegalDocumentLink.php`
- `app/Http/Controllers/Web/TenantLegalController.php`
- `resources/views/public/legal-document.blade.php`
- `resources/views/components/superadmin/trix-editor.blade.php`
- `public/vendor/trix/trix.umd.min.js`
- `public/vendor/trix/trix.css`
- `tests/Feature/Superadmin/TenantLegalDocsTest.php`
- `docs/implementations/impl-20260602-1214-tenant-legal-docs.md`

Modified:
- `app/Livewire/Superadmin/Tenants/TenantDetail.php` (additive: props, load/save
  methods, computed link prop, `'legal'` in tab array + switchTab/mount)
- `resources/views/livewire/superadmin/tenants/tenant-detail.blade.php` (Legal
  tab nav entry + Legal pane + `@once` Trix asset push)
- `routes/tenant-web.php` (import + two routes)

## Tests

Command (dedicated worktree test DB pair):

```
DB_DATABASE=lak_legaldocs_tenant DB_CENTRAL_DATABASE=lak_legaldocs_central \
  php artisan test --filter=TenantLegalDocsTest
```

Result: **Tests: 12 passed (23 assertions)**. Coverage:
1. Save privacy/terms persists to central table + strips `<script>` payload.
2. Public controller renders the saved body for the correct tenant; render is
   tenant-scoped (a different tenant does not see another's body).
3. Empty/missing AND whitespace-only body → 200 placeholder.
4. Link builder uses primary domain, prefers primary over other domains,
   returns null without any domain.
5. Legal tab hydrates bodies on `switchTab('legal')`.

Cross-check: ran together with `TenantSeoSurfaceTest` (same `CreatesTenant` +
`tenancy()->initialize` pattern) → **15 passed (31 assertions)**.

### Note on TenantDetailSettingsTest

When run against a freshly-created dedicated test DB, the pre-existing
`TenantDetailSettingsTest` fails 6/6 in `setUp` with `Lock wait timeout
exceeded` on the `sectors` table + `Unknown database 'tenantacme'`. This is a
pre-existing test-isolation quirk: that test calls `$this->seed(SectorSeeder)`
via Artisan (runs OUTSIDE the test transaction → lock-wait), unlike the
`CreatesTenant` trait which instantiates the seeder inside the transaction
specifically to avoid this. It is **not** caused by this feature — the diff to
`TenantDetail.php` is purely additive (97 insertions, 1 line edited to add
`'legal'` to the tab array) and touches none of the methods that test exercises.
`DomainsPaneTest` (same file group) passes 10/10.

## Code-review fixes (2026-06-02, follow-up commit)

1. **Trix assets now load on click, not just deep-link.** The Trix CSS/JS were
   injected with `@once`+`@push('head')`+`@push('scripts')`, which Livewire does
   NOT inject on an AJAX component update — so reaching the Legal tab via
   `wire:click="switchTab('legal')"` rendered a bare, non-functional editor.
   Replaced with Livewire's `@assets ... @endassets` block (self-deduping,
   injected on the first component update too), kept inside the legal pane.
2. **Body validation added; dead `@error` is now live.** `savePrivacy()` /
   `saveTerms()` now `$this->validate([...'max:'.self::LEGAL_BODY_MAX])`
   (`LEGAL_BODY_MAX = 200000`, ~200KB) before persisting, so the `@error` block
   in `components/superadmin/trix-editor.blade.php` activates and the longText
   body is capped. Two new tests assert an oversize body is rejected with a
   `max` error and not persisted.

Re-ran `--filter=TenantLegalDocsTest`: **14 passed (30 assertions)**.

## Post-merge polish (2026-06-02, branch `fix/tenant-legal-docs-polish`)

Two issues found after merge/deploy:

**A. Trix toolbar icons invisible on the dark theme.** Trix 2.x draws toolbar
glyphs as BLACK SVG `background-image`s on the `::before` pseudo-element;
darkening the toolbar made them dark-on-dark. Fixed by *lightening the glyphs*:
`filter: invert(1)` on `.trix-button--icon::before` (black → white), base opacity
bumped to 0.85, hover to 1. The `.trix-active` button keeps a light-blue
background, so its icon stays DARK (`filter: none`) for contrast; disabled icons
are inverted at 0.3 opacity. Editor text is light (gray-200) on the gray-800
surface, links are blue-300, placeholder gray-400. All rules are scoped under a
new `.legal-trix-scope` wrapper class on the legal pane so nothing leaks to other
pages.

**B. Public-link card showed a bare label, not the FQDN (`https://test/...`).**
Root cause = **code, not data**. The central `domains` table legitimately stores
subdomains as a bare LABEL (no dot, e.g. `test`); the platform expands them to
`<label>.<app.domain>` everywhere via `App\Support\Domains\CanonicalHost` (the
single source of truth shared by tenancy `app.url` + the SEO layer).
`LegalDocumentLink` had used the raw `$domain->domain` string, bypassing that
expansion. Fixed by delegating host construction to `CanonicalHost::hostFor()`
and improving domain selection to prefer the canonical-eligible primary, then any
primary, then a verified custom FQDN, then the first row. Now a `test` tenant
yields `https://test.fewaoms.com/legal/privacy-policy` and a verified custom
domain (e.g. `ncda.fewaoms.com`) is used verbatim. Added 3 tests:
bare-label→FQDN expansion (asserts NOT `https://test/`), verified-FQDN-beats-bare
-label, and an always-valid-absolute-HTTPS-FQDN regex check.

Re-ran `--filter=TenantLegalDocsTest`: **17 passed (34 assertions)**.

## Post-deploy checks

- Central migration runs on deploy (`php artisan migrate` on central). No tenant
  migration / schema-dump step needed.
- Confirm `public/vendor/trix/*` ships (it is NOT gitignored; `/public/build`,
  `/public/hot`, `/public/storage` are the only ignored public paths).
- Spot-check `https://<tenant-domain>/legal/privacy-policy` returns 200 (with
  placeholder before authoring).

## Follow-ups (optional)

- Add a per-tenant factory for `TenantLegalDocument` if future tests need bulk
  fixtures (not required now).
- Consider surfacing a "last updated by / at" line in the public footer if legal
  review demands it (out of scope per spec).
