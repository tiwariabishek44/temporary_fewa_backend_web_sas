# Findings — 2025-10-17 01:13 — news-notices-api-enhancements

Summary
- Requested change: Extend public news/notices APIs to expose categories, latest feeds, and paginated listings, then validate via Postman.

What exists now
- Routes:
  - Web: `routes/web.php:95-98` serve public news and notices pages via `PublicNewsController`, `PublicNewsShowController`, `PublicNoticesController`, and `PublicNoticeShowController`.
  - API: `routes/api.php:86-104` expose `GET /api/v1/news`, `GET /api/v1/news/{news}`, `GET /api/v1/notices`, `GET /api/v1/notices/{notice}`, plus `POST /api/v1/notices/{notice}/read` behind Sanctum.
- Controllers/Livewire: `App\Http\Controllers\Api\V1\News\NewsController` and `App\Services\PublicSite\Newsroom` handle news listing/detail with cursor pagination and category filtering; `App\Http\Controllers\Api\V1\Notices\NoticeController` and `App\Services\PublicSite\NoticeBoard` power notices including validity filtering and channel metadata; admin CRUD lives in `App\Livewire\Admin\Cms\NewsTable|NewsForm|NewsCategory*` and `App\Livewire\Admin\Cms\NoticeTable|NoticeForm`.
- Views: public blades at `resources/views/public/news/index.blade.php`, `resources/views/public/news/show.blade.php`, `resources/views/public/notices/index.blade.php`, and `resources/views/public/notices/show.blade.php`.
- DB tables: `news`, `news_categories`, `news_category_news`, `news_attachments`, `notices`, `notice_attachments`, `notifications`; existing scopes enforce publish status, validity windows, and category associations.
- Settings keys: no module-specific entries; APIs rely on global locale preferences and caching TTL defaults.

Spec vs Current Gaps
- `/docs/dev/30-modules/news_articles_and_updates.md` (Admin Panel §3, API §4) calls for category-driven filtering; there is no public `GET /api/v1/news/categories` to let clients enumerate active slugs (Postman item currently marked pending).
- Same module (Dashboard Integration §5) expects lightweight “latest N news” consumption; today the client must over-fetch via `/api/v1/news?page_size=N` and trim, with no dedicated endpoint or optional limit parameter.
- `/docs/dev/30-modules/notices.md` (Dashboard Integration §5) mirrors the “latest N notices” requirement; no dedicated API exists beyond the general list.
- API audit (`docs/api/postman-collection.json`) lacks tested flows for cursor pagination (no assertions ensuring `meta.next_cursor` is honored), leaving “get other pages” behaviour unverified.
- New home sections referenced in `docs/tasks/task_home_pages_sections.md` and `task_main_web_updates.md` rely on grouped “news by category” payloads, which the current API does not expose in a single response.

DB Changes (proposed)
- None anticipated; existing `news`/`news_categories`/`notices` schema supports the requested endpoints.

API Changes (proposed)
- Add `GET /api/v1/news/categories` returning active categories (`slug`, localized `name`, ordering) to support filters.
- Expose grouped `GET /api/v1/news/categories/{category}/news` (cursor-based, optional `limit` override) or equivalent multi-category payload for “news by categories” sections.
- Provide `GET /api/v1/news/latest?limit={n}` and `GET /api/v1/notices/latest?limit={n}&valid_only=1` endpoints that reuse existing services but enforce max limits and cache keys.
- Document and test cursor pagination flows (expecting `meta.next_cursor`, `meta.prev_cursor`) so clients can iterate further pages.

UI Changes (proposed)
- Public site may consume new endpoints for category tabs/“latest” widgets; ensure Livewire components match DataTable/search standards if updated.

Risks/Unknowns
- Need confirmation on desired payload for “news by categories” (single category per call vs. multi-category bundle) to avoid over-fetching.
- Latest endpoints must respect caching and feature toggles; double-check invalidation when news/notices update.
- Ensure new routes stay read-only to avoid breaking admin-only REST policy; verify rate limits match existing 60/min throttle.
- Postman updates require dependable seed data (featured news, active categories, valid notices); missing fixtures could cause flaky tests.

Tokens needed (checklist)
- APP_URL (testing) — confirm target environment for Postman runs.
- API_AUTH: Sanctum personal access tokens (existing) — only required if testing authenticated notice read flow.
- If Sanctum → OK to self-generate dev token via tinker? (yes, reuse admin@example.com).
- MAIL_* (if testing forgot-password end-to-end) — not needed for this task.
- PUSH/SMS (if testing push/SMS) — not in scope here.
