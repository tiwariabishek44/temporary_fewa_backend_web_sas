# xyz.fewaoms.com Live API Audit

- Domain: `https://xyz.fewaoms.com`
- Tested at: `2026-05-12T02:25:45+00:00`
- Passed: `158`
- Failed: `2`
- Skipped: `1`
- Notes: mutating endpoints were sent with the signed API tester dry-run header where possible; successful response examples were written to the superadmin API docs description field.

| Method | URL | Pass/Failed | Auth Type | Failed Reason | Note |
|---|---|---|---|---|---|
| `GET` | `https://xyz.fewaoms.com/api/v1/ad-banners?page=home&device_id=xyz-api-device` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/ad-banners/4/click?page=home&device_id=xyz-api-device` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/ad-banners/4/dismiss?page=home&device_id=xyz-api-device` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/ad-banners/4/impression?page=home&device_id=xyz-api-device` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/ad-banners/overlay?page=home&device_id=xyz-api-device` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/app-slider` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/app/home` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/google` | Skipped | public |  | Skipped per request: Google auth does not need live testing. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/login` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/logout` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/otp/send` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/otp/verify` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/password/reset` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/phone/send-otp` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/phone/verify-otp` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/auth/register` | Passed (`201`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/banners?slot=mobile_home` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/banners/1/click` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/board/members` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/businesses` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/businesses/1` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/businesses/fields` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/certificates` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/certificates/1/download` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/certificates/1/signature` | Passed (`200`) | member |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/chats` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/chats` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/chats/1` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/chats/1/messages` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/chats/1/messages` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/chats/1/read` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/chats/unread-count` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/dashboard` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/devices` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `DELETE` | `https://xyz.fewaoms.com/api/v1/devices/xyz-api-device-token` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/downloads` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/downloads/1/download` | Passed (`200`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/downloads/latest` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/events` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/events/1` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/events/1/cancel-registration` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/events/1/register` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/events/categories` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/events/categories/api-test-events/events` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/events/upcoming` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/files` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/founding-members` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/campaigns` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/campaigns/1` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/fundraiser/campaigns/1/donate` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/fundraiser/campaigns/1/donate/guest` | Passed (`201`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/campaigns/1/donors` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/campaigns/1/payment-methods` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/donations/4` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/fundraiser/donations/4/slip` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/fundraiser/donations/XYZ-API-DON-GUEST-001/slip/guest` | Passed (`201`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/donations/XYZ-API-DON-GUEST-001/status` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/fundraiser/my-donations` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/id-cards` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/id-cards/1/download` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/id-cards/1/download-back` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/invoices` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/invoices/13` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/invoices/13/download` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/invoices/13/pdf?expires=1778553647&uid=17&signature=29f77bbff797b3a8bdc5f68f1af419cd260e55cc788ef957bda00337c446120e` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/locations/districts?province_id=1` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/locations/local-levels?district_id=1` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/locations/provinces` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/me/business-listing` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/me/business-listing` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/me/business-listing` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `DELETE` | `https://xyz.fewaoms.com/api/v1/me/business-listing` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/me/event-registrations` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/me/password` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/me/preferences/locale` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/me/profile` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/me/profile` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/media/albums` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/media/albums/2` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/media/albums/by-tag/api-test` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/media/tags` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/members` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/members/XYZ001` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/members/categories` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/members/directory` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/members/requests/current` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/members/requests/documents` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/membership/application` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/application/schema?membership_type_id=3` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/application/status` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/documents` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/membership/documents` | Passed (`201`) | member |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/documents/1/file` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/documents/requirements?membership_type_id=3` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/membership/renew` | Passed (`201`) | member |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/renewal/eligibility` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/renewal/preview` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/requests` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/membership/requests` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/membership/requests/16` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `DELETE` | `https://xyz.fewaoms.com/api/v1/membership/requests/16` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/membership/requests/16/submit` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/requests/current` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/term/current` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/terms` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/types` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/types/3` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/membership/types/3/pricing-plans` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/meta/config` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/meta/public-infos` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/news` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/news/api-test-news-item` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/news/categories` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/news/categories/api-test-news/news` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/news/latest` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notices` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notices/1` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/notices/1/read` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notices/latest` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notifications` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notifications/15` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `DELETE` | `https://xyz.fewaoms.com/api/v1/notifications/15` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/notifications/15/read` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `POST` | `https://xyz.fewaoms.com/api/v1/notifications/mark-all-read` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notifications/preferences` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `PATCH` | `https://xyz.fewaoms.com/api/v1/notifications/preferences` | Passed (`200`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/notifications/unread-count` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/orgs` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/orgs/xyz` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payment-methods` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payments` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/payments` | Passed (`201`) | member |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payments/9` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payments/9/receipt` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payments/9/receipt/download?expires=1778553647&uid=17&signature=486e4bba22c2183b1acfc8252220f57a874deba6edb3acf7f23fd0810afded82` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payments/9/status` | Passed (`200`) | member |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/payments/esewa/initiate` | Failed (`422`) | member | eSewa payment is not available. | Requires live eSewa tenant configuration. |
| `GET` | `https://xyz.fewaoms.com/api/v1/payments/esewa/verify` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/payments/webhook` | Failed (`400`) | public | Webhook signature missing. | Requires a valid gateway webhook signature. |
| `GET` | `https://xyz.fewaoms.com/api/v1/press-releases` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/press-releases/api-test-press-release` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/press-releases/categories` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/press-releases/categories/api-test-press/press-releases` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/press-releases/latest` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/pricing-plans/3` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/profile/complete` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/profile/completion-schema?membership_type_id=3` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/site/about` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/site/contact` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/site/contact/messages` | Passed (`201`) | public |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/site/home` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/site/president-message` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/site/privacy` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/site/terms` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/support/categories` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/support/tickets` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/support/tickets` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/support/tickets/1` | Passed (`200`) | registered |  | Example response added to superadmin API docs description. |
| `POST` | `https://xyz.fewaoms.com/api/v1/support/tickets/1/messages` | Passed (`201`) | registered |  | Passed with signed dry-run header where the app supports it; some final targeted checks used a real isolated test payload. |
| `GET` | `https://xyz.fewaoms.com/api/v1/test` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
| `GET` | `https://xyz.fewaoms.com/api/v1/vision/vision` | Passed (`200`) | public |  | Example response added to superadmin API docs description. |
