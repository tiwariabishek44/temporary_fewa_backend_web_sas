# Findings — 2025-10-12 16:58 — api-routes-postman

Summary
- Requested change: Populate `docs/api/routes.json` with current API endpoints and generate a structured Postman collection in `docs/api/postman-collection.json`.

What exists now
- Routes:
  - Web: `routes/web.php` and module-specific Livewire routes drive admin/public pages; admin uses session auth.
  - API: `routes/api.php` defines all `/api/v1/*` endpoints (auth, registration, board directory, vision pages, membership requirements, member request documents, invoices, payments, meta theme, webhook, test probe).
- Controllers/Livewire: JSON APIs handled by `App\Http\Controllers\Api\V1\*` (Auth\LoginController, Auth\OtpController, Auth\RegistrationController, Meta\ThemeController, Board\MemberController, Board\VisionController, Membership\DocumentRequirementController, Members\RequestController, Me\PreferencesController, Payments\InvoiceController, Payments\PaymentController, Payments\WebhookController, TestController).
- Views: None for API; admin/public views remain Livewire/Blade-only.
- DB tables: `users`, `membership_requests`, `membership_request_documents`, `document_types`, `invoices`, `payment_methods`, `payments`, `theme_settings`, `board_members`, `vision_pages`; API responses hydrate from these models.
- Settings keys: `org.phone*`, `org.email`, `org.social.*`, `theme.*`, and `features.*` via `App\Support\Settings\Settings`; locales resolved through `users.preferred_locale`.

Spec vs Current Gaps
- `/docs/30-modules/*` expect additional APIs (e.g., notices, news, media albums, prices catalog, `/api/v1/meta/config`, `/api/v1/membership/term/current`, `/api/v1/files`) that are not implemented yet.
- Documents spec defines `POST /api/v1/membership/documents` whereas current route is `POST /api/v1/members/requests/documents` and expects multipart upload instead of file_id reference; clarify in docs.
- Membership module references `/api/v1/membership/renew`, `/api/v1/membership/term/current`, `/api/v1/members/requests/current` (partially present) and auth OTP/register flows; some endpoints still placeholders (`payments/webhook` returns stub 202).
- API conventions call for global envelope and cursor pagination; implemented controllers mostly comply but `payments/webhook` lacks signature validation per blueprint.

DB Changes (proposed)
- None for this documentation task.

API Changes (proposed)
- Document existing endpoints; no new routes required.

UI Changes (proposed)
- None; outputs are developer documentation only.

Risks/Unknowns
- Route inventory may drift as new modules land; need repeatable process to refresh JSON/collection.
- Some controllers rely on seeded data (document types, payment methods); Postman examples should call out prerequisites to avoid 422/404.
- Manual slip upload requires binary file; Postman entry must instruct on using multipart form-data.
- Webhook endpoint behaviour is stubbed—include caution in documentation.

Tokens needed (checklist)
- APP_URL (testing)
- API_AUTH: Sanctum personal access tokens
- If Sanctum → OK to self-generate dev token via tinker? (yes, confirm)
- MAIL_* (if testing forgot-password end-to-end)
- PUSH/SMS (if testing push/SMS)
