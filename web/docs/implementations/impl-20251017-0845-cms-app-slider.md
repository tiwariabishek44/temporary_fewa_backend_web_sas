# Implementation — 2025-10-17 08:45 — cms-app-slider

Changes
- Files touched:
  - app/Support/Content/BannerFeedService.php
  - app/Http/Controllers/Api/V1/AppSlider/AppSliderController.php
  - app/Http/Controllers/Api/V1/Banners/BannerController.php
  - app/Http/Requests/Api/V1/AppSlider/GetAppSliderRequest.php
  - app/Http/Requests/Api/V1/Banners/GetBannersRequest.php
  - app/Livewire/Admin/Cms/AppSliderForm.php
  - app/Livewire/Admin/Cms/AppSliderTable.php
  - resources/views/livewire/admin/cms/app-slider-form.blade.php
  - resources/views/livewire/admin/cms/app-slider-table.blade.php
  - resources/views/components/icon.blade.php
  - resources/views/layouts/dashboard.blade.php
  - lang/en/cms.php, lang/ne/cms.php, lang/en/nav.php, lang/ne/nav.php
  - routes/web.php, routes/api.php
  - database/seeders/BannerSlotSeeder.php, database/seeders/RolesAndPermissionsSeeder.php
  - database/factories/BannerFactory.php
  - tests/Feature/Api/V1/AppSliderTest.php
  - tests/Unit/Support/BannerFeedServiceTest.php
  - docs/findings/findings-20251017-0817-cms-app-slider.md (analysis), web/docs/plan/plan.md (updated scope)
- New routes:
  - GET `/admin/cms/app-slider` (Livewire table)
  - GET `/admin/cms/app-slider/create`
  - GET `/admin/cms/app-slider/{banner}/edit`
  - GET `/api/v1/app-slider`
- New settings/keys:
  - Added permission slug `cms.app-slider.manage`; ensured `app_home_top` slot max items bumped to 5.

Migrations Applied
- None (schema reused).

Tests
- PHPUnit:
  - Passed: `php artisan test --filter=AppSliderTest`
  - Passed: `php artisan test --filter=BannerFeedServiceTest`
- Newman:
  - Collection: not run (manual verification only).
  - Summary: n/a.

Screenshots / Evidence
- Pending — manual Livewire interactions verified locally (no screenshots captured).

Post-Deploy Checks
- Run `php artisan config:cache` and `php artisan route:cache`.
- Ensure `cms.app-slider.manage` assigned to relevant roles (`php artisan db:seed --class=RolesAndPermissionsSeeder` if needed).
- Confirm storage symlink present for uploaded slider assets.

Follow-ups
- Consider adding automated Livewire component tests once Livewire snapshot issue resolved.
- Expand API Postman collection with `/api/v1/app-slider` request.
