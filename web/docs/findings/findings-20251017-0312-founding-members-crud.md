# Findings — 2025-10-17 03:12 — founding-members-crud

Summary
- Requested change: Add a dedicated Founding Members module mirroring board member CRUD, with admin CRUD screens, seeded permissions, and public APIs (without role/title fields).

What exists now
- Routes:
  - Web: `GET /admin/board/members`, `GET /admin/board/members/create`, `GET /admin/board/members/{boardMember}/edit`
  - API: `GET /api/v1/board/members`
- Controllers/Livewire: `App\Livewire\Admin\Board\MemberTable`, `App\Livewire\Admin\Board\MemberForm`, `App\Http\Controllers\Api\V1\Board\MemberController`
- Views: `resources/views/livewire/admin/board/member-table.blade.php`, `resources/views/livewire/admin/board/member-form.blade.php`
- DB tables: `board_members`, `vision_pages`
- Settings keys: None specific to board/founding members beyond generic `app_settings`/`theme_settings`

Spec vs Current Gaps
- Module docs only cover Board & Vision; there is no schema or UX for Founding Members.
- Admin navigation and Livewire components exist solely for board members; founding members cannot be created, edited, or listed.
- No seeded permissions, policies, or middleware guards for a founding member section.
- API only exposes `/api/v1/board/members`; the app has no way to fetch founding members.
- Tests and translations cover board members only; founding requirements (fields sans role) are undefined.
- Design system mandates DataTable usage and bilingual fields, but there is no implementation for the founding list/forms.

DB Changes (proposed)
- New `founding_members` table with bilingual name fields, optional bios, portrait path (public disk), order index, `is_active`, `publish_status`, `published_at`, audit columns; omit role/title column per request; add indexes for `publish_status`, `is_active`, `order_index`.
- Factory and model for `FoundingMember`; optionally seed exemplar data for fixtures/tests.

API Changes (proposed)
- Endpoint: `GET /api/v1/founding-members?page_size=24&cursor=&lang=en|ne`
- Response: `{ "data": { "items": [ { "id", "full_name", "photo_url", "bio", "order_index", "published_at" } ] }, "meta": { "next_cursor", "prev_cursor", "page_size" }, "error": null }`
- Errors: `VALIDATION_ERROR` for bad pagination values.

UI Changes (proposed)
- Admin pages: new Livewire DataTable (`App\Livewire\Admin\Founding\MemberTable`) and form (`MemberForm`) under `/admin/founding-members/*`, aligned with design system components and bilingual fields without role inputs.
- Navigation: add “Founding members” entry to dashboard navigation with new permission gate.
- Localization: add `lang/en|ne` strings for labels, validation, toasts.
- Public/App: optionally expose founding members on public site if required (confirm placement).

Risks/Unknowns
- Need confirmation whether founding members appear on public web, app, or both, and how they differ visually from board listing.
- Clarify if publish workflow mirrors board members (draft/published/archived) or simplified.
- Determine permission names (`founders.manage`?) and which default roles receive them.
- Confirm if bios/photos follow same validation (square portrait requirement) and if any additional metadata (tenure, contribution) is needed.
- Verify whether founding members should appear in existing navigation grouping or under a new section.

Tokens needed (checklist)
- APP_URL (testing) — please confirm the base URL when we run end-to-end checks.
- API_AUTH: Sanctum or Passport/JWT? — routes reference Sanctum; can we self-generate a dev token via tinker?
- If Sanctum → OK to self-generate dev token via tinker? (yes/no)
- MAIL_* (if testing forgot-password end-to-end)
- PUSH/SMS (if testing push/SMS)
