# Findings — 2025-10-12 20:38 — cms-pages-route-cache

Summary
- Requested change: Restore the admin Content Pages screen by resolving the missing Livewire binding.

What exists now
- Routes:
  - Web: `GET /admin/content/pages` → `App\Livewire\Admin\Content\PageManager`, `GET /admin/content/pages/{contentPage}/edit` → `App\Livewire\Admin\Content\PageForm`
  - API: none tied to this screen; public content APIs live under `/api/v1/vision/*` per module spec
- Controllers/Livewire: `App\Livewire\Admin\Content\PageManager`, `App\Livewire\Admin\Content\PageForm`
- Views: `resources/views/livewire/admin/content/page-manager.blade.php`, `resources/views/livewire/admin/content/page-form.blade.php`
- DB tables: `content_pages`, `content_sections`, `content_section_fields`
- Settings keys: none specific to Content Pages; brand settings live under `app_settings` per design system

Spec vs Current Gaps
- Board & Vision module expects the admin “Pages” manager to load; cached route metadata still points to the deleted `App\Livewire\Admin\Content\PageTable`, causing a 500 before the Livewire manager can render.
- Route cache should be regenerated whenever Livewire class names change; current cache violates the module’s manageability requirement.

DB Changes (proposed)
- None – schema already matches the module requirements.

API Changes (proposed)
- None – fix limited to Laravel route cache.

UI Changes (proposed)
- None – once routing resolves to `PageManager`, the existing Livewire UI meets the design system constraints.

Risks/Unknowns
- Route cache may be rebuilt in deployment pipelines; ensure `php artisan route:cache` runs after renaming components to avoid stale bindings.
- Need to confirm no other cached artifacts (`config`, `view`) reference the removed `PageTable` class.

Tokens needed (checklist)
- APP_URL (testing): not required for this fix
- API_AUTH: Sanctum or Passport/JWT? (no API calls planned)
- If Sanctum → OK to self-generate dev token via tinker? (n/a)
- MAIL_* (if testing forgot-password end-to-end): not required
- PUSH/SMS: not required
