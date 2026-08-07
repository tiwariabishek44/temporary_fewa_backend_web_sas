# Findings — 2025-10-12 19:55 — cms-pages-fixed

Summary
- Requested change: Convert the admin “Pages” area from a custom-page builder into a fixed set of seeded CMS pages with per-page tabs and disable ad-hoc page creation.

What exists now
- Routes:
  - Web: `GET /admin/content/pages` (Livewire `PageTable`), `GET /admin/content/pages/create`, `GET /admin/content/pages/{contentPage}/edit`.
  - API: `GET /api/v1/pages`, `GET /api/v1/pages/{slug}` (public/app consumption).
  - Public web: `/` (`PublicHomeController`), `/about`, `/contact` resolve content via `ContentPageService`.
- Controllers/Livewire: `App\Livewire\Admin\Content\PageTable`, `App\Livewire\Admin\Content\PageForm`, `App\Http\Controllers\Api\V1\Content\PageController`, `App\Services\Content\ContentPageService`, public controllers (`PublicHomeController`, `PublicAboutController`, `PublicContactController`).
- Views: `resources/views/livewire/admin/content/page-table.blade.php`, `resources/views/livewire/admin/content/page-form.blade.php`, public views rely on `resources/views/public/*`.
- DB tables: `content_pages`, `content_sections`, `content_section_fields`.
- Settings keys: none tied directly to CMS pages yet.

Spec vs Current Gaps
- The current admin UX still offers a “Create Page” flow with arbitrary sections, conflicting with the requirement for a fixed list of seeded pages (Design System §6 discourages bespoke per-screen builders; Information Architecture lists specific public pages).
- No seeding exists to guarantee the required slugs (`home`, `contact`, `about`, `privacy-policy`, `terms-and-conditions`, `our-vision`) across environments, so prod/dev parity is manual.
- Admin list view is a generic paginated table, not the tabbed fixed-page experience the owner expects; it still exposes publish/archive toggles for non-existent custom pages.
- The dynamic section builder allows arbitrary components/fields, while the new direction calls for curated, per-page sections planned individually.
- Tests (`ContentPageAccessTest`) still assert access to the create route; the new flow removes that route/path.

DB Changes (proposed)
- Add a boolean flag (`is_system`) or enum on `content_pages` to lock seeded records and drive UI logic; seed initial rows for Home, Contact Us, About Us, Privacy Policy, Terms & Conditions, Our Vision with default draft content.
- Optionally add seeder entries for canonical slugs via a dedicated seeder (e.g., `ContentPagesSeeder`) and ensure it is idempotent for all environments.
- Preserve `content_sections`/`content_section_fields` for future bespoke sections, but consider storing planned layouts per slug instead of admin-defined entries.

API Changes (proposed)
- Ensure `/api/v1/pages` returns the seeded set in a stable order (e.g., by `display_order` or predefined list) and hides creation status fields that are now irrelevant.
- Confirm `/api/v1/pages/{slug}` handles unpublished seeded pages gracefully (e.g., fallback copy) while still preventing access to non-fixed slugs.

UI Changes (proposed)
- Replace the admin index view with a tabbed interface listing the fixed pages, removing the “Create” action and redirecting `/admin/content/pages/create` to the tab view.
- Provide per-tab placeholders ready for bespoke section editors; for now show “No sections yet” messaging while preserving content metadata inputs (titles, SEO).
- Gate publish/archive toggles to seeded records only and ensure localization inputs remain available for each fixed page.

Risks/Unknowns
- Need confirmation on final slug naming conventions (camel vs kebab) and any additional fixed pages beyond the six listed.
- Clarify initial copy/meta defaults for seeded pages and how localization will be provided.
- Decide whether the generic `content_sections` structure remains medium-term or if each page gets bespoke tables (impacts migration scope).
- Understand how public controllers depending on dynamic sections (home hero/features) should behave while sections are “coming soon.”
- Ensure RBAC remains correct when removing the create route; may need new permission semantics per page.

Tokens needed (checklist)
- APP_URL (for e2e)
- API_AUTH: Sanctum or Passport/JWT?
- If Sanctum → OK to self-generate dev token via tinker? (yes/no)
- MAIL_* (if testing forgot-password end-to-end)
- PUSH (FCM server key) [optional]
- SMS (Aakash API key) [optional]
