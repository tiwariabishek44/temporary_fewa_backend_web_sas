# Implementation — 2025-10-16 19:10 — admin-dashboard-comm-metrics

Changes
- Files touched:
  - app/Http/Controllers/Admin/Auth/AdminLoginController.php
  - app/Http/Controllers/Api/V1/Auth/{LoginController,OtpController}.php
  - app/Http/Controllers/Web/Auth/UserLoginController.php
  - app/Models/LoginActivity.php
  - app/Services/Admin/{AdminDashboardService,Dashboard/LoginActivityService,Dashboard/SmsCreditFetcher}.php
  - app/Services/Auth/LoginActivityRecorder.php
  - config/services.php
  - database/migrations/2025_10_16_184500_create_login_activities_table.php
  - lang/en/dashboard.php, lang/ne/dashboard.php
  - resources/views/admin/dashboard.blade.php
  - tests/Feature/Auth/LoginActivityLoggingTest.php
  - tests/Unit/Services/Admin/{AdminDashboardServiceTest,SmsCreditFetcherTest}.php
- New routes: none
- New settings/keys: `services.aakash_sms.credit_cache_ttl` (configurable cache TTL for SMS credits)

Migrations Applied
- 2025_10_16_184500_create_login_activities_table.php

Tests
- PHPUnit:
  - `php artisan test --filter=AdminDashboardServiceTest`
  - `php artisan test --filter=LoginActivityLoggingTest`
  - `php artisan test --filter=SmsCreditFetcherTest`
- Newman:
  - Not run (unchanged)

Screenshots / Evidence
- N/A (server-rendered dashboard updated programmatically)

Post-Deploy Checks
- Run `php artisan migrate`
- Clear configuration cache if `services.aakash_sms.credit_cache_ttl` is set (`php artisan config:cache`)
- Verify admin dashboard loads the new communication and activity cards without API provider errors

Follow-ups
- Consider persisting SMS credit snapshots in settings if admins need historic trends
- Expand login activity metrics to chart trends once dashboard design supports it
