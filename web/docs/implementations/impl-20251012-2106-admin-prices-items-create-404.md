# Implementation — 2025-10-12 21:06 — admin-prices-items-create-404

Changes
- Files touched:
  - routes/web.php
  - tests/Feature/Admin/Prices/ItemFormAuthorizationTest.php
- New routes:
  - GET `/admin/prices/categories/{priceCategory}/edit` → `admin.prices.categories.edit`
  - GET `/admin/prices/items/{priceItem}/edit` → `admin.prices.items.edit`
- New settings/keys:
  - None

Migrations Applied
- None

Tests
- PHPUnit:
  - `php artisan test --filter=ItemFormAuthorizationTest` *(fails: migration `2025_10_12_140838_create_news_table` defines FK to `files` table that has not migrated yet; existing schema issue prevents run)*
- Newman:
  - Not run

Screenshots / Evidence
- Not captured

Post-Deploy Checks
- Clear and rebuild route cache (`php artisan route:clear` → `php artisan route:cache`) to ensure new URIs load.

Follow-ups
- Audit remaining admin routes that use `{resource}` without `/edit` suffix to prevent similar 404 collisions; schedule fixes as needed.
