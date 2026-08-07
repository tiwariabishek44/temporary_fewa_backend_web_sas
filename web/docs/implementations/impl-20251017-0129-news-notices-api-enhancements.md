# Implementation — 2025-10-17 01:29 — news-notices-api-enhancements

Changes
- Files touched:
  - app/Http/Controllers/Api/V1/News/NewsController.php
  - app/Http/Controllers/Api/V1/Notices/NoticeController.php
  - app/Services/PublicSite/Newsroom.php
  - app/Services/PublicSite/NoticeBoard.php
  - routes/api.php
  - docs/api/postman-collection.json
  - lang/en/news.php
  - lang/ne/news.php
  - tests/Feature/Api/V1/News/NewsCategoryApiTest.php
  - tests/Feature/Api/V1/News/NewsByCategoryApiTest.php
  - tests/Feature/Api/V1/News/NewsLatestApiTest.php
  - tests/Feature/Api/V1/Notices/NoticeLatestApiTest.php
- New routes:
  - GET /api/v1/news/categories
  - GET /api/v1/news/categories/{newsCategory:slug}/news
  - GET /api/v1/news/latest
  - GET /api/v1/notices/latest
- New settings/keys:
  - None

Migrations Applied
- None (no schema changes required).

Tests
- PHPUnit:
  - ./vendor/bin/phpunit --testsuite=Feature --filter=News
  - ./vendor/bin/phpunit --testsuite=Feature --filter=NoticeLatestApiTest
- Newman:
  - Not run (Postman collection updated with assertions; please execute in target environment if needed).

Screenshots / Evidence
- Not captured (API response verification handled via PHPUnit + Postman assertions).

Post-Deploy Checks
- php artisan optimize:clear (ensures cache flush for new cached payloads).
- Verify public `/api/v1/news/*` and `/api/v1/notices/*` endpoints with seeded content (categories, published rows).
- Refresh cached responses (Newsroom/NoticeBoard caches invalidate automatically on update timestamps).

Follow-ups
- Coordinate with frontend/mobile teams to integrate new endpoints (category listings, latest widgets).
- Consider adding seeded demo data for categories/notices so Postman samples return richer payloads out of the box.
