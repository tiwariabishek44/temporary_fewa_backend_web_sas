# Implementation — 2025-10-12 20:15 — news-notices

Changes
- Files touched:
  - app/Models/News.php, app/Models/NewsCategory.php, app/Models/NewsAttachment.php
  - app/Models/Notice.php, app/Models/NoticeAttachment.php, app/Models/Notification.php, app/Models/NotificationJob.php, app/Models/DeviceToken.php
  - app/Services/PublicSite/Newsroom.php, app/Services/PublicSite/NoticeBoard.php
  - app/Http/Controllers/Web/PublicNewsController.php, PublicNewsShowController.php, PublicNoticesController.php, PublicNoticeShowController.php
  - app/Http/Controllers/Api/V1/News/NewsController.php, app/Http/Controllers/Api/V1/Notices/NoticeController.php
  - routes/web.php, routes/api.php
  - resources/views/public/news/index.blade.php, resources/views/public/news/show.blade.php
  - resources/views/public/notices/index.blade.php, resources/views/public/notices/show.blade.php
  - resources/views/user/dashboard.blade.php, resources/views/user/partials/news-widget.blade.php, resources/views/user/partials/notices-widget.blade.php
  - resources/views/components/public/navigation.blade.php, app/View/Components/Public/Navigation.php
  - lang/en|ne/news.php, lang/en|ne/notices.php, lang/en|ne/nav.php, lang/en|ne/membership.php
  - database/migrations/2025_10_12_140838_create_news_table.php
  - database/migrations/2025_10_12_140846_create_news_categories_table.php
  - database/migrations/2025_10_12_140848_create_news_attachments_table.php
  - database/migrations/2025_10_12_140852_create_notices_table.php
  - database/migrations/2025_10_12_140856_create_notice_attachments_table.php
  - database/migrations/2025_10_12_140859_create_notifications_tables.php

- New routes:
  - Web: `/news/{news:slug}`, `/notices`, `/notices/{notice}`
  - API: `GET /api/v1/news`, `GET /api/v1/news/{news}`, `GET /api/v1/notices`, `GET /api/v1/notices/{notice}`, `POST /api/v1/notices/{notice}/read`

- New settings/keys:
  - Translation coverage expanded for news/notices modules; no new `.env` keys.

Migrations Applied
- 2025_10_12_140838_create_news_table.php
- 2025_10_12_140846_create_news_categories_table.php
- 2025_10_12_140848_create_news_attachments_table.php
- 2025_10_12_140852_create_notices_table.php
- 2025_10_12_140856_create_notice_attachments_table.php
- 2025_10_12_140859_create_notifications_tables.php

Tests
- PHPUnit:
  - `php artisan test` *(fails — multiple pre-existing unit/feature suites require seeded fixtures and were already failing locally; see console log for failing suites such as MediaGalleryTest, MemberCodeServiceTest, OtpServiceTest, etc.)*
- Newman:
  - Not run (collection still pending updates for new endpoints).

Screenshots / Evidence
- N/A (UI wiring needs seeded data before capture).

Post-Deploy Checks
- Run `php artisan migrate`
- Warm caches for news/notices via `php artisan cache:clear`

Follow-ups
- Build full admin Livewire CRUD for news, categories, and notices (currently missing).
- Implement notification delivery + read tracking (mark-read endpoint stub only returns 204).
- Add factories/seeders + feature tests covering new endpoints and widgets.
- Update Postman collection with news/notices requests once APIs stabilise.
