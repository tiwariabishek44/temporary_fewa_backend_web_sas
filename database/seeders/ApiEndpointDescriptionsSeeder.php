<?php

namespace Database\Seeders;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointFixture;
use Illuminate\Database\Seeder;

/**
 * Seeds auto-generated descriptions for tenant API endpoints.
 *
 * Each entry's `description` body is prefixed with the auto-marker
 * `<!-- auto-seeded -->`. The seeder skips any endpoint whose existing
 * description does NOT start with that marker — so manual edits made
 * via the Docs tab are preserved across re-runs.
 *
 * To author a new entry: append to the descriptions() array, then run
 * `php artisan db:seed --class=ApiEndpointDescriptionsSeeder`.
 */
class ApiEndpointDescriptionsSeeder extends Seeder
{
    private const MARKER = '<!-- auto-seeded -->';

    public function run(): void
    {
        foreach ($this->descriptions() as $row) {
            $endpoint = ApiEndpoint::where('method', $row['method'])
                ->where('uri', $row['uri'])
                ->first();

            if (! $endpoint) {
                continue;
            }

            // Preserve human-edited descriptions. Only overwrite blank
            // entries or previously auto-seeded ones.
            if ($endpoint->description !== null
                && ! str_starts_with(trim($endpoint->description), self::MARKER)) {
                continue;
            }

            $endpoint->update([
                'description' => self::MARKER."\n\n".$row['description'],
            ]);

            foreach ($row['fixtures'] ?? [] as $fx) {
                ApiEndpointFixture::updateOrCreate(
                    ['api_endpoint_id' => $endpoint->id, 'name' => $fx['name']],
                    [
                        'request_payload' => $fx['request'] ?? null,
                        'response_status' => $fx['status'],
                        'response_headers' => ['Content-Type' => 'application/json'],
                        'response_body' => json_encode($fx['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        'created_by_admin_user_id' => null,
                    ]
                );
            }
        }
    }

    /**
     * @return array<int, array{method: string, uri: string, description: string}>
     */
    private function descriptions(): array
    {
        return [
            // === Signed download links ===
            ['method' => 'GET', 'uri' => 'api/v1/invoices/{invoice}/pdf',
                'description' => "## Invoice PDF (signed)\n\nStreams a PDF rendering of the given invoice. Protected by Laravel's `signed` middleware — the URL must be obtained from `GET /api/v1/invoices/{invoice}/download` and includes a time-limited signature.\n\n**Errors:** `401`/`403` invalid or expired signature, `404` invoice not found."],

            ['method' => 'GET', 'uri' => 'api/v1/payments/{payment}/receipt/download',
                'description' => "## Payment receipt download (signed)\n\nDownloads the receipt artifact for a completed payment. Signature-protected — call `GET /api/v1/payments/{payment}/receipt` first to obtain a signed URL.\n\n**Errors:** `401`/`403` invalid signature, `404` payment or receipt not found."],

            // === Misc / utility ===
            ['method' => 'GET', 'uri' => 'api/v1/test',
                'description' => "## Test ping\n\nDevelopment diagnostic endpoint. Returns a simple JSON envelope confirming the tenant context resolved correctly. No auth required."],

            // === Payments — webhooks & gateway redirects ===
            ['method' => 'POST', 'uri' => 'api/v1/payments/webhook',
                'description' => "## Payment gateway webhook\n\nReceives asynchronous payment notifications from supported gateways. The payload is verified against the gateway's signature/secret before any state mutation. Idempotent on `transaction_id` — duplicate deliveries are no-ops.\n\n**Errors:** `400` bad payload, `401` signature mismatch, `422` unknown gateway."],

            ['method' => 'GET', 'uri' => 'api/v1/payments/esewa/verify',
                'description' => "## eSewa redirect verification\n\nReturn endpoint for the eSewa hosted checkout flow. eSewa redirects the user here with a transaction reference; the controller validates the reference against eSewa's verification API and updates the corresponding `Payment` record.\n\n**Response:** redirect to a success/failure deep-link. **Errors:** `404` payment not found, `422` verification failed."],

            // === Auth (public) ===
            ['method' => 'POST', 'uri' => 'api/v1/auth/login',
                'description' => "## Login\n\nAuthenticates a tenant user with a password and returns a Sanctum bearer token plus the user envelope. The login identifier may be a **phone OR an email**, independent of the tenant's selected login mode (`meta/config.auth.login_mode` is a UI hint only — the backend is always permissive so no user is locked out).\n\n**Request:** `{ identifier, password }` where `identifier` is a phone or email. The legacy `{ email, password }` form is still accepted for older app builds (at least one of `identifier`/`email` is required).\n**Lookup:** a value matching an email format resolves by `email`; otherwise by `phone`.\n**Response:** `{ data: { token, user } }`\n**Errors:** `422` validation, `401` invalid credentials, `403` inactive account. Rate-limited at 10 req/min."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/otp/send',
                'description' => "## Send OTP\n\nSends a one-time password to the resolved user. Used by the `phone_otp` login mode and passwordless flows. Accepts **either** `phone` **or** `email` (at least one) — when `phone` is supplied the user is resolved by phone; otherwise by email. Delivery channel follows the tenant `otp_channel` setting (email or SMS). In local/testing the code is always `123456` and returned as `dev_code`.\n\n**Request:** `{ phone | email, purpose? }`\n**Errors:** `404` user not found, `403` inactive, `422` validation, `429` throttle. Rate-limited at 10 req/min."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/otp/verify',
                'description' => "## Verify OTP\n\nValidates the OTP code for the resolved user and, on success, issues a Sanctum bearer token + user envelope. Accepts **either** `phone` **or** `email` (at least one), resolving the same user as `otp/send`.\n\n**Request:** `{ phone | email, code, device_name? }`\n**Errors:** `404` user not found, `403` inactive, `422` invalid code / validation, `410` expired."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/register',
                'description' => "## Register\n\nCreates a new tenant user account and returns a Sanctum token + user envelope. A **phone number is now required and must be unique per tenant** (collected for every login mode); `name`, `email`, and `password` are also required.\n\n**Request:** `{ name, email, phone, password }`\n**Errors:** `422` validation (unique email/phone), `429` throttle."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/google',
                'description' => "## Google OAuth login\n\nExchanges a Google ID token (obtained client-side) for a Sanctum token. Auto-creates the user on first sign-in if registration is enabled.\n\n**Request:** `{ id_token }`\n**Errors:** `401` invalid Google token, `403` registration disabled, `422` validation."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/password/reset',
                'description' => "## Password reset\n\nResets the user's password given an OTP-verified reset token. Revokes all existing Sanctum tokens.\n\n**Request:** `{ email|phone, code, new_password }`\n**Errors:** `401` invalid token, `422` validation."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/refresh',
                'description' => "## Refresh token\n\nMints a new access + refresh pair. Requires `auth:sanctum` **and** a token carrying the `refresh` ability — an access token cannot refresh itself. The presented refresh token is **rotated** (deleted) and a fresh pair returned, so a refresh token is single-use.\n\n**Request headers:** `Authorization: Bearer <refresh_token>`\n**Response:** `{ token, refresh_token, token_type }`\n**Errors:** `403` not a refresh token, `401` expired/invalid, `429` throttle."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/logout',
                'description' => "## Logout\n\nRevokes the current Sanctum access token **and its paired refresh token**. Idempotent — safe to call repeatedly. Requires `auth:sanctum`.\n\n**Errors:** `401` not authenticated."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/phone/send-otp',
                'description' => "## Send phone OTP (authenticated)\n\nSends an OTP to the authenticated user's phone — used for in-app phone verification flows.\n\n**Errors:** `401` not authenticated, `422` validation, `429` throttle."],

            ['method' => 'POST', 'uri' => 'api/v1/auth/phone/verify-otp',
                'description' => "## Verify phone OTP (authenticated)\n\nVerifies the OTP for the authenticated user's phone and marks `phone_verified_at`.\n\n**Errors:** `401` not authenticated / invalid code, `422` validation."],

            // === Auth v2 (access + rotating refresh tokens) ===
            //
            // v2 is AUTH-ONLY and purely additive. v1 is frozen because six live
            // app builds parse its flat `data.token`. A v2 access token is an
            // ordinary Sanctum bearer, so v2 clients keep calling every /api/v1/*
            // RESOURCE endpoint unchanged — there are no v2 resource routes.
            ['method' => 'POST', 'uri' => 'api/v2/auth/login',
                'description' => "## Login (v2 — token pair)\n\nSame credentials and same request body as `POST /api/v1/auth/login` (shared `ApiCredentialAuthenticator`), but returns a SHORT-LIVED access token plus a long-lived ROTATING refresh token instead of v1's single flat `token`.\n\n**Request:** `{ identifier | email, password, device_name? }`\n**Response:** `{ data: { access_token, refresh_token, token_type, expires_in, refresh_expires_in, user } }`\n**Errors:** `422` validation, `401` invalid credentials, `403` inactive account. Rate-limited 20 req/min.\n\nUse `POST /api/v2/auth/refresh` to rotate before `expires_in` elapses. v1 remains available and unchanged for shipped app builds."],

            ['method' => 'POST', 'uri' => 'api/v2/auth/register',
                'description' => "## Register (v2 — token pair)\n\nIdentical account creation to `POST /api/v1/auth/register` (same `RegistrationService`, same validation: `name`, `email`, unique `phone`, `password`), returning the v2 token pair. HTTP 201.\n\n**Response:** `{ data: { access_token, refresh_token, token_type, expires_in, refresh_expires_in, user } }`\n**Errors:** `422` validation (unique email/phone), `429` throttle."],

            ['method' => 'POST', 'uri' => 'api/v2/auth/google',
                'description' => "## Google OAuth login (v2 — token pair)\n\nExchanges a Google ID token for the v2 token pair. Same `GoogleAuthService` verification as v1.\n\n**Request:** `{ id_token }`\n**Errors:** `401` invalid Google token, `403` inactive account, `422` validation."],

            ['method' => 'POST', 'uri' => 'api/v2/auth/otp/send',
                'description' => "## Send OTP (v2)\n\nIdentical to `POST /api/v1/auth/otp/send` — it issues no token, so v2 routes straight to the same controller. Documented separately only so the v2 surface is complete.\n\n**Request:** `{ phone | email, purpose? }`\n**Errors:** `404` user not found, `403` inactive, `422` validation, `429` throttle."],

            ['method' => 'POST', 'uri' => 'api/v2/auth/otp/verify',
                'description' => "## Verify OTP (v2 — token pair)\n\nSame OTP validation and same target-account resolution as v1 (shared `OtpService` + `OtpTargetResolver`), returning the v2 token pair.\n\n**Request:** `{ phone | email, code, device_name? }`\n**Errors:** `404` user not found, `403` inactive, `422` invalid code / validation, `410` expired."],

            ['method' => 'POST', 'uri' => 'api/v2/auth/refresh',
                'description' => "## Refresh access token (v2)\n\nExchanges a valid **refresh token** (sent in the BODY, never as a Bearer header) for a NEW access+refresh pair, ROTATING the refresh token. No `auth:sanctum` — the access token has already expired by the time a client calls this.\n\nThe old refresh token is consumed. Replaying it WITHIN a short grace window returns the same new pair (idempotent for offline/retry races); replaying it AFTER the grace window is treated as theft and revokes the ENTIRE token family. A family also dies at an absolute cap regardless of rotation count.\n\n**Request:** `{ refresh_token }`\n**Response:** `{ data: { access_token, refresh_token, token_type, expires_in, refresh_expires_in } }` (no `user`).\n**Errors:**\n- `401` `INVALID_REFRESH_TOKEN` — unknown or revoked. **Wipe tokens and re-authenticate.**\n- `401` `REFRESH_TOKEN_REUSED` — replayed after the grace window; the whole family is revoked. **Wipe tokens and re-authenticate.**\n- `401` `REFRESH_TOKEN_SUPERSEDED` — a BENIGN late duplicate: this token was already replaced and its successor has rotated too. **Do NOT wipe tokens.** Your current session is still valid; simply discard this response.\n- `401` `REFRESH_TOKEN_EXPIRED` — past the sliding TTL. Re-authenticate.\n- `401` `SESSION_EXPIRED` — past the absolute family cap. Re-authenticate.\n- `403` `ACCOUNT_INACTIVE` — the account is deactivated.\n- `422` validation.\n- `503` `REFRESH_TEMPORARILY_UNAVAILABLE` — transient database contention. The token is STILL VALID: back off and retry, do not log the user out.\n\nRate-limited 20 req/min."],

            ['method' => 'POST', 'uri' => 'api/v2/auth/logout',
                'description' => "## Logout (v2)\n\nThe SAME version-agnostic action as `POST /api/v1/auth/logout`: deletes the caller's current access token and additionally revokes the refresh-token FAMILY that owns it (resolved via `refresh_tokens.access_token_id`), so a stored refresh token cannot outlive an explicit logout. Requires `auth:sanctum`. Idempotent.\n\n**Errors:** `401` not authenticated."],

            // === Meta / config (public) ===
            ['method' => 'GET', 'uri' => 'api/v1/meta/config',
                'description' => "## Tenant config\n\nReturns the public tenant configuration envelope: branding, enabled modules, locales, contact details, social links. Cached per-tenant; safe to call on app boot.\n\n### `auth` block\n\nDrives the app login/registration UI. `login_mode` is a **hint only** — the backend login endpoint always accepts a phone or an email regardless of this value, so no user is locked out.\n\n```json\n\"auth\": {\n  \"login_mode\": \"phone_password\",            // email_password | phone_password | phone_otp\n  \"registration_requires_phone\": true,         // registration always collects a unique phone\n  \"otp_channel\": \"email\"                       // email | sms — channel used for phone_otp mode\n}\n```\n\n### `payment` block\n\nOrg-wide payment details for the in-app \"Scan to pay\" screen (set by the tenant admin under Settings → Payment). All fields are `null` when unset; render the card only when at least one is non-empty.\n\n```json\n\"payment\": {\n  \"qr_image_url\": \"https://<tenant>/storage/payment/qr-1700000000.png\",\n  \"bank_details_en\": \"Bank: NIC Asia\\nA/C: 1234567890\",\n  \"bank_details_ne\": \"बैंक: एनआईसी एसिया\\nखाता: १२३४५६७८९०\",\n  \"esewa_details_en\": \"eSewa ID: 9800000000\",\n  \"esewa_details_ne\": \"इसेवा आईडी: ९८०००००००\",\n  \"instructions_en\": \"Scan the QR or transfer, then upload the slip.\",\n  \"instructions_ne\": \"QR स्क्यान गर्नुहोस् वा रकम पठाई स्लिप अपलोड गर्नुहोस्।\"\n}\n```\n\n`qr_image_url` is an absolute URL (or `null`). The bilingual fields are multiline plain text — render with line breaks preserved."],

            ['method' => 'GET', 'uri' => 'api/v1/meta/public-infos',
                'description' => "## Public info entries\n\nReturns the curated list of public-info blocks (FAQs, key-value descriptors). Module-gated by `cms_pages`."],

            // === App home feed ===
            ['method' => 'GET', 'uri' => 'api/v1/app/home',
                'description' => "## Mobile home feed\n\nAggregated feed for the mobile home screen — assembles banners, latest news/notices, upcoming events, board members, and a member-only section in a single call. Personalizes based on auth state and active modules.\n\n**Query:** `?lang=en|ne`. **Response:** `{ data: { sections: [...] } }`.\n\nBoard-member entries carry `photo_url` = `null` when no real photo is uploaded (the client renders initials from `full_name`; no baked placeholder)."],

            // === SDUI bootstrap (the one call after login) ===
            ['method' => 'GET', 'uri' => 'api/v1/app/bootstrap',
                'description' => "## SDUI bootstrap\n\nOne call, immediately after login. Returns everything the mobile shell needs: `{ org, update, nav, home }`.\n\nThe contract is the checked-in fixture `docs/manifest/fixture/bootstrap.json` in the Flutter repo, which both sides test against. **No `layout` key travels the wire in either direction** — a layout is a superadmin authoring fiction, resolved from the tenant. The payload carries ordered **keywords** only; labels and icons are app-owned and localised.\n\nThe nav and home sections are filtered by app version and enabled modules, then the nav floor (`home` + `you` present, 3–5 tabs, no duplicates) is re-checked **on what is actually served**. A floor that cannot be met yields `update.type = \"hard\"` — the app blocks and prompts. `update` is app-level, never nested inside `home`: an old app whose home fetch fails is exactly the app that most needs the prompt.\n\n**Headers:** `X-App-Version` (**required**, semver — the version gate fails closed), `Accept-Language`.\n\n**Query:** `?lang=en|ne` (optional locale override).\n\n**Response:** `{ data: { org: { id, slug, display_name, logo_url, brand_color }, update: { available, type, store_url }, nav: { tabs: [{ id, label }] }, home: { screen, version, sections: [{ widget, data }] } }, meta: { locale }, error: null }`.\n\n**Errors:** `400 app_version_required` when the header is missing or unparseable. `409 sdui_layout_unassigned` when the tenant has no layout. `404 sdui_layout_not_found` when the assigned key does not exist."],

            // === SDUI nav ===
            ['method' => 'GET', 'uri' => 'api/v1/app/nav',
                'description' => "## SDUI nav composition\n\nReturns the bottom-tab keywords for the mobile app, ordered, driven by the tenant's Server-Driven UI layout. Module-gated tabs are filtered by the tenant's enabled modules, and every tab is filtered by `min_app_version`.\n\nThe layout is resolved from the tenant (`platform_settings.sdui.layout_key` → sector default). **The `?layout=` override has been removed**: it accepted a layout key from the client with no ownership check, so any caller could read any tenant's layout.\n\n**Headers:** `X-App-Version` (**required**, semver). The gate fails closed — it previously defaulted to `999.0.0`, which passed every floor and shipped widgets an old app could not draw.\n\n**Response:** `{ data: { tabs: [{ id, label }, ...] }, meta: { layout } }`.\n\n**Errors:** `400 app_version_required`, `409 sdui_layout_unassigned`, `404 sdui_layout_not_found`."],

            // === SDUI screen composition ===
            ['method' => 'GET', 'uri' => 'api/v1/app/screen/{screen}',
                'description' => "## SDUI screen composition\n\nComposes a single screen payload. Currently only `screen=home` is supported (other values return 404). Reuses `HomeFeedService` feed data through `SduiComposer::composeHome`. Prefer `app/bootstrap`, which returns this plus nav, org and the update verdict in one round trip.\n\nThe layout is resolved from the tenant; the `?layout=` override has been removed (see `app/nav`).\n\n`membership_card` is filled from the authenticated viewer's membership term — it is never authored by an admin, and self-hides for guests and non-members. Feed widgets self-hide when their source is empty.\n\n**Path param:** `screen` — currently only `home`.\n\n**Query:** `?lang=en|ne` (optional locale).\n\n**Headers:** `X-App-Version` (**required**, semver).\n\n**Response:** `{ data: { screen, layout, version, update, sections: [{ widget, data }] }, meta: { layout, locale } }`.\n\n**Errors:** `400 app_version_required`, `409 sdui_layout_unassigned`, `404` when `screen` is not `home` or the assigned layout key does not exist."],

            // === News (public, module-gated: cms_pages) ===
            ['method' => 'GET', 'uri' => 'api/v1/news',
                'description' => "## List news\n\nPaginated list of published news items, newest first. Filterable via `?category=`, `?q=`. Bilingual fields returned per `Accept-Language`.\n\nEach item carries `is_master` (bool): `true` when the item is owned by the tenant's master org, `false` when owned by a sub-organization -- lets the mobile client render a master-broadcast badge.\n\n**Sub-Orgs (dev/test only):** an `X-Sub-Org` request header (sub-org slug) scopes results to that sub-org + master-shared items, but ONLY when the tenant's `suborgs` module is enabled and the slug names a real, active sub-organization -- otherwise the header is ignored and results are unchanged. Nested-host routing (the real resolution path) lands in a later phase."],

            ['method' => 'GET', 'uri' => 'api/v1/news/categories',
                'description' => "## News categories\n\nReturns all news categories with their slugs and item counts."],

            ['method' => 'GET', 'uri' => 'api/v1/news/categories/{newsCategory}/news',
                'description' => "## News by category\n\nPaginated news items belonging to the given category (resolved by slug). Each item carries `is_master` (see `GET /api/v1/news`). Honors the same dev/test `X-Sub-Org` header as `GET /api/v1/news`.\n\n**Errors:** `404` category not found."],

            ['method' => 'GET', 'uri' => 'api/v1/news/latest',
                'description' => "## Latest news\n\nReturns the most recent N published news items (default 5). Lightweight payload suitable for home/dashboard widgets. Each item carries `is_master` (see `GET /api/v1/news`). Honors the same dev/test `X-Sub-Org` header as `GET /api/v1/news`."],

            ['method' => 'GET', 'uri' => 'api/v1/news/{news}',
                'description' => "## Show news\n\nFetches a single news item by ID, including body, hero image, attachments, related categories. Carries `is_master` (see `GET /api/v1/news`).\n\n**Errors:** `404` not found / unpublished."],

            // === Notices (public, module-gated: cms_pages) ===
            ['method' => 'GET', 'uri' => 'api/v1/notices',
                'description' => "## List notices\n\nPaginated list of published notices, newest first.\n\nEach item carries `is_master` (bool): `true` when the item is owned by the tenant's master org, `false` when owned by a sub-organization -- lets the mobile client render a master-broadcast badge.\n\n**Sub-Orgs (dev/test only):** an `X-Sub-Org` request header (sub-org slug) scopes results to that sub-org + master-shared items, but ONLY when the tenant's `suborgs` module is enabled and the slug names a real, active sub-organization -- otherwise the header is ignored and results are unchanged. Nested-host routing (the real resolution path) lands in a later phase."],

            ['method' => 'GET', 'uri' => 'api/v1/notices/latest',
                'description' => "## Latest notices\n\nReturns the most recent N notices for home/dashboard widgets. Each item carries `is_master` (see `GET /api/v1/notices`). Honors the same dev/test `X-Sub-Org` header as `GET /api/v1/notices`."],

            ['method' => 'GET', 'uri' => 'api/v1/notices/{notice}',
                'description' => "## Show notice\n\nFetches a single notice by ID with body and attachments. Carries `is_master` (see `GET /api/v1/notices`).\n\n**Errors:** `404` not found / unpublished."],

            ['method' => 'POST', 'uri' => 'api/v1/notices/{notice}/read',
                'description' => "## Mark notice as read\n\nRecords that the authenticated user has seen the notice. Idempotent.\n\n**Errors:** `401` not authenticated, `404` notice not found."],

            // === Members (public, module-gated: cms_pages) ===
            ['method' => 'GET', 'uri' => 'api/v1/members',
                'description' => "## List members\n\nPaginated list of members visible to the caller. Honors RBAC — staff see all, public viewers see only directory-eligible profiles. Filterable via `?status`, `?membership_type_id`, `?q`."],

            ['method' => 'GET', 'uri' => 'api/v1/members/directory',
                'description' => "## Member directory\n\nDirectory-style listing keyed for browsing (alphabetical, by category). Optimized for search/filter use."],

            ['method' => 'GET', 'uri' => 'api/v1/members/categories',
                'description' => "## Member directory categories\n\nReturns the categories available for filtering the member directory (membership types / groups)."],

            ['method' => 'GET', 'uri' => 'api/v1/members/{member}',
                'description' => "## Show member\n\nReturns the full public profile of a single member: bio, photo, contact details that the member opted to share, current membership state."],

            // === Site / CMS pages (module-gated: cms_pages) ===
            ['method' => 'GET', 'uri' => 'api/v1/site/home',
                'description' => "## Site home page\n\nReturns the home-page content blocks (hero, sections, CTAs) configured for the public website."],

            ['method' => 'GET', 'uri' => 'api/v1/site/president-message',
                'description' => "## President's message\n\nReturns the published 'message from the president' block — title, photo, body."],

            ['method' => 'GET', 'uri' => 'api/v1/site/about',
                'description' => "## About page\n\nReturns the rendered About page content blocks."],

            ['method' => 'GET', 'uri' => 'api/v1/site/privacy',
                'description' => "## Privacy policy page\n\nReturns the published privacy policy markdown/HTML."],

            ['method' => 'GET', 'uri' => 'api/v1/site/terms',
                'description' => "## Terms of service page\n\nReturns the published terms-of-service markdown/HTML."],

            ['method' => 'GET', 'uri' => 'api/v1/site/contact',
                'description' => "## Contact page\n\nReturns the published contact-page content (addresses, embed map, contact form schema)."],

            ['method' => 'POST', 'uri' => 'api/v1/site/contact/messages',
                'description' => "## Submit contact message\n\nAccepts a public contact-form submission and delivers it to admins via email + persistence.\n\n**Request:** `{ name, email, subject, message }`\n**Errors:** `422` validation, `429` throttle."],

            // === Press releases (module-gated: press_releases) ===
            ['method' => 'GET', 'uri' => 'api/v1/press-releases',
                'description' => "## List press releases\n\nPaginated list of published press releases, newest first."],

            ['method' => 'GET', 'uri' => 'api/v1/press-releases/categories',
                'description' => "## Press release categories\n\nReturns all press-release categories with slugs and item counts."],

            ['method' => 'GET', 'uri' => 'api/v1/press-releases/categories/{pressReleaseCategory}/press-releases',
                'description' => "## Press releases by category\n\nPaginated press releases for the given category (resolved by slug).\n\n**Errors:** `404` category not found."],

            ['method' => 'GET', 'uri' => 'api/v1/press-releases/latest',
                'description' => "## Latest press releases\n\nReturns the most recent N published press releases for widgets."],

            ['method' => 'GET', 'uri' => 'api/v1/press-releases/{pressRelease}',
                'description' => "## Show press release\n\nFetches a single press release with full body and attachments.\n\n**Errors:** `404` not found / unpublished."],

            // === Board members (module-gated: board_members) ===
            ['method' => 'GET', 'uri' => 'api/v1/board/members',
                'description' => "## List board members\n\nReturns the current board roster ordered by display position. Lean payload: `id`, `full_name`, `role_title`, `photo_url`, `order_index`, `published_at`. Cursor-paginated (`?page_size=N`)."],

            ['method' => 'GET', 'uri' => 'api/v1/board/members/{member}',
                'description' => "## Board member detail\n\nReturns a single board member's full detail for the mobile detail page. Only members with `publish_status = published` AND `is_active = true` are returned; otherwise `404`.\n\n**Path:** `{member}` board member id. **Query:** `?lang=en|ne` (bilingual `full_name`, `role_title`, `bio`, `term` fall back to the EN value when the NE field is empty).\n\n**Response `data`:** `id`, `full_name`, `role_title`, `photo_url`, `bio`, `term`, `email`, `phone`, `facebook_url`, `linkedin_url`, `order_index`, `published_at`. Nullable fields return `null` when empty.\n\n**Errors:** `404` not found / unpublished / inactive. Module-gated by `board_members`."],

            ['method' => 'GET', 'uri' => 'api/v1/vision/{slug}',
                'description' => "## Vision/mission block\n\nReturns a single vision/mission block by slug (e.g. `vision`, `mission`, `objectives`).\n\n**Errors:** `404` block not found."],

            // === Founding members (module-gated) ===
            ['method' => 'GET', 'uri' => 'api/v1/founding-members',
                'description' => "## List founding members\n\nReturns the curated list of founding members ordered by display position."],

            // === Events (module-gated: events) ===
            ['method' => 'GET', 'uri' => 'api/v1/events',
                'description' => "## List events\n\nPaginated list of events, newest first. Filterable via `?category=`, `?from=`, `?to=`."],

            ['method' => 'GET', 'uri' => 'api/v1/events/categories',
                'description' => "## Event categories\n\nReturns the event categories with slugs and counts."],

            ['method' => 'GET', 'uri' => 'api/v1/events/categories/{eventCategory}/events',
                'description' => "## Events by category\n\nPaginated events belonging to the given category (resolved by slug).\n\n**Errors:** `404` category not found."],

            ['method' => 'GET', 'uri' => 'api/v1/events/upcoming',
                'description' => "## Upcoming events\n\nReturns events with a future start date, ordered ascending. Useful for home/widget displays."],

            ['method' => 'GET', 'uri' => 'api/v1/events/{event}',
                'description' => "## Show event\n\nReturns full event detail: schedule, location, cover image, registration capacity, current registration count.\n\n**Errors:** `404` not found / unpublished."],

            ['method' => 'POST', 'uri' => 'api/v1/events/{event}/register',
                'description' => "## Register for event\n\nRegisters the authenticated user for the given event. Honors capacity limits and per-event policy.\n\n**Errors:** `401`, `403` not eligible, `409` already registered or capacity full, `404` event not found."],

            ['method' => 'POST', 'uri' => 'api/v1/events/{event}/cancel-registration',
                'description' => "## Cancel event registration\n\nCancels the authenticated user's registration for the event. Idempotent.\n\n**Errors:** `401`, `404` event or registration not found."],

            ['method' => 'GET', 'uri' => 'api/v1/me/event-registrations',
                'description' => "## My event registrations\n\nReturns the authenticated user's event registrations (past + upcoming)."],

            // === Training (module-gated: training) ===
            ['method' => 'GET', 'uri' => 'api/v1/training/categories',
                'description' => <<<'MD'
## Training categories

Returns all active training categories ordered by `order_index`. Use `?lang=en|ne` to control which locale is served in `name` and `description`.

**Auth:** Optional (public endpoint — no token required).

**Query parameters**

| Parameter | Type | Description |
|-----------|------|-------------|
| `lang` | string | `en` or `ne` (default: app locale) |

**Request**

```http
GET /api/v1/training/categories
Accept: application/json
```
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => ['items' => [
                                ['id' => 1, 'slug' => 'pharmacy-practice', 'name_en' => 'Pharmacy Practice', 'name_ne' => 'फार्मेसी अभ्यास', 'description_en' => 'Core pharmacy practice topics', 'description_ne' => null, 'order_index' => 0],
                            ]],
                            'meta' => ['count' => 1],
                            'errors' => [],
                        ],
                    ],
                ],
            ],

            ['method' => 'GET', 'uri' => 'api/v1/training',
                'description' => <<<'MD'
## List trainings

Returns published trainings the caller may view, ordered by `order_index` then `published_at` descending.

**Access tiers**

| Caller | Visible tiers |
|--------|---------------|
| Anonymous | `public` only |
| Logged-in (no membership) | `public`, `registered` |
| Active member | `public`, `registered`, `member` |

**Query parameters**

| Parameter | Type | Description |
|-----------|------|-------------|
| `lang` | string | `en` or `ne` |
| `category_id` | integer | Filter by category |

**Request**

```http
GET /api/v1/training?lang=en
Authorization: Bearer <token>
Accept: application/json
```
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => ['items' => [
                                [
                                    'id' => 1, 'slug' => 'good-dispensing-practice',
                                    'title_en' => 'Good Dispensing Practice', 'title_ne' => 'राम्रो वितरण अभ्यास',
                                    'summary_en' => 'Covers WHO-recommended dispensing standards.', 'summary_ne' => null,
                                    'access_tier' => 'registered',
                                    'has_certificate' => false,
                                    'cover_image_url' => null,
                                ],
                            ]],
                            'meta' => ['count' => 1],
                            'errors' => [],
                        ],
                    ],
                ],
            ],

            ['method' => 'GET', 'uri' => 'api/v1/training/{slug}',
                'description' => <<<'MD'
## Show training

Returns a single training with bilingual fields and its materials list (files + external links).

**Path parameters**

| Parameter | Description |
|-----------|-------------|
| `slug` | Training slug (e.g. `good-dispensing-practice`) |

**Request**

```http
GET /api/v1/training/good-dispensing-practice
Authorization: Bearer <token>
Accept: application/json
```

**Errors:** `403` caller's tier is below `access_tier`, `404` slug not found or unpublished.
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => [
                                'id' => 1,
                                'slug' => 'good-dispensing-practice',
                                'title_en' => 'Good Dispensing Practice', 'title_ne' => 'राम्रो वितरण अभ्यास',
                                'summary_en' => 'Covers WHO-recommended dispensing standards.', 'summary_ne' => null,
                                'description_en' => '<p>Full course description in HTML.</p>', 'description_ne' => null,
                                'cover_image_url' => null,
                                'access_tier' => 'registered',
                                'has_certificate' => false,
                                'materials' => [
                                    ['id' => 1, 'type' => 'file', 'label_en' => 'WHO Good Dispensing Practice Guide', 'label_ne' => null, 'file_url' => 'https://ncda.fewaoms.com/storage/training/guide.pdf', 'url' => null],
                                ],
                            ],
                            'meta' => [],
                            'errors' => [],
                        ],
                    ],
                    [
                        'name' => '403 Forbidden (tier too low)',
                        'status' => 403,
                        'body' => ['success' => false, 'data' => null, 'meta' => [], 'errors' => [['code' => 'FORBIDDEN', 'message' => 'Unauthorized.']]],
                    ],
                    [
                        'name' => '404 Not Found',
                        'status' => 404,
                        'body' => ['success' => false, 'data' => null, 'meta' => [], 'errors' => [['code' => 'NOT_FOUND', 'message' => 'No query results for model [Training].']]],
                    ],
                ],
            ],

            ['method' => 'POST', 'uri' => 'api/v1/training/{slug}/enroll',
                'description' => <<<'MD'
## Enroll in training

Enrolls the authenticated user in the training. **Idempotent** — a second call returns the existing enrollment unchanged.

**Path parameters**

| Parameter | Description |
|-----------|-------------|
| `slug` | Training slug |

**Request**

```http
POST /api/v1/training/good-dispensing-practice/enroll
Authorization: Bearer <token>
Accept: application/json
```

_(No request body required.)_

**Errors:** `401` unauthenticated, `403` user's tier is below training's `access_tier`, `404` slug not found.
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK (enrolled)',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => [
                                'id' => 1,
                                'training_id' => 1,
                                'training_slug' => 'good-dispensing-practice',
                                'user_id' => 5,
                                'member_id' => null,
                                'enrolled_at' => '2026-05-13T04:34:38+00:00',
                                'completed_at' => null,
                                'certificate_issue_id' => null,
                            ],
                            'meta' => [],
                            'errors' => [],
                        ],
                    ],
                ],
            ],

            ['method' => 'GET', 'uri' => 'api/v1/training/enrollments',
                'description' => <<<'MD'
## My training enrollments

Returns the authenticated user's enrollments, newest first.

**Request**

```http
GET /api/v1/training/enrollments
Authorization: Bearer <token>
Accept: application/json
```
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => ['items' => [
                                [
                                    'id' => 1,
                                    'training_id' => 1,
                                    'training_slug' => 'good-dispensing-practice',
                                    'training_title_en' => 'Good Dispensing Practice',
                                    'enrolled_at' => '2026-05-13T04:34:38+00:00',
                                    'completed_at' => null,
                                    'certificate_issue_id' => null,
                                ],
                            ]],
                            'meta' => [],
                            'errors' => [],
                        ],
                    ],
                ],
            ],

            ['method' => 'POST', 'uri' => 'api/v1/training/enrollments/{id}/complete',
                'description' => <<<'MD'
## Mark training complete

Marks the caller's enrollment as completed. **Idempotent** — if already completed, returns the existing record unchanged.

If the training has a `certificate_template_id` set, a draft certificate is automatically issued and `certificate_issue_id` is populated.

**Path parameters**

| Parameter | Description |
|-----------|-------------|
| `id` | Enrollment ID |

**Request**

```http
POST /api/v1/training/enrollments/1/complete
Authorization: Bearer <token>
Accept: application/json
```

_(No request body required.)_

**Errors:** `401` unauthenticated, `403` enrollment belongs to another user, `404` enrollment not found.
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK (completed, no cert)',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => [
                                'id' => 1,
                                'training_id' => 1,
                                'training_slug' => 'good-dispensing-practice',
                                'enrolled_at' => '2026-05-13T04:34:38+00:00',
                                'completed_at' => '2026-05-13T04:35:10+00:00',
                                'certificate_issue_id' => null,
                            ],
                            'meta' => [],
                            'errors' => [],
                        ],
                    ],
                    [
                        'name' => '200 OK (completed, cert issued)',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => [
                                'id' => 2,
                                'training_id' => 2,
                                'training_slug' => 'advanced-pharmacy',
                                'enrolled_at' => '2026-05-13T04:34:38+00:00',
                                'completed_at' => '2026-05-13T04:35:10+00:00',
                                'certificate_issue_id' => 7,
                            ],
                            'meta' => [],
                            'errors' => [],
                        ],
                    ],
                ],
            ],

            ['method' => 'GET', 'uri' => 'api/v1/training/enrollments/{id}/certificate',
                'description' => <<<'MD'
## Training certificate

Returns the issued certificate for a completed enrollment. Only available after `POST .../complete` when the training has a `certificate_template_id` configured.

**Path parameters**

| Parameter | Description |
|-----------|-------------|
| `id` | Enrollment ID |

**Request**

```http
GET /api/v1/training/enrollments/1/certificate
Authorization: Bearer <token>
Accept: application/json
```

**Errors:** `401` unauthenticated, `403` enrollment belongs to another user, `404` certificate not yet issued (training has no template, or `complete` not called yet).
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK',
                        'status' => 200,
                        'body' => [
                            'success' => true,
                            'data' => [
                                'serial' => 'CERT-2026-001',
                                'download_url' => 'https://ncda.fewaoms.com/api/v1/certificates/7/download?signature=…',
                            ],
                            'meta' => [],
                            'errors' => [],
                        ],
                    ],
                    [
                        'name' => '404 Not Issued',
                        'status' => 404,
                        'body' => ['success' => false, 'data' => null, 'meta' => [], 'errors' => [['code' => 'NOT_FOUND', 'message' => 'Certificate not yet issued', 'details' => []]]],
                    ],
                ],
            ],

            // === Downloads (module-gated: downloads) ===
            ['method' => 'GET', 'uri' => 'api/v1/downloads',
                'description' => "## List downloads\n\nPaginated list of published download items (PDFs, files) with metadata."],

            ['method' => 'GET', 'uri' => 'api/v1/downloads/latest',
                'description' => "## Latest downloads\n\nReturns the most recent N download items for widgets."],

            ['method' => 'POST', 'uri' => 'api/v1/downloads/{download}/download',
                'description' => "## Trigger download\n\nIncrements the download counter for the item and returns a signed URL to the file.\n\n**Response:** `{ data: { url } }`. **Errors:** `404` not found."],

            // === Compliance & Regulation (module-gated: legal_documents) ===
            ['method' => 'GET', 'uri' => 'api/v1/legal/categories',
                'description' => "## List legal categories\n\nReturns active Compliance & Regulation categories, each with a `published_document_count` of how many published documents it contains.\n\n**Auth:** none. **Module-gated:** `legal_documents`.\n\n**Response:** `{ data: { items: [{ id, slug, name_en, name_ne, description_en, description_ne, sort_order, published_document_count }] } }`.\n\n**Errors:** `403` (module not enabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/legal/categories/{category}/documents',
                'description' => "## List documents in a legal category\n\nCursor-paginated list of published legal documents in the given category, newest first. Draft documents are excluded.\n\n**Auth:** none. **Module-gated:** `legal_documents`.\n\n**Path param:** `category` — category slug.\n\n**Query params:** `page_size` *(optional integer, 5–50, default 20)*, `cursor` *(optional)*.\n\n**Response:** `{ data: { items: [LegalDocumentSummary] }, meta: { next_cursor, prev_cursor, page_size } }`.\n\n**Errors:** `403` (module not enabled); `404` (category slug not found)."],

            ['method' => 'GET', 'uri' => 'api/v1/legal/documents/{document}',
                'description' => "## Show a single legal document\n\nReturns one published legal document with full bilingual body, its category, and ordered attachments (file name, URL, size, MIME type).\n\n**Auth:** none. **Module-gated:** `legal_documents`.\n\n**Path param:** `document` — document slug.\n\n**Response:** `{ data: LegalDocumentResource }`.\n\n**Errors:** `403` (module not enabled); `404` (document not found, or not published — draft or future/unset publish date)."],

            // === Media gallery (module-gated: media_gallery) ===
            ['method' => 'GET', 'uri' => 'api/v1/media/albums',
                'description' => "## List media albums\n\nPaginated list of published photo albums with cover image and item counts."],

            ['method' => 'GET', 'uri' => 'api/v1/media/albums/{mediaAlbum}',
                'description' => "## Show media album\n\nReturns a single album with its full media item list.\n\n**Errors:** `404` not found."],

            ['method' => 'GET', 'uri' => 'api/v1/media/tags',
                'description' => "## List media tags\n\nReturns all tags used across published media albums."],

            ['method' => 'GET', 'uri' => 'api/v1/media/albums/by-tag/{tag}',
                'description' => "## Albums by tag\n\nPaginated albums having the given tag.\n\n**Errors:** `404` tag not found."],

            // === Locations ===
            // Public reference data (NOT module-gated): powers the cascading
            // province → district → local-level dropdowns in the membership and
            // professionals apply forms. Small bounded sets, so no cursor pagination —
            // each response returns all matching `data.items` plus `meta.count`.
            ['method' => 'GET', 'uri' => 'api/v1/locations/provinces',
                'description' => "## List provinces\n\nReturns Nepal administrative provinces (7). Used for the location cascade in registration / membership / professionals forms.\n\n**Query params:** `?q=` substring search across `name_en` and `name_ne`.\n\n**Response:** `data.items: [{id, name_en, name_ne}]`, `meta.count`."],

            ['method' => 'GET', 'uri' => 'api/v1/locations/districts',
                'description' => "## List districts\n\nReturns districts in a province.\n\n**Query params:** `?province_id=` (required), `?q=` substring search across `name_en` and `name_ne`.\n\n**Response:** `data.items: [{id, province_id, name_en, name_ne, code}]`, `meta.count`.\n\n**Errors:** `422` missing/unknown `province_id`."],

            ['method' => 'GET', 'uri' => 'api/v1/locations/local-levels',
                'description' => "## List local levels\n\nReturns local levels (palika) in a district. Search is especially useful here as there are ~753 nationwide.\n\n**Query params:** `?district_id=` (required), `?q=` substring search across `name_en` and `name_ne`.\n\n**Response:** `data.items: [{id, district_id, name_en, name_ne, type}]`, `meta.count`.\n\n**Errors:** `422` missing/unknown `district_id`."],

            // === Banners ===
            ['method' => 'GET', 'uri' => 'api/v1/banners',
                'description' => "## List banners\n\nReturns the active banners for the requested slot (`?slot=`). Includes image, target URL, and impression-tracking metadata."],

            ['method' => 'POST', 'uri' => 'api/v1/banners/{id}/click',
                'description' => "## Track banner click\n\nIncrements the click counter for the banner. Fire-and-forget — safe to call before navigation.\n\n**Errors:** `404` banner not found."],

            // === App slider (module-gated: app_slider) ===
            ['method' => 'GET', 'uri' => 'api/v1/app-slider',
                'description' => "## App slider\n\nReturns the active app-onboarding slider items (image + caption + CTA)."],

            // === Membership — public ===
            ['method' => 'GET', 'uri' => 'api/v1/membership/documents/requirements',
                'description' => "## Membership document requirements\n\nReturns the document types required for a membership application (id proof, photo, etc.) including upload constraints."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/types',
                'description' => "## List membership types\n\nReturns published membership types (e.g. Student, Lifetime, Corporate) with descriptions."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/types/{membershipType}',
                'description' => "## Show membership type\n\nReturns details for a single membership type.\n\n**Errors:** `404` not found / unpublished."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/types/{membershipType}/pricing-plans',
                'description' => "## Pricing plans for membership type\n\nReturns the pricing plans available for the given membership type (e.g. monthly/annual variants).\n\n**Errors:** `404` membership type not found."],

            ['method' => 'GET', 'uri' => 'api/v1/pricing-plans/{pricingPlan}',
                'description' => "## Show pricing plan\n\nReturns a single pricing plan with price, billing period, included perks.\n\n**Errors:** `404` not found."],

            // === Profile completion (legacy, authenticated) ===
            ['method' => 'GET', 'uri' => 'api/v1/profile/completion-schema',
                'description' => "## Profile completion schema (legacy)\n\nReturns the dynamic schema describing fields the user must complete after registration. Kept for backward compatibility with older clients — new flows use `/api/v1/membership/application/schema`.\n\n**Errors:** `401`."],

            ['method' => 'POST', 'uri' => 'api/v1/profile/complete',
                'description' => "## Complete profile (legacy)\n\nSubmits the legacy profile-completion form. Kept for backward compatibility. Custom answers are sent in `fields` keyed by code; a `file` field's answer is a `files.id` (or array of ids when `options.multiple`) uploaded beforehand via `POST /api/v1/files` (`collection=registration_field`).\n\n**Errors:** `401`, `422` validation."],

            // === Membership application (authenticated) ===
            ['method' => 'GET', 'uri' => 'api/v1/membership/application/schema',
                'description' => "## Membership application schema\n\nReturns the form schema for the membership application — dynamic per-tenant, includes field types, validation, and document requirements. Each entry in `fields[]` carries: `id`, `code`, `field_type`, `label_en`, `label_ne`, `placeholder_en`, `placeholder_ne`, `help_text_en`, `help_text_ne`, `options`, `validation_rules`, `requirement` (always `\"required\"`), `order_index`. Submit answers in the request `fields` object **keyed by `code`**.\n\n**`field_type` values:** `text`, `number`, `email`, `phone`, `date`, `select`, `radio`, `checkbox`, `location`, `file`.\n\n**`file` fields** collect an upload (e.g. applicant photo, a document/screenshot). `options` carries `accept` (array of allowed MIME types), `max_kb` (max size), and `multiple` (bool). Upload the file first via `POST /api/v1/files` with `collection=registration_field` (`scope=private`), then send the returned `file.id` as the field's answer in `fields` — a single integer id, or an array of ids when `options.multiple` is true.\n\n**Date fields** carry a normalized `options.allowed_calendars` array (e.g. `[\"bs\"]`, `[\"ad\"]`, or `[\"ad\",\"bs\"]`) resolved against the tenant default. `settings.default_calendar` (`\"ad\"` or `\"bs\"`) and `settings.both_render_mode` (`\"toggle\"` or `\"side_by_side\"`) are included in the top-level `settings` object so the mobile client can configure its calendar widget without per-field repetition.\n\n**Errors:** `401`."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/application',
                'description' => "## Submit membership application\n\nSubmits a complete membership application: form payload + uploaded document references. Triggers admin review notifications.\n\n**Custom fields** are sent in the `fields` object keyed by field `code` (see the application schema). For a `file` field, the answer is a `files.id` (single integer) or an array of ids when the field's `options.multiple` is true — upload via `POST /api/v1/files` with `collection=registration_field` first, then reference the returned `file.id`. The id must reference an existing private file.\n\n**Errors:** `401`, `422` validation, `409` already has an open application."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/application/status',
                'description' => "## Membership application status\n\nReturns the current state of the user's membership application (pending / approved / rejected) with admin remarks.\n\n**Errors:** `401`, `404` no application on file."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/application/invoice',
                'description' => "## Applicant's current invoice\n\nReturns the latest **issued (unpaid)** invoice on the authenticated applicant's current open membership request, or `data.invoice = null` if none. Lets a not-yet-member applicant (request at `awaiting_payment`, `is_member=false`) review their admin-issued initial-membership invoice **without** the member gate. The JSON shape is identical to `GET /api/v1/invoices/{invoice}` (`id, reference, status, invoice_type, amount_npr, issued_at, due_at, paid_at, membership_type, payment_method, payment_accounts, payments[], download`) so the mobile app parses applicant + member invoices the same way. Strictly scoped to the caller's own current request. Returns `null` when the `payments` module is disabled.\n\n**Auth:** `auth:sanctum` (NOT `ensure.member`).\n\n**Errors:** `401`."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/application/payment',
                'description' => "## Applicant manual-slip payment\n\nSubmits a manual payment slip for the applicant's current issued invoice. Body: `{ invoice_id, slip_file_id }` (the slip must be a previously uploaded private file in the `payment_slip` collection). Creates a `Payment` in `pending_review` via the same `ManualSlipService` the member endpoint uses, so admin review → onboarding (and membership activation) fire identically. Returns `201 { payment: { id, status, submitted_at } }`.\n\n**Auth:** `auth:sanctum` (NOT `ensure.member`).\n\n**Errors:** `401`, `404` invoice not the caller's current payable invoice / paid / void / `payments` module off, `422` validation or invalid slip file."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/application/payment/esewa/initiate',
                'description' => "## Applicant eSewa initiate\n\nInitiates an eSewa hosted-checkout for the applicant's current issued invoice. Body: `{ invoice_id }`. Mirrors `POST /api/v1/payments/esewa/initiate` exactly — same `EsewaGatewayService` payload + the same public `GET /api/v1/payments/esewa/verify` success/failure URLs (verify runs `MembershipOnboardingService` and activates membership on a confirmed payment). Returns `{ form_url, form_params, payment_id }`.\n\n**Auth:** `auth:sanctum` (NOT `ensure.member`).\n\n**Errors:** `401`, `404` invoice not the caller's current payable invoice / `payments` module off, `422` eSewa not configured."],

            // === Fundraiser (public, module-gated) ===
            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/campaigns',
                'description' => "## List fundraiser campaigns\n\nPaginated list of published fundraiser campaigns with goal, raised amount, and status."],

            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/campaigns/{frCampaign}',
                'description' => "## Show fundraiser campaign\n\nReturns full campaign detail: story, target amount, raised amount, donor count, gallery.\n\n**Errors:** `404` not found / unpublished."],

            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/campaigns/{frCampaign}/payment-methods',
                'description' => "## Campaign payment methods\n\nReturns the payment methods enabled for this fundraiser (eSewa, bank transfer, etc.).\n\n**Errors:** `404` campaign not found."],

            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/campaigns/{frCampaign}/donors',
                'description' => "## Campaign donors\n\nReturns the public donor list (those who chose to be visible) for the campaign, paginated."],

            ['method' => 'POST', 'uri' => 'api/v1/fundraiser/campaigns/{frCampaign}/donate/guest',
                'description' => "## Guest donation\n\nCreates a guest (unauthenticated) donation against the campaign. Returns a `reference_no` for follow-up status checks.\n\n**Errors:** `404` campaign not found, `422` validation."],

            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/donations/{frDonation}/status',
                'description' => "## Donation status (by reference)\n\nReturns the current state of a donation looked up by `reference_no`. Public — no auth required.\n\n**Errors:** `404` reference not found."],

            ['method' => 'POST', 'uri' => 'api/v1/fundraiser/donations/{frDonation}/slip/guest',
                'description' => "## Submit guest payment slip\n\nUploads a bank-transfer slip for a GUEST donation, looked up by `reference_no`. Body: `{ slip_file_id, donor_email, payment_method_account_id? }`.\n\n**This route is guest-only and heavily constrained.** Three independent checks must all pass:\n\n1. **The donation must NOT belong to a user** (`user_id IS NULL`). A donation made while signed in is rejected with `403` — it has an authenticated path (`POST /api/v1/fundraiser/donations/{frDonation}/slip`). Without this an authenticated donation, which carries the donor's own email, could be used to satisfy check 2 against the caller's own address.\n2. **`donor_email` is REQUIRED** and must match the donation record (constant-time compare). It is the only ownership proof on this unauthenticated route, and reference numbers (`FR-YYYYMMDD-0001`) are sequential and enumerable. A donation with no recorded `donor_email` cannot be claimed here at all.\n3. **`slip_file_id` must be an UNOWNED private file in the `fundraiser_slip` collection** (`scope=private`, `owner_user_id IS NULL`, `collection='fundraiser_slip'`). Anything else — including any file uploaded by a registered user — is rejected `422`. `POST /api/v1/files` requires auth and always stamps an owner, so the only files that qualify are those written by the public web donate form.\n\n`payment_method_account_id`, when given, must be ACTIVE and belong to a payment method linked to the donation's campaign.\n\n**Note:** a genuine guest has no way to obtain a `slip_file_id` through the API at all, so this route has no practical API caller; guest slips arrive via the public web donate form. Authenticated donors should use the one-call `POST /api/v1/fundraiser/campaigns/{frCampaign}/donate` with `slip_file`.\n\n**Errors:** `403` donation is owned / email mismatch, `404` reference not found, `422` file not an unowned fundraiser slip, `PAYMENT_METHOD_ACCOUNT_INVALID`."],

            // === Fundraiser (authenticated) ===
            ['method' => 'POST', 'uri' => 'api/v1/fundraiser/campaigns/{frCampaign}/donate',
                'description' => "## Authenticated donation (one-call, slip optional)\n\nCreates a donation as the authenticated user, pre-filling donor info from the profile, and — when a slip is attached — submits the bank-transfer slip in the SAME request.\n\n**Accepts `application/json` OR `multipart/form-data`.**\n\nBody: `amount_npr` (required, numeric, max 2 decimal places — `500.999` is now REJECTED rather than silently truncated by the `decimal:2` column cast; surrounding whitespace is trimmed, and the 422 message names the expected format so it can be shown to the donor as-is), `tier_id?`, `message?` (max 500), `is_anonymous?`, `payment_method_account_id?`, `slip_file?`.\n\n- **Without `slip_file`** — unchanged legacy behaviour: creates the donation only and returns `data.donation`. The three-call flow (`POST /files` → donate → `POST /slip`) keeps working exactly as before.\n- **With `slip_file`** (multipart) — creates the donation AND its payment atomically in one transaction, returning BOTH `data.donation` and `data.payment`. This is the preferred flow: a failure can no longer strand the donor with an orphaned `pending_payment` donation.\n\n`slip_file` rules: `mimes:pdf,png,jpg,jpeg`, `max:5120` KB. `mimes:` is content-based — Laravel guesses the extension from the file's actual bytes via finfo, ignoring the filename and the declared content type — so a GIF renamed to `.pdf` is rejected. **webp is not accepted here.**\n\n`payment_method_account_id` is consumed ONLY when a slip is attached. With a slip it must be ACTIVE and belong to a payment method linked to THIS campaign, else `422 PAYMENT_METHOD_ACCOUNT_INVALID`; on the donation-only path it is ignored rather than validated, so a campaign with an empty payment-method pivot can still take donations.\n\n**Errors:** `401`, `403` module disabled, `404` campaign not found, `422` validation / bad mime / campaign not accepting donations / amount outside the campaign's min-max / `PAYMENT_METHOD_ACCOUNT_INVALID`."],

            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/my-donations',
                'description' => "## My donations\n\nReturns the authenticated user's donation history.\n\n**Errors:** `401`."],

            ['method' => 'GET', 'uri' => 'api/v1/fundraiser/donations/{frDonation}',
                'description' => "## Show donation\n\nReturns full donation detail (the user must own the donation).\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'POST', 'uri' => 'api/v1/fundraiser/donations/{frDonation}/slip',
                'description' => "## Submit payment slip (three-call flow)\n\nAttaches an already-uploaded slip to the caller's own donation. Body: `{ slip_file_id, payment_method_account_id? }`, where `slip_file_id` comes from `POST /api/v1/files`.\n\nStill supported for the shipped mobile app, but new clients should prefer the one-call `POST /api/v1/fundraiser/campaigns/{frCampaign}/donate` with `slip_file`, which cannot strand a donation in `pending_payment`.\n\n**Ownership:** the donation must belong to the caller. A donation with a null `user_id` (guest) is rejected — the check no longer short-circuits on null.\n\n**The `slip_file_id` must be a file the caller uploaded AS A SLIP** — `scope=private`, `owner_user_id=<caller>`, AND `collection='fundraiser_slip'`. Anything else is rejected `422`, including a file the caller legitimately owns under another collection (`member_document`, `adr_report`, `accounting_receipt`, `payment_slip`). That is deliberate: the reviewing admin's access to a slip is authorized through the DONATION, so binding a foreign-collection file here would let a holder of `fundraiser.payments.review` read a file governed by `membership.documents.review` / `adr.reports.view` / `accounting.view`. **Upload the slip with `POST /api/v1/files` using `scope=private` and `collection=fundraiser_slip`.**\n\n`payment_method_account_id`, when given, must be ACTIVE and belong to a payment method linked to the donation's campaign.\n\n**Errors:** `401`, `403` not the donation owner, `404`, `422` validation / file not owned by caller / file not in the `fundraiser_slip` collection / `PAYMENT_METHOD_ACCOUNT_INVALID` / donation not accepting slips / a slip is already pending review."],

            // === Dashboard ===
            ['method' => 'GET', 'uri' => 'api/v1/dashboard',
                'description' => "## Member dashboard\n\nReturns the authenticated user's dashboard summary: membership status, current term, dues, recent payments, certificates, notifications.\n\n**Errors:** `401`."],

            // === Membership requests (v2) ===
            ['method' => 'GET', 'uri' => 'api/v1/membership/requests',
                'description' => "## List my membership requests\n\nReturns the authenticated user's membership requests (drafts + submitted)."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/requests/current',
                'description' => "## Current membership request\n\nReturns the most recent open membership request for the authenticated user. Each item in `documents[]` includes `id`, `file_url` (15-minute signed URL, null when not yet uploaded), and `status` (`not_uploaded` | `pending` | `approved` | `rejected`).\n\n**Errors:** `401`, `404` no current request."],

            ['method' => 'GET', 'uri' => 'api/v1/members/requests/current',
                'description' => "## Current member request (alias)\n\nAlias of `GET /api/v1/membership/requests/current` — preserved for older clients."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/requests',
                'description' => "## Create membership request\n\nCreates a new draft membership request that can later be edited and submitted.\n\n**Errors:** `401`, `422` validation, `409` already has an open request."],

            ['method' => 'PATCH', 'uri' => 'api/v1/membership/requests/{membershipRequest}',
                'description' => "## Update membership request\n\nUpdates fields of a draft membership request. Disallowed once the request is submitted.\n\n**Errors:** `401`, `403` not your request / already submitted, `404`, `422`."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/requests/{membershipRequest}/submit',
                'description' => "## Submit membership request\n\nFinalizes a draft membership request and sends it to admin review. After this point edits are disallowed.\n\n**Errors:** `401`, `403`, `404`, `422` missing required fields."],

            ['method' => 'DELETE', 'uri' => 'api/v1/membership/requests/{membershipRequest}',
                'description' => "## Delete membership request\n\nDeletes a draft membership request. Disallowed once submitted.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'POST', 'uri' => 'api/v1/members/requests/documents',
                'description' => "## Upload member request document\n\nUploads a document attached to the current membership request (id proof, photo, etc.). Returns the file reference for inclusion in the request payload.\n\n**Errors:** `401`, `422` validation."],

            // === Me / Profile ===
            ['method' => 'PATCH', 'uri' => 'api/v1/me/preferences/locale',
                'description' => "## Update locale preference\n\nUpdates the authenticated user's preferred locale (`en`, `ne`).\n\n**Request:** `{ locale }`. **Errors:** `401`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/me/profile',
                'description' => "## Show my profile\n\nReturns the authenticated user's editable profile (name, contact details, photo, banner, bio).\n\n**Response:** `data.profile` — includes:\n- `profile_photo_url` — signed avatar URL (15 min), or `null` when no real photo is uploaded (the client renders initials from `name`; no baked placeholder).\n- `profile_banner_url` — signed Facebook-style cover image URL (15 min) on the **top-level** profile, or `null` when unset. Banner lives on the user (every authenticated user can set one), not the member record.\n- `profile_banner_file_id` — current linked banner file id at the top level (or `null`).\n- `member.profile_photo_file_id` — current linked photo file id (or `null`).\n- `member.president_signature_url` and `member.secretary_signature_url` — 15-min signed URLs resolved from the tenant's default `IdCardTemplate`, or `null` when unset.\n- `member.province`, `member.district`, `member.local_level` — the member's address labels localised to `?lang=` (`en`|`ne`, default app locale), each `null` when the member has no such assignment. Consumed by the mobile ID card.\n- `member` is `null` for registered users who have not yet been approved as members.\n\n**Errors:** `401`."], // <!-- auto-seeded -->

            // (Banner lives on the user; non-members can set one and receive the signed URL.)

            ['method' => 'PATCH', 'uri' => 'api/v1/me/profile',
                'description' => "## Update my profile\n\nUpdates the authenticated user's editable profile fields.\n\n**Request body (all optional):**\n- `name`, `phone`, `preferred_locale`\n- `profile_photo_file_id` *(integer, must exist in `files`)* — link a previously uploaded private file as the avatar. **Works for non-members too** — for members, the avatar is stored on the member record (and consumed by ID cards/certificates/directory); for registered users without a member row, it is stored on the user record.\n- `remove_profile_photo` *(bool)* — clears the avatar; afterwards `profile_photo_url` returns `null` (clients render initials; no baked placeholder).\n- `profile_banner_file_id` *(integer, must exist in `files`)* — link a previously uploaded private file as the Facebook-style cover banner. Upload it first via `POST /api/v1/files` with `scope=private` and `collection=profile_banner`, then send the returned `file.id` here. **Works for non-members too** — every authenticated user can set a banner.\n- `remove_profile_banner` *(bool)* — clears `profile_banner_file_id` and `profile_banner_path` (no banner shown).\n\nThe response shape mirrors `GET /api/v1/me/profile` — including the refreshed top-level `profile_banner_url`.\n\n**Errors:** `401`, `422` validation (including `profile_banner_file_id` invalid/non-private)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/me/password',
                'description' => "## Update password\n\nChanges the authenticated user's password. Requires the current password. Revokes other Sanctum tokens.\n\n**Request:** `{ current_password, new_password }`. **Errors:** `401`, `422`."],

            ['method' => 'DELETE', 'uri' => 'api/v1/me/account',
                'description' => "## Delete my account (in-app account deletion request)\n\nFiles an account-deletion request for the authenticated user's OWN account from inside the app (Apple Guideline 5.1.1(v) / Google Play data-deletion).\n\n**Policy = ADMIN-APPROVED ANONYMIZE.** This endpoint does NOT immediately destroy the account. It:\n1. Creates a **pending account-removal request** in the admin inbox (`/admin/cms/removal-requests`), matched to this user. An admin runs the destructive anonymization (scrub all PII, delete uploaded blobs, retain de-identified financial records) after review.\n2. Immediately **hides the user's public data** — business listings are unlisted and the public members-directory row is hidden. This is REVERSIBLE; the account stays active and usable (login + tokens are NOT revoked) until the admin actions the request, so a mis-tap is recoverable.\n\n**Idempotent:** calling it again while a request is still open (pending / in_progress) re-uses the existing request instead of creating a duplicate.\n\n**Request body:** `{ password }` — the caller's CURRENT password, re-confirmed so a stolen token alone cannot trigger this. Google-only accounts (no usable password) may omit it. Optional `{ reason }` is recorded on the request.\n\n**Response (200):** `data` = `{ requested: true, status: 'pending', deleted: true }` (`deleted: true` retained for backward compatibility). The app treats any 2xx as success and clears the local session.\n\n**Auth:** Bearer token.\n\n**Errors:** `401`, `422` (`VALIDATION_ERROR` — password does not match)."],

            ['method' => 'POST', 'uri' => 'api/v1/me/data-removal',
                'description' => "## Request removal of my public data (in-app data deletion)\n\nFiles a DATA-removal request for the authenticated user from inside the app (Google Play data-deletion compliance). The in-app data-removal tile calls this instead of bouncing the user out to the public `/data-deletion` web form.\n\n**Policy = ADMIN-GATED + REVERSIBLE.** Nothing is hard-deleted. This endpoint:\n1. Creates a **pending data-removal request** in the admin inbox (`/admin/cms/removal-requests`), matched to this user, and emails the configured admin alert address.\n2. Immediately **hides the user's public data** — business listings are unlisted and the public members-directory row is hidden. This is REVERSIBLE; the account, login, tokens and membership are all untouched and stay fully usable, so a mis-tap is recoverable.\n\n**Idempotent:** calling it again while a data request is still open (pending / in_progress) re-uses the existing request instead of creating a duplicate, and does not re-notify admins. Independent of any open account-removal request.\n\n**Request body:** `{ reason }` *(optional, nullable string, max 1000)* — recorded on the request. **No password is required** (unlike `DELETE /api/v1/me/account`), because nothing destructive or irreversible happens here.\n\n**Response (200):** `data` = `{ requested: true, status: 'pending' }`.\n\n**Auth:** Bearer token.\n\n**Errors:** `401`, `422` (`VALIDATION_ERROR` — e.g. `reason` over 1000 chars), `429` (throttle 60/min)."],

            ['method' => 'GET', 'uri' => 'api/v1/me/pharmacy-dda',
                'description' => "## Show my pharmacy DDA info\n\nReturns the authenticated pharmacy member's DDA license, pharmacist-in-charge name, and optional renewal date. `data` is `null` when the member has not yet provided this info.\n\n**Response:** `data` = `{ dda_license_no, pharmacist_in_charge_name, next_renewal_date, updated_at }` or `null`.\n- `next_renewal_date` — nullable date string `YYYY-MM-DD` (the DDA license renewal date; `null` when unset). Drives the mobile Home renewal countdown.\n\n**Auth:** Bearer token.\n\n**Errors:** `401`, `404` (`NOT_PHARMACY_MEMBER`)."],
            ['method' => 'PATCH', 'uri' => 'api/v1/me/pharmacy-dda',
                'description' => "## Upsert my pharmacy DDA info\n\nCreates or updates the authenticated pharmacy member's DDA license, pharmacist-in-charge name, and optional renewal date. Saving a non-empty `dda_license_no` immediately unlocks `/api/v1/adr/*` reporting for this member (no admin approval required).\n\n**Body (JSON):**\n- `dda_license_no` *(required string, max 64)*\n- `pharmacist_in_charge_name` *(nullable string, max 255)*\n- `next_renewal_date` *(nullable date, `YYYY-MM-DD`)* — DDA license renewal date. Send `null` to clear it; omit the key to leave it unchanged.\n\n**Response:** `data` = full `PharmacyDdaResource` (includes `next_renewal_date` as `YYYY-MM-DD` or `null`).\n\n**Auth:** Bearer token.\n\n**Errors:** `401`, `404` (`NOT_PHARMACY_MEMBER`), `422` (validation)."],

            // === Files ===
            ['method' => 'POST', 'uri' => 'api/v1/files',
                'description' => "## Upload file\n\nGeneric authenticated file upload (multipart). Returns a stable file reference (uuid + URL) usable in subsequent payloads.\n\n**Body:** `file` (required), `scope` (`public` or `private`, default `private`), `collection` (free-form string up to 100 chars; recognised values include `profile_photo`, `profile_banner`, `professional_photo`, `professional_cover`, `registration_field`, etc.).\n\n**Size + MIME rules:**\n- Default collections (incl. `registration_field` for membership-application `file` fields): `pdf,png,jpg,jpeg`, max **5 MB**. Upload first, then pass the returned `file.id` as the `file`-type field's answer in `POST /api/v1/membership/application` (`fields` object).\n- `collection=profile_banner`: `png,jpg,jpeg,webp`, max **8 MB** (banners are larger than avatars).\n- `collection=professional_photo`: `png,jpg,jpeg,webp`, max **8 MB**, **forced `scope=public`**, must be **1:1** aspect ratio (±2%).\n- `collection=professional_cover`: `png,jpg,jpeg,webp`, max **8 MB**, **forced `scope=public`**, must be **16:9** aspect ratio (±2%).\n\n**Response (201):** `{ data: { file: { id, scope, collection, path, url } } }`. `url` is the public URL for `scope=public` uploads (the two `professional_*` collections always return it), and `null` for private uploads. Pass the returned `file.id` to `POST /api/v1/professionals/apply` or `PATCH /api/v1/professionals/me` as `photo_file_id` / `cover_file_id`.\n\n**Errors:** `401`, `413` too large, `422` validation (incl. wrong aspect ratio for the `professional_*` collections), `429` quota."],

            // === Support tickets ===
            ['method' => 'GET', 'uri' => 'api/v1/support/categories',
                'description' => "## Support ticket categories\n\nReturns the categories users can choose when filing a support ticket."],

            ['method' => 'GET', 'uri' => 'api/v1/support/tickets',
                'description' => "## List my support tickets\n\nReturns the authenticated user's support tickets, newest first."],

            ['method' => 'POST', 'uri' => 'api/v1/support/tickets',
                'description' => "## Create support ticket\n\nFiles a new support ticket.\n\n**Request:** `{ category_id, subject, message, attachments? }`. **Errors:** `401`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/support/tickets/{ticket}',
                'description' => "## Show support ticket\n\nReturns ticket detail with the message thread. The user must own the ticket.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'POST', 'uri' => 'api/v1/support/tickets/{ticket}/messages',
                'description' => "## Reply to support ticket\n\nAppends a message to the ticket thread.\n\n**Errors:** `401`, `403`, `404`, `422`."],

            // === Chats (module-gated: chats) ===
            // AC-UGC-4 (Apple Guideline 1.2): every chat-USE endpoint below is
            // additionally gated by the zero-tolerance EULA. A caller who has
            // not accepted the current EULA version receives `403` with error
            // code `CHAT_EULA_NOT_ACCEPTED` (meta carries current_version,
            // accepted_version, eula_url). The two `chats/eula*` endpoints are
            // exempt so the app can read state and record acceptance.
            // AC-UGC-6 (Apple Guideline 1.2 — moderation SLA): every chat-USE
            // endpoint below is ALSO gated against a moderator chat-ban. A banned
            // caller receives `403` with error code `CHAT_ACCESS_BANNED` (meta
            // carries banned_at). The ban is chat-scoped — the rest of the app
            // stays usable. Removed messages are redacted (tombstone body,
            // attachment nulled) and excluded from unread counts.
            ['method' => 'GET', 'uri' => 'api/v1/chats/eula',
                'description' => "## Chat EULA state\n\nReturns the caller's acceptance state for the versioned zero-tolerance chat EULA (no objectionable content / no abuse — Apple Guideline 1.2). The app reads this to decide whether to show the acceptance prompt before opening chat. **Not** behind the EULA gate.\n\n**Response `data`:** `{ current_version, accepted_version, accepted_at, must_accept, url }`. `must_accept` is `true` when `accepted_version` is null or below `current_version` (a newer EULA was published). `url` is the hosted EULA text (may be null until configured).\n\n**Errors:** `401`, `404` (chat module disabled)."],

            ['method' => 'POST', 'uri' => 'api/v1/chats/eula/accept',
                'description' => "## Accept chat EULA\n\nRecords the caller's acceptance of the current zero-tolerance chat EULA, setting `chat_eula_version = current_version` and `chat_eula_accepted_at = now()`. Idempotent. **Not** behind the EULA gate (it is how the gate is cleared).\n\n**Request:** `{ version? }` — optional; defaults to and is floored at `current_version`, so a replayed old version can never leave the gate satisfied with a stale value.\n\n**Response `data`:** same shape as `GET /chats/eula` (`must_accept` now `false`).\n\n**Errors:** `401`, `404` (chat module disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/chats',
                'description' => "## List my chats\n\nReturns chat threads the authenticated user participates in, ordered by most recent activity. A thread's `latest_message` preview is the redaction tombstone when the latest message was removed by a moderator (AC-UGC-6), and removed messages are excluded from each thread's `unread_count`.\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted — call `POST /chats/eula/accept` first.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator.\n\n**Errors:** `401`, `403` (`CHAT_EULA_NOT_ACCEPTED` or `CHAT_ACCESS_BANNED`)."],

            ['method' => 'POST', 'uri' => 'api/v1/chats',
                'description' => "## Create chat\n\nStarts a new 1:1 DM with another user or admin.\n\n**Block gate (AC-UGC-3):** opening a DM with a user blocked in either direction is rejected with `403 CHAT_USER_BLOCKED`.\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator.\n\n**Errors:** `401`, `403` (`CHAT_EULA_NOT_ACCEPTED`, `CHAT_ACCESS_BANNED`, or `CHAT_USER_BLOCKED`), `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/chats/unread-count',
                'description' => "## Unread chat count\n\nReturns the total unread message count for the authenticated user across all threads. Moderator-removed messages (AC-UGC-6) are NOT counted.\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator."],

            ['method' => 'GET', 'uri' => 'api/v1/chats/{chat}',
                'description' => "## Show chat\n\nReturns chat metadata + participants + recent messages. Caller must be a participant. Moderator-removed messages (AC-UGC-6) are returned with a redaction tombstone body and a null attachment (the row is kept for thread continuity).\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator.\n\n**Errors:** `401`, `403` (`CHAT_EULA_NOT_ACCEPTED`, `CHAT_ACCESS_BANNED`, or not a participant), `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/chats/{chat}/messages',
                'description' => "## List chat messages\n\nPaginated message history for the chat (cursor-based, newest first).\n\n**Block filtering (AC-UGC-3):** messages authored by a user the caller has blocked — or who has blocked the caller — are omitted (both directions).\n\n**Removed messages (AC-UGC-6):** a message removed by a moderator is still returned (thread continuity) but redacted — its `body` is the localized tombstone and `attachment_file_id` is null.\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator.\n\n**Errors:** `401`, `403` (`CHAT_EULA_NOT_ACCEPTED` or `CHAT_ACCESS_BANNED`), `404`."],

            ['method' => 'POST', 'uri' => 'api/v1/chats/{chat}/messages',
                'description' => "## Send chat message\n\nPosts a new message in the chat thread.\n\n**Request:** `{ body, attachment_file_id?, reply_to_message_id?, product_listing_id? }`. When `product_listing_id` is set, the message response includes a `product` summary block (id, name, price, primary_image_url) for rendering a product card.\n\n**Attachment scope:** `attachment_file_id`, when present, must reference a file the caller uploaded themselves (via `POST /files` with `collection=chat_attachment`); referencing another user's file id, or a file of any other collection, is rejected with `422` (`VALIDATION_ERROR`).\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator — the message is never stored and never sent.\n\n**Block gate (AC-UGC-3):** in a DM, if the sender has blocked the other participant (or vice versa) the send is rejected with `403` and error code `CHAT_USER_BLOCKED` — the message is never stored and never sent.\n\n**Content moderation:** the message `body` is screened by a server-side objectionable-content filter before it is persisted or delivered. A body containing a banned term is rejected with `422` and error code `CHAT_MESSAGE_BLOCKED` — the message is never stored and never sent.\n\n**Errors:** `401`, `403` (`CHAT_EULA_NOT_ACCEPTED`, `CHAT_ACCESS_BANNED`, or `CHAT_USER_BLOCKED`), `404`, `422` (validation, or `CHAT_MESSAGE_BLOCKED`)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/chats/{chat}/read',
                'description' => "## Mark chat as read\n\nMarks all messages in the chat as read up to the latest. Idempotent.\n\n**EULA gate (AC-UGC-4):** `403 CHAT_EULA_NOT_ACCEPTED` if the current zero-tolerance chat EULA has not been accepted.\n\n**Ban gate (AC-UGC-6):** `403 CHAT_ACCESS_BANNED` if the caller has been banned from chat by a moderator.\n\n**Errors:** `401`, `403` (`CHAT_EULA_NOT_ACCEPTED` or `CHAT_ACCESS_BANNED`), `404`."],

            // === Chat — block user (AC-UGC-3, Apple Guideline 1.2) ===
            // These three are under the chats module but deliberately NOT behind
            // the chat.eula gate — a user must be able to block / unblock / list
            // blocks regardless of EULA acceptance.
            ['method' => 'GET', 'uri' => 'api/v1/chats/blocks',
                'description' => "## List blocked users\n\nReturns the users the authenticated caller has blocked (AC-UGC-3). Each item carries `id`, `name`, and `avatar_url`.\n\n**Response `data`:** `{ items: [ { id, name, avatar_url } ] }`.\n\n**Not** behind the chat EULA gate. **Errors:** `401`, `404` (chat module disabled)."],

            ['method' => 'POST', 'uri' => 'api/v1/chats/blocks',
                'description' => "## Block a user\n\nBlocks another user (AC-UGC-3 — Apple Guideline 1.2). After blocking, neither party's messages are delivered to the other in EITHER direction, and a DM between them cannot be started or continued.\n\n**Request:** `{ user_id }` — the user to block. Idempotent: re-blocking is a no-op and still returns `200`.\n\n**Response `data`:** `{ blocked_user_id, is_blocked: true }`.\n\n**Not** behind the chat EULA gate. **Errors:** `401`, `404` (module disabled), `422` (missing/unknown `user_id`, or attempting to block yourself)."],

            ['method' => 'DELETE', 'uri' => 'api/v1/chats/blocks/{user}',
                'description' => "## Unblock a user\n\nRemoves a block the caller previously placed on `{user}` (AC-UGC-3). Idempotent: unblocking a user who is not blocked is a no-op and still returns `200`.\n\n**Response `data`:** `{ blocked_user_id, is_blocked: false }`.\n\n**Not** behind the chat EULA gate. **Errors:** `401`, `404` (module disabled or user not found)."],

            // === Chat — report content (AC-UGC-2, Apple Guideline 1.2) ===
            // Both are under the chats module but deliberately NOT behind the
            // chat.eula gate — reporting objectionable content is a safety
            // affordance a user must reach regardless of EULA acceptance. Each
            // report lands in the admin moderation queue as a pending row; the
            // ACTIONS on a report (delete message / ban user) are a separate
            // surface (admin only).
            ['method' => 'POST', 'uri' => 'api/v1/chats/{chat}/messages/{message}/report',
                'description' => "## Report a message\n\nReports a single chat message for moderation (AC-UGC-2 — Apple Guideline 1.2). Creates a `pending` report that surfaces in the admin moderation queue. The caller must be a participant of `{chat}`, and `{message}` must belong to it.\n\n**Request:** `{ reason, category? }` — `reason` is a required free-text note (max 500). `category` is optional and constrained to `spam` / `abuse` / `harassment` / `other`; when present it is prefixed onto the stored reason.\n\n**Idempotent** per (reporter, message): a repeat report is a no-op that returns the existing report unchanged.\n\n**Response `data`:** `{ report: { id, chat_id, chat_message_id, reported_user_id, reason, status, created_at } }` with `status: \"pending\"`.\n\n**Not** behind the chat EULA gate. **Errors:** `401`, `404` (module disabled, not a participant, or message not in chat), `422` (missing/invalid `reason`/`category`)."],

            ['method' => 'POST', 'uri' => 'api/v1/chats/reports/user',
                'description' => "## Report a user\n\nReports a user (the person, not one message) for moderation (AC-UGC-2 — Apple Guideline 1.2). Creates a `pending` report in the admin moderation queue with `reported_user_id` set and `chat_message_id` null.\n\n**Request:** `{ user_id, reason, category?, chat_id? }` — `user_id` is the reported user, `reason` a required free-text note (max 500), `category` optional (`spam` / `abuse` / `harassment` / `other`), `chat_id` optional context.\n\n**Idempotent** per (reporter, reported_user) while a prior report is still pending. Reporting yourself is rejected.\n\n**Response `data`:** `{ report: { id, chat_id, chat_message_id, reported_user_id, reason, status, created_at } }` with `status: \"pending\"`.\n\n**Not** behind the chat EULA gate. **Errors:** `401`, `404` (module disabled), `422` (missing/unknown `user_id`, invalid `reason`/`category`, or attempting to report yourself)."],

            // === Notifications ===
            ['method' => 'GET', 'uri' => 'api/v1/notifications',
                'description' => "## List my notifications\n\nPaginated notifications for the authenticated user, newest first."],

            ['method' => 'GET', 'uri' => 'api/v1/notifications/preferences',
                'description' => "## Notification preferences\n\nReturns the user's per-channel notification preferences (push, email, in-app)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/notifications/preferences',
                'description' => "## Update notification preferences\n\nUpdates the user's per-channel notification preferences.\n\n**Errors:** `401`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/notifications/unread-count',
                'description' => "## Unread notifications count\n\nReturns the number of unread notifications for the authenticated user."],

            ['method' => 'POST', 'uri' => 'api/v1/notifications/mark-all-read',
                'description' => "## Mark all notifications read\n\nMarks every unread notification for the user as read. Idempotent."],

            ['method' => 'GET', 'uri' => 'api/v1/notifications/{notification}',
                'description' => "## Show notification\n\nReturns a single notification by ID. Must belong to the authenticated user.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'DELETE', 'uri' => 'api/v1/notifications/{notification}',
                'description' => "## Delete notification\n\nRemoves the notification from the user's inbox.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'POST', 'uri' => 'api/v1/notifications/{notification}/read',
                'description' => "## Mark notification read\n\nMarks the given notification as read. Idempotent.\n\n**Errors:** `401`, `403`, `404`."],

            // === Devices ===
            ['method' => 'POST', 'uri' => 'api/v1/devices',
                'description' => "## Register device token\n\nRegisters an FCM/APNs push token against the authenticated user. Idempotent on `(user_id, token)`.\n\n**Request:** `{ token, platform, device_id? }`. **Errors:** `401`, `422`."],

            ['method' => 'DELETE', 'uri' => 'api/v1/devices/{token}',
                'description' => "## Unregister device token\n\nRemoves the supplied push token from the authenticated user.\n\n**Errors:** `401`, `404`."],

            // === Membership — member-only ===
            ['method' => 'GET', 'uri' => 'api/v1/membership/terms',
                'description' => "## List my membership terms\n\nReturns the authenticated member's current and historical membership terms.\n\n**Errors:** `401`, `403` not a member."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/term/current',
                'description' => "## Current membership term\n\nReturns the active membership term for the authenticated member, including renewal eligibility hints.\n\n**Errors:** `401`, `403`."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/documents',
                'description' => "## List my membership documents\n\nReturns documents attached to the member's profile (id, photo, certificates). Each item includes `id`, `file_url` (15-minute signed URL, null when not yet uploaded), and `status` (`not_uploaded` | `pending` | `approved` | `rejected`).\n\n**Errors:** `401`, `403`."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/documents',
                'description' => "## Upload membership document\n\nAttaches a new document to the member's profile.\n\n**Errors:** `401`, `403`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/documents/{document}/file',
                'description' => "## Stream membership document\n\nStreams the file content for the given document. Caller must own the document or have RBAC access.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/renewal/eligibility',
                'description' => "## Renewal eligibility\n\nReturns whether the authenticated member is eligible to renew now, with reason codes.\n\n**Errors:** `401`, `403`."],

            ['method' => 'GET', 'uri' => 'api/v1/membership/renewal/preview',
                'description' => "## Renewal preview\n\nReturns a dry-run breakdown of what a renewal would cost (pricing plan, taxes, dues) without committing.\n\n**Errors:** `401`, `403`."],

            ['method' => 'POST', 'uri' => 'api/v1/membership/renew',
                'description' => "## Renew membership\n\nCreates a renewal request — generates an invoice + payment record. Subsequent payment is via the regular payment flow.\n\n**Errors:** `401`, `403`, `422`, `409` not eligible."],

            // === Payment methods / payments / invoices (member-only) ===
            ['method' => 'GET', 'uri' => 'api/v1/payment-methods',
                'description' => "## List payment methods\n\nReturns the active payment methods configured for the tenant (cash, eSewa, bank transfer, etc.)."],

            ['method' => 'GET', 'uri' => 'api/v1/payments',
                'description' => "## List my payments\n\nPaginated payment history for the authenticated member."],

            ['method' => 'POST', 'uri' => 'api/v1/payments',
                'description' => "## Create payment\n\nCreates a payment record against an invoice. Returns the payment in `pending` state — actual money movement happens via the configured gateway.\n\n**Errors:** `401`, `403`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/payments/{payment}',
                'description' => "## Show payment\n\nReturns a single payment record. Caller must own the payment.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/payments/{payment}/status',
                'description' => "## Payment status\n\nReturns the current status of the payment, polling-friendly for gateway-redirect flows.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/payments/{payment}/receipt',
                'description' => "## Payment receipt metadata\n\nReturns receipt metadata + a signed download URL (`/api/v1/payments/{payment}/receipt/download`).\n\n**Errors:** `401`, `403`, `404`, `409` payment not yet completed."],

            ['method' => 'POST', 'uri' => 'api/v1/payments/esewa/initiate',
                'description' => "## Initiate eSewa payment\n\nCreates the eSewa hosted-checkout payload (form fields, signature) for the given pending payment. Frontend posts these fields to eSewa.\n\n**Errors:** `401`, `403`, `404`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/invoices',
                'description' => "## List my invoices\n\nPaginated list of invoices issued to the authenticated member."],

            ['method' => 'GET', 'uri' => 'api/v1/invoices/{invoice}',
                'description' => "## Show invoice\n\nReturns invoice detail (line items, totals, status).\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/invoices/{invoice}/download',
                'description' => "## Invoice download metadata\n\nReturns a signed URL pointing to `/api/v1/invoices/{invoice}/pdf`.\n\n**Errors:** `401`, `403`, `404`."],

            // === Certificates (member-only, module-gated) ===
            ['method' => 'GET', 'uri' => 'api/v1/certificates',
                'description' => "## List my certificates\n\nReturns the authenticated member's issued certificates."],

            ['method' => 'POST', 'uri' => 'api/v1/certificates/{certificateIssue}/signature',
                'description' => "## Submit certificate signature\n\nUploads the member's signature (image) for the given certificate issuance — required before download in some templates.\n\n**Errors:** `401`, `403`, `404`, `422`."],

            ['method' => 'GET', 'uri' => 'api/v1/certificates/{certificateIssue}/download',
                'description' => "## Download certificate\n\nStreams the rendered PDF certificate.\n\n**Errors:** `401`, `403`, `404`, `409` signature missing."],

            // === ID cards (member-only, module-gated) ===
            ['method' => 'GET', 'uri' => 'api/v1/id-cards',
                'description' => "## List my ID cards\n\nReturns the authenticated member's issued ID cards."],

            ['method' => 'GET', 'uri' => 'api/v1/id-cards/{idCardIssue}/download',
                'description' => "## Download ID card front\n\nStreams the rendered ID card front-side PDF/image.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/id-cards/{idCardIssue}/download-back',
                'description' => "## Download ID card back\n\nStreams the rendered ID card back-side PDF/image.\n\n**Errors:** `401`, `403`, `404`."],

            ['method' => 'GET', 'uri' => 'api/v1/me/id-card',
                'description' => "## My current ID card\n\nReturns the authenticated member's **current** ID-card issue regardless of render status, so the app can show a generating / ready / failed / empty state. Unlike `GET /api/v1/id-cards` (which lists only finished cards), a still-rendering card is visible here.\n\n\"Current\" is the latest issue that has **not** been superseded by a newer regenerate and has **not** been revoked. So an admin regenerate makes the newest card win, and a revoked card falls back to `none` (or the previous current card) — the app auto-reflects admin actions on its next fetch. The envelope shape is unchanged.\n\n**Response:** `data.id_card = { status, serial, issued_at, valid_from, valid_until, is_lifetime, has_back, front_url, back_url, verification_url }`\n\n- `status`: `\"generating\"` (render pending/in-flight) | `\"ready\"` (rendered) | `\"failed\"` (render error) | `\"none\"` (member has no current card — all other fields null/false).\n- `front_url` / `back_url`: short-lived **signed** image URLs (~45 min TTL) loadable with NO auth header (plain `Image.network`). Non-null only when `status = ready` and the file exists; `back_url` also requires `has_back`.\n- `verification_url`: public `/verify/id-card/{serial}` link; the app can render its own crisp native QR from it.\n\n**Errors:** `401`, `403` (module disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/id-cards/{idCardIssue}/image/front',
                'description' => "## ID card front image (signed)\n\nStreams the rendered front-face PNG for a **signed** URL (no bearer auth) so the mobile app can load it directly via `Image.network` / `CachedNetworkImage`. The signature is minted by `GET /api/v1/me/id-card` for the owning member and expires (~45 min). Only member-visible, fully generated cards are served.\n\n**Errors:** `403` (missing/invalid/expired signature), `404` (not a member card / not generated / file missing)."],

            ['method' => 'GET', 'uri' => 'api/v1/id-cards/{idCardIssue}/image/back',
                'description' => "## ID card back image (signed)\n\nStreams the rendered back-face PNG (QR side) for a **signed** URL (no bearer auth), analogous to the front image route. The signature is minted by `GET /api/v1/me/id-card`.\n\n**Errors:** `403` (missing/invalid/expired signature), `404` (not a member card / not generated / no back file)."],

            // === Announcement Banners (module-gated: announcement_banner) ===
            ['method' => 'GET', 'uri' => 'api/v1/announcements',
                'description' => "## List live announcement banners\n\nReturns all currently live announcement banners ordered by `display_order` (ascending).\n\nA banner is **live** when `is_active = true` AND `now()` is within `[starts_at, ends_at]` (null bounds are open-ended).\n\n**Response item:** `{ id, title, image_url, pdf_url, link_url, display_order, starts_at, ends_at }`\n\n- `image_url` and `pdf_url` are `null` when the respective file is not attached.\n- `link_url` is `null` when no click-through URL is set.\n- `starts_at` / `ends_at` are ISO-8601 strings or `null`.\n\nModule-gated by `announcement_banner`.\n\n**Errors:** `403` when the module is disabled."],

            // === Ad Banners (module-gated: ad_banner) ===
            ['method' => 'GET', 'uri' => 'api/v1/ad-banners',
                'description' => "## List ad banners for a page\n\nReturns active, mobile-enabled ad banners targeting the requested page slug.\n\n**Query params:**\n- `page` *(required)* — one of `home`, `members`, `news`, `notice`, `events`\n- `limit` *(optional, default 5, max 20)*\n\n**Response item:** `{ id, title, image_url, redirect_url, show_from, show_until, target_pages, show_as_overlay, aspect_ratio: '3:2' }`\n\nOnly banners where `is_active = true`, current time ∈ `[show_from, show_until]`, `show_on_mobile = true`, and `target_pages ∋ <page>` are returned. Module-gated by `ad_banner`.\n\n**Errors:** `404` (module not installed), `422` (invalid page)."],

            ['method' => 'GET', 'uri' => 'api/v1/ad-banners/overlay',
                'description' => "## Get first-visit overlay banner\n\nReturns one ad banner flagged as `show_as_overlay` that the device hasn't already dismissed. The overlay is intended to render once per device per banner.\n\n**Query params:**\n- `device_id` *(required)* — stable per-install identifier; the server hashes it before storage.\n\n**Response:** `{ item: <banner|null> }`. `null` means no eligible overlay banner — the client should not render anything.\n\nModule-gated by `ad_banner`."],

            ['method' => 'POST', 'uri' => 'api/v1/ad-banners/{id}/impression',
                'description' => "## Record ad banner impression\n\nIncrements `impression_count`, sets `last_impression_at`, and appends an `ad_banner_events` row of type `impression`.\n\n**Body params (form/json):**\n- `device_id` *(optional)* — same value used by the list endpoint\n- `page` *(optional)* — page slug or `overlay`\n\nFire-and-forget. Use `navigator.sendBeacon` from the client. Module-gated."],

            ['method' => 'POST', 'uri' => 'api/v1/ad-banners/{id}/click',
                'description' => "## Record ad banner click\n\nIncrements `click_count`, sets `last_clicked_at`, and appends an `ad_banner_events` row of type `click`. Returns the canonical `redirect_url` for the client to navigate to.\n\n**Response:** `{ recorded: true, redirect_url: '<https://...>' }`.\n\nUse from `<a onclick>` handlers via `sendBeacon` — never await this before navigation. Module-gated."],

            ['method' => 'POST', 'uri' => 'api/v1/ad-banners/{id}/dismiss',
                'description' => "## Dismiss overlay banner for this device\n\nRecords the dismissal so the same overlay banner is not returned to this device again. Increments `dismiss_count`, sets `last_dismissed_at`, and appends an `ad_banner_events` row of type `dismiss`.\n\n**Body params:**\n- `device_id` *(required)*\n\n**Response:** `{ recorded: true }`. Idempotent — resending for the same `(banner_id, device_id)` is a no-op. Module-gated."],

            // === Business Directory (module-gated: business_directory) ===
            ['method' => 'GET', 'uri' => 'api/v1/businesses',
                'description' => "## List active business listings\n\nPaginated list of active business directory listings. Honours the `business_directory.public_enabled` kill-switch — when disabled, all directory endpoints return 404.\n\n**Audience gate:** governed by `app_settings.business_directory.audience_scope` — `registered` (default, any authenticated user) or `members_only` (active Member row required). Anonymous or insufficient-permission callers receive `{ items: [] }` (200) — the list silently filters rather than 401/403 to keep clients simple. **Always send a Bearer token (`auth:sanctum`).**\n\n**Query params:**\n- `search` — substring match against `business_name`\n- `province_id`, `district_id`, `local_level_id` — location filters (numeric ids; provinces/districts/local_levels have no slug column)\n- `category` — category filter, accepts a **slug** (preferred, e.g. `?category=retail`) or a numeric id. `category_id` is still accepted for shipped clients. An unknown category is a `422` — it is never silently ignored\n- `page`, `page_size` *(default 20, max 50)*\n- `lang` — `en` or `ne` for localized location names. **Optional:** falls back to the `Accept-Language` header, then the tenant's default app locale. `?lang=` always wins when present.\n\n**Response item:** `{ id, slug, owner_user_id, business_name, phone_primary, status, cover_image_url, banner_image_url, profile_image_url, location: {…}, gps: {…}|null, fields: [{key, label, type, value}], submitted_at, approved_at }`. `owner_user_id` is the listing owner's user id — clients use it as the `recipient_id` for `POST /api/v1/chats` to DM the owner. `cover_image_url` and `banner_image_url` are aliases of the same banner file; `profile_image_url` is the square avatar/logo. All three are `null` when no image is set.\n\n**Errors:** `404` (module not enabled or public discovery disabled), `422` (unknown category filter)."],

            ['method' => 'GET', 'uri' => 'api/v1/businesses/fields',
                'description' => "## Business directory public field schema\n\nReturns the public-flagged custom field definitions configured by the tenant. Use this to render the submission form on the client (mobile, third-party) without hard-coding field keys.\n\n**Response item:** `{ id, key, label, label_en, label_ne, type, is_required, is_public, options, sort_order }`. `type` is one of `text|email|number|select|image|url|textarea|phone`.\n\n**RETIRED 2026-07-14:** the `address_line` and `details_en` definitions are gone. A business address is now the REQUIRED `province_id`/`district_id`/`local_level_id` cascade on the listing itself (first-class columns, not custom fields) — render the location cascade from `GET /api/v1/locations/*`, not from this catalog. Render the form from whatever this endpoint returns and the removal is transparent.\n\nOnly definitions with `is_public = true` are returned."],

            ['method' => 'GET', 'uri' => 'api/v1/businesses/categories',
                'description' => "## Business directory categories\n\nReturns the active business categories the tenant has configured. Use this to populate the category picker on the submission form and the `category_id` filter on `GET /api/v1/businesses`.\n\n**Query params:**\n- `lang` — `en` or `ne` for the localized category name. **Optional:** when omitted, the server falls back to the `Accept-Language` request header (`ne`, `ne-NP`, and `ne-NP,ne;q=0.9` all resolve to `ne`), then to the tenant's default app locale. `?lang=` always wins when present.\n\n**Response item:** `{ id, name, slug }`. **Meta:** `{ count }`.\n\nOnly categories with `is_active = true` are returned. Honours the `business_directory.public_enabled` kill-switch (`404` when disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/businesses/{businessListing}',
                'description' => "## Show single business listing\n\nReturns one active listing by numeric id, including its location relations, inlined field values, the fixed image URLs `cover_image_url` / `banner_image_url` / `profile_image_url`, and `owner_user_id` (the listing owner's user id — pass to `POST /api/v1/chats` as `recipient_id` to DM the owner). Pending/rejected/unlisted listings respond `404` from the public surface — owners can read those through `GET /api/v1/me/business-listing`.\n\n**Audience gate:** governed by `app_settings.business_directory.audience_scope` (see `GET /businesses`). Failing the gate returns `403 BUSINESS_DIRECTORY_MEMBERS_ONLY` (explicit here, unlike the silent-empty index). **Always send a Bearer token (`auth:sanctum`).**\n\n**Errors:** `403` (audience gate denies), `404` (not found, not active, or module disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/me/business-listing',
                'description' => "## Show my business listing\n\nReturns the authenticated user's single business listing (the schema enforces `unique(user_id)` on `business_listings`). Returns `{ listing: null }` when the user has not submitted one yet. When present, `listing` includes the fixed image URLs `cover_image_url` / `banner_image_url` / `profile_image_url` (each `null` when unset).\n\nAlways includes an `eligibility` block — `{ policy: \"members\"|\"open\", can_register: bool, reason_code: \"members_only\"|null }` — reflecting the tenant's `business_directory.registration_eligibility` setting, so clients can gate the \"register your business\" entry point.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `business_directory`."],

            ['method' => 'POST', 'uri' => 'api/v1/me/business-listing',
                'description' => "## Submit my business listing\n\nCreates a new listing for the authenticated user. Status starts as `pending` (or `active` if the tenant has auto-approve enabled). Returns `409 ALREADY_EXISTS` if the user already owns one — use PATCH to update or DELETE first.\n\nWhen the tenant's `business_directory.registration_eligibility` setting is `members`, non-members receive `403 REGISTRATION_NOT_ELIGIBLE`.\n\n**Body:** `business_name` *(required)*, `phone_primary` *(required)*, `category_id` *(required)*, **`province_id` / `district_id` / `local_level_id` — ALL THREE REQUIRED** (since 2026-07-14: the structured cascade IS the business address; the free-text `address_line` and `details_en` custom fields have been RETIRED and no longer appear in `GET /businesses/fields`), optional top-level `gps_lat`/`gps_lng` (additive map pin, never a substitute for the cascade), **required** fixed images `banner_image` and `profile_image` (image files, max 5 MB each — both mandatory on create), and `fields: [{ field_definition_id, value_text|value_number|value_image }]`. Send as `multipart/form-data` (the two required images make this a multipart request). The response `listing` echoes back `cover_image_url` / `banner_image_url` / `profile_image_url`.\n\n**Back-compat:** legacy top-level keys (`address`, `address_line`, `details`, `details_en`) are accepted and ignored — they never 422. `fields[].field_definition_id` values that no longer exist (a stale catalog from a pre-retirement app build) are dropped rather than rejected.\n\n**Errors:** `401`, `403`, `409`, `422` (missing `banner_image`/`profile_image`, or an incomplete province/district/local_level cascade)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/me/business-listing',
                'description' => "## Update my business listing\n\nUpdates the authenticated user's existing listing. Behaviour by current status:\n- `pending` or `active` → auto-publishing edit (audit-logged)\n- `rejected` → resubmits and flips back to `pending` (or `active` if auto-approve is on)\n- `unlisted` → `403 UNLISTED` (admin must relist first)\n\nAll body fields are optional; only supplied values are updated. **Location on PATCH:** `province_id` / `district_id` / `local_level_id` are `sometimes` + `filled` — omit them to keep the stored value, but you may not blank them out. (POST requires all three; PATCH does not newly force them, so an already-installed app doing a partial edit is never 422'd.) Top-level `gps_lat` / `gps_lng` are accepted unconditionally (the `business_directory.gps_enabled` setting only gates the admin UI picker, not API storage). Fixed images (`banner_image`, `profile_image`) and dynamic image fields preserve their prior value when no new upload is sent — send `multipart/form-data` (use `_method=PATCH` spoofing) to replace an image. The response `listing` includes `cover_image_url` / `banner_image_url` / `profile_image_url`.\n\n**Errors:** `401`, `403`, `404` (no listing yet), `422`."],

            ['method' => 'DELETE', 'uri' => 'api/v1/me/business-listing',
                'description' => "## Delete my business listing\n\nHard-deletes the authenticated user's listing and its image directory. Cascades remove field values and audit logs via FK constraints. Member-driven deletion is final — to take a listing out of circulation temporarily, admins should use the `unlist` action instead.\n\n**Errors:** `401`, `403`, `404` (no listing to delete)."],

            ['method' => 'GET', 'uri' => 'api/v1/business-directory/nearby/gps',
                'description' => "## Nearby businesses — GPS sort\n\nReturns active business listings that have GPS coordinates, sorted ascending by straight-line (Haversine) distance from the caller's current position. No radius cutoff — all matching listings are returned, closest first.\n\n**Query params:**\n- `lat` *(required)* — caller latitude, `-90` to `90`\n- `lng` *(required)* — caller longitude, `-180` to `180`\n- `limit` *(optional)* — page size, `5`–`50`, default `20`\n- `cursor` *(optional)* — opaque base64 cursor from `meta.next_cursor` for subsequent pages\n- `lang` *(optional)* — `en` or `ne` for localized location names. When omitted, the server falls back to the `Accept-Language` header, then the tenant's default app locale\n\n**Response item:** `{ id, slug, business_name, phone_primary, gps: {lat, lng}, distance_m, location: {province, district, local_level}, cover_image_url, banner_image_url, profile_image_url }`. `cover_image_url` and `banner_image_url` alias the same banner file.\n\n**Meta:** `{ count, centre: {lat, lng}, next_cursor, prev_cursor }`. `prev_cursor` is always `null` (forward-only pagination).\n\n**Errors:** `404` (module not enabled or public discovery disabled). `422` (missing/invalid `lat`/`lng`)."],

            // === NCDA Business Directory (module-gated: ncda_business_directory) ===
            ['method' => 'GET', 'uri' => 'api/v1/directory',
                'description' => "## List active business listings\n\nPaginated list of active business directory listings. Honours the `ncda_business_directory.public_enabled` kill-switch — when disabled, all directory endpoints return 404.\n\n**Audience gate:** governed by `app_settings.ncda_business_directory.audience_scope` — `registered` (default, any authenticated user) or `members_only` (active Member row required). Anonymous or insufficient-permission callers receive `{ items: [] }` (200) — the list silently filters rather than 401/403 to keep clients simple. **Always send a Bearer token (`auth:sanctum`).**\n\n**Query params:**\n- `search` — substring match against `business_name`\n- `province_id`, `district_id`, `local_level_id` — location filters (numeric ids; provinces/districts/local_levels have no slug column)\n- `category` — category filter, accepts a **slug** (preferred, e.g. `?category=retail`) or a numeric id. `category_id` is still accepted for shipped clients. An unknown category is a `422` — it is never silently ignored\n- `page`, `page_size` *(default 20, max 50)*\n- `lang` — `en` or `ne` for localized location names. **Optional:** falls back to the `Accept-Language` header, then the tenant's default app locale. `?lang=` always wins when present.\n\n**Response item:** `{ id, slug, owner_user_id, business_name, phone_primary, status, cover_image_url, banner_image_url, profile_image_url, location: {…}, gps: {…}|null, fields: [{key, label, type, value}], submitted_at, approved_at }`. `owner_user_id` is the listing owner's user id — clients use it as the `recipient_id` for `POST /api/v1/chats` to DM the owner. `cover_image_url` and `banner_image_url` are aliases of the same banner file; `profile_image_url` is the square avatar/logo. All three are `null` when no image is set.\n\n**Errors:** `404` (module not enabled or public discovery disabled), `422` (unknown category filter)."],

            ['method' => 'GET', 'uri' => 'api/v1/directory/fields',
                'description' => "## Business directory public field schema\n\nReturns the public-flagged custom field definitions configured by the tenant. Use this to render the submission form on the client (mobile, third-party) without hard-coding field keys.\n\n**Response item:** `{ id, key, label, label_en, label_ne, type, is_required, is_public, options, sort_order }`. `type` is one of `text|email|number|select|image|url|textarea|phone`.\n\n**RETIRED 2026-07-14:** the `address_line` and `details_en` definitions are gone. A business address is now the REQUIRED `province_id`/`district_id`/`local_level_id` cascade on the listing itself (first-class columns, not custom fields) — render the location cascade from `GET /api/v1/locations/*`, not from this catalog. Render the form from whatever this endpoint returns and the removal is transparent.\n\nOnly definitions with `is_public = true` are returned."],

            ['method' => 'GET', 'uri' => 'api/v1/directory/categories',
                'description' => "## Business directory categories\n\nReturns the active business categories the tenant has configured. Use this to populate the category picker on the submission form and the `category_id` filter on `GET /api/v1/ncda-businesses`.\n\n**Query params:**\n- `lang` — `en` or `ne` for the localized category name. **Optional:** when omitted, the server falls back to the `Accept-Language` request header (`ne`, `ne-NP`, and `ne-NP,ne;q=0.9` all resolve to `ne`), then to the tenant's default app locale. `?lang=` always wins when present.\n\n**Response item:** `{ id, name, slug }`. **Meta:** `{ count }`.\n\nOnly categories with `is_active = true` are returned. Honours the `ncda_business_directory.public_enabled` kill-switch (`404` when disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/directory/{ncdaBusinessListing}',
                'description' => "## Show single business listing\n\nReturns one active listing by numeric id, including its location relations, inlined field values, the fixed image URLs `cover_image_url` / `banner_image_url` / `profile_image_url`, and `owner_user_id` (the listing owner's user id — pass to `POST /api/v1/chats` as `recipient_id` to DM the owner). Pending/rejected/unlisted listings respond `404` from the public surface — owners can read those through `GET /api/v1/me/ncda-business-listing`.\n\n**Audience gate:** governed by `app_settings.ncda_business_directory.audience_scope` (see `GET /ncda-businesses`). Failing the gate returns `403 BUSINESS_DIRECTORY_MEMBERS_ONLY` (explicit here, unlike the silent-empty index). **Always send a Bearer token (`auth:sanctum`).**\n\n**Errors:** `403` (audience gate denies), `404` (not found, not active, or module disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/me/directory-listing',
                'description' => "## Show my business listing\n\nReturns the authenticated user's single business listing (the schema enforces `unique(user_id)` on `ncda_business_listings`). Returns `{ listing: null }` when the user has not submitted one yet — clients render that as the \"you have not applied\" state. When present, `listing` includes the fixed image URLs `cover_image_url` / `banner_image_url` / `profile_image_url` (each `null` when unset).\n\n**Approved vs not-applied:** read `listing.status` — `pending` | `active` | `rejected` | `unlisted`. `active` (with a non-null `approved_at`) means APPROVED and publicly listed. `listing: null` — and ONLY `listing: null` — means never applied. Never infer \"not applied\" from a missing/unknown field.\n\n**Legacy-table fallback (2026-07-14):** NCDA ran both directory modules at once, so some members' rows sit in the legacy `business_listings` table. When the caller has no row in `ncda_business_listings`, this endpoint now falls back to their legacy row and serializes it with the identical key set. Those members previously got `listing: null` and were told they had not applied even though their listing was approved. A write (POST/PATCH) adopts the legacy row into the fork table first, so it self-heals on first edit.\n\nAlways includes an `eligibility` block — `{ policy: \"members\"|\"open\", can_register: bool, reason_code: \"members_only\"|null }` — reflecting the tenant's `ncda_business_directory.registration_eligibility` setting, so clients can gate the \"register your business\" entry point.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `ncda_business_directory`."],

            ['method' => 'POST', 'uri' => 'api/v1/me/directory-listing',
                'description' => "## Submit my business listing\n\nCreates a new listing for the authenticated user. Status starts as `pending` (or `active` if the tenant has auto-approve enabled). Returns `409 ALREADY_EXISTS` if the user already owns one — use PATCH to update or DELETE first. (A member whose listing lives in the legacy `business_listings` table also gets `409`: the legacy row is adopted into the fork table first, so they are correctly treated as already owning a business rather than being allowed to create a duplicate.)\n\nWhen the tenant's `ncda_business_directory.registration_eligibility` setting is `members`, non-members receive `403 REGISTRATION_NOT_ELIGIBLE`.\n\n**Body:** `business_name` *(required)*, `phone_primary` *(required)*, `category_id` *(required)*, **`province_id` / `district_id` / `local_level_id` — ALL THREE REQUIRED** (since 2026-07-14: the structured cascade IS the business address; the free-text `address_line` and `details_en` custom fields have been RETIRED and no longer appear in `GET /directory/fields`), optional top-level `gps_lat`/`gps_lng` (additive map pin, never a substitute for the cascade), **required** fixed images `banner_image` and `profile_image` (image files, max 5 MB each — both mandatory on create), and `fields: [{ field_definition_id, value_text|value_number|value_image }]`. Send as `multipart/form-data` (the two required images make this a multipart request). The response `listing` echoes back `cover_image_url` / `banner_image_url` / `profile_image_url`.\n\n**Back-compat:** legacy top-level keys (`address`, `address_line`, `details`, `details_en`) are accepted and ignored — they never 422. `fields[].field_definition_id` values that no longer exist (a stale catalog from a pre-retirement app build) are dropped rather than rejected.\n\n**Errors:** `401`, `403`, `409`, `422` (missing `banner_image`/`profile_image`, or an incomplete province/district/local_level cascade)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/me/directory-listing',
                'description' => "## Update my business listing\n\nUpdates the authenticated user's existing listing. Behaviour by current status:\n- `pending` or `active` → auto-publishing edit (audit-logged)\n- `rejected` → resubmits and flips back to `pending` (or `active` if auto-approve is on)\n- `unlisted` → `403 UNLISTED` (admin must relist first)\n\nA listing that still lives in the legacy `business_listings` table is ADOPTED into `ncda_business_listings` before the edit is applied (idempotent, non-destructive), so the `field_definition_id`s you fetched from `GET /directory/fields` resolve correctly.\n\nAll body fields are optional; only supplied values are updated. **Location on PATCH:** `province_id` / `district_id` / `local_level_id` are `sometimes` + `filled` — omit them to keep the stored value, but you may not blank them out. (POST requires all three; PATCH does not newly force them, so an already-installed app doing a partial edit is never 422'd.) Top-level `gps_lat` / `gps_lng` are accepted unconditionally (the `ncda_business_directory.gps_enabled` setting only gates the admin UI picker, not API storage). Fixed images (`banner_image`, `profile_image`) and dynamic image fields preserve their prior value when no new upload is sent — send `multipart/form-data` (use `_method=PATCH` spoofing) to replace an image. The response `listing` includes `cover_image_url` / `banner_image_url` / `profile_image_url`.\n\n**Errors:** `401`, `403`, `404` (no listing yet), `422`."],

            ['method' => 'DELETE', 'uri' => 'api/v1/me/directory-listing',
                'description' => "## Delete my business listing\n\nHard-deletes the authenticated user's listing and its image directory. Cascades remove field values and audit logs via FK constraints. Member-driven deletion is final — to take a listing out of circulation temporarily, admins should use the `unlist` action instead.\n\nIf the member also has a twin row in the legacy `business_listings` table, that row is deleted too — otherwise the legacy-table fallback on `GET /me/directory-listing` would resurrect the business the member just deleted.\n\n**Errors:** `401`, `403`, `404` (no listing to delete)."],

            ['method' => 'GET', 'uri' => 'api/v1/directory/nearby/gps',
                'description' => "## Nearby businesses — GPS sort\n\nReturns active business listings that have GPS coordinates, sorted ascending by straight-line (Haversine) distance from the caller's current position. No radius cutoff — all matching listings are returned, closest first.\n\n**Query params:**\n- `lat` *(required)* — caller latitude, `-90` to `90`\n- `lng` *(required)* — caller longitude, `-180` to `180`\n- `limit` *(optional)* — page size, `5`–`50`, default `20`\n- `cursor` *(optional)* — opaque base64 cursor from `meta.next_cursor` for subsequent pages\n- `lang` *(optional)* — `en` or `ne` for localized location names. When omitted, the server falls back to the `Accept-Language` header, then the tenant's default app locale\n\n**Response item:** `{ id, slug, business_name, phone_primary, gps: {lat, lng}, distance_m, location: {province, district, local_level}, cover_image_url, banner_image_url, profile_image_url }`. `cover_image_url` and `banner_image_url` alias the same banner file.\n\n**Meta:** `{ count, centre: {lat, lng}, next_cursor, prev_cursor }`. `prev_cursor` is always `null` (forward-only pagination).\n\n**Errors:** `404` (module not enabled or public discovery disabled). `422` (missing/invalid `lat`/`lng`)."],

            // === Recall Reporting (module-gated: recall_reporting) ===
            ['method' => 'GET', 'uri' => 'api/v1/recalls',
                'description' => "## List published recall notices\n\nCursor-paginated list of published (non-withdrawn) recall notices. **Public-safety content** — readable without authentication so the mobile app and anonymous web visitors can browse recalls. When a user IS authenticated, the `recall.audience_scope` setting still applies: `registered` (default) allows any authenticated user; `members_only` restricts to active members. Anonymous callers always see the full published list (matches the public web route at `/recalls`).\n\n**Query params:**\n- `cursor` *(optional)* — opaque cursor from `meta.next_cursor`\n- `lang` *(optional)* — `en` or `ne` for localized text fields (default `en`)\n\n**Response:** `data.items[]` — each item: `{ id, title, description, reason, status, published_at, withdrawn_at, items_count, has_my_report }`. Bilingual fields collapse to the requested `lang`. `status` is one of `draft`, `published`, `withdrawn`.\n\n**Meta:** `{ next_cursor, prev_cursor }`.\n\n**Auth:** None required. **Module-gated:** `recall_reporting`.\n\n**Errors:** `403` (audience restricted, authenticated only), `404` (module not installed)."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/recalls/{recall}',
                'description' => "## Show single recall notice\n\nReturns a published recall notice and its line items (medicines/batches subject to recall). **Public-safety content** — readable without authentication. When a user IS authenticated, the `recall.audience_scope` setting (`registered` / `members_only`) is enforced; anonymous callers always see published notices. Withdrawn notices respond `404`.\n\n**Response:** `data` — `{ id, title, description, reason, status, published_at, withdrawn_at, items_count, has_my_report, items: [{ id, product_name, batch_number, … }] }`. Bilingual fields collapse to the requested `lang` (default `en`). `status` is one of `draft`, `published`, `withdrawn`.\n\n**Auth:** None required. **Module-gated:** `recall_reporting`.\n\n**Errors:** `403` (audience restricted, authenticated only), `404` (not found or withdrawn)."], // <!-- auto-seeded -->

            ['method' => 'POST', 'uri' => 'api/v1/recall-reports',
                'description' => "## Submit a recall report\n\nPharmacy submits a compliance report for a specific recall (linked) or as a standalone report (both `recall_notice_id` and `recall_item_id` null). When linked, `product_name` and `batch_number` are auto-filled from the recall item and must not be sent.\n\n**Body (JSON):**\n- `recall_notice_id` *(nullable integer)* — must be paired with `recall_item_id`\n- `recall_item_id` *(nullable integer)* — must be paired with `recall_notice_id`\n- `pharmacy_name`, `address`, `contact_no`, `email` *(required strings)*\n- `contact_person_name` *(nullable)*\n- `product_name`, `batch_number` *(required when standalone; auto-set when linked)*\n- `received_qty`, `sold_qty`, `stock_in_qty` *(required integers ≥ 0)*\n- `returned_qty` *(nullable integer)*\n- `vendor`, `remarks` *(nullable)*\n\n**Response:** `201` with `data` = full `RecallReportResource`.\n\n**Auth:** Bearer token. **Module-gated:** `recall_reporting`.\n\n**Errors:** `401`, `422` (validation or `RECALL_WITHDRAWN`), `403` (audience restricted)."],

            ['method' => 'GET', 'uri' => 'api/v1/recall-reports',
                'description' => "## List my recall reports\n\nCursor-paginated list of recall reports submitted by the authenticated user, ordered most-recent first.\n\n**Response:** `data.items[]` — each: `{ id, recall_notice_id, recall_item_id, pharmacy_name, product_name, batch_number, received_qty, sold_qty, stock_in_qty, returned_qty, vendor, submitted_at }`.\n\n**Meta:** `{ next_cursor, prev_cursor }`.\n\n**Auth:** Bearer token. **Module-gated:** `recall_reporting`."],

            ['method' => 'GET', 'uri' => 'api/v1/recall-reports/{recallReport}',
                'description' => "## Show single recall report\n\nReturns the full detail of one recall report. Only the submitting user may read their own reports — any other user receives `403 FORBIDDEN`.\n\n**Response:** `data` = full `RecallReportResource` (`{ id, recall_notice_id, recall_item_id, pharmacy_name, address, contact_no, email, contact_person_name, product_name, batch_number, received_qty, sold_qty, stock_in_qty, returned_qty, vendor, remarks, submitted_at }`).\n\n**Auth:** Bearer token. **Module-gated:** `recall_reporting`.\n\n**Errors:** `401`, `403` (not owner), `404` (not found)."],

            // === ADR Reporting (module-gated: adr_reporting) ===
            ['method' => 'GET', 'uri' => 'api/v1/adr/meta',
                'description' => "## ADR reporting metadata\n\nReturns all enum look-up tables, field limits, and attachment constraints needed to build and validate the ADR submission form on the client.\n\n**Module-gated:** `adr_reporting`. No auth required.\n\n**Response:** `{ enums: { gender, route_of_administration, seriousness, outcome, report_status }, field_limits: {…}, attachments: { max_count, max_size_kb, allowed_extensions } }`."],

            ['method' => 'GET', 'uri' => 'api/v1/adr/eligibility',
                'description' => "## ADR submission eligibility check\n\nChecks whether the authenticated user's member account is eligible to submit ADR reports.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `adr_reporting`.\n\n**Response:** `{ eligible: bool, reason_code: string|null, reason: string|null, pharmacy: { name, dda_license_no }|null }`.\n\n**Reason codes:** `NOT_A_MEMBER`, `MEMBERSHIP_INACTIVE`, `NO_DDA_LICENSE`.\n\n**Errors:** `401`, `403` (module disabled)."],

            ['method' => 'POST', 'uri' => 'api/v1/adr/reports',
                'description' => "## Submit ADR report\n\nCreates a new Adverse Drug Reaction report for the authenticated pharmacy member. Returns the report with tracking ID in `submitted` status.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `adr_reporting`.\n\n**Body (multipart/form-data):** `patient_initials` *(req)*, `patient_age` *(req, 0–150)*, `patient_gender` *(req: male|female|other)*, `patient_weight_kg` *(opt)*, `drug_name` *(req)*, `drug_strength_dose` *(opt)*, `drug_route` *(opt)*, `therapy_from`/`therapy_to` *(opt, Y-m-d)*, `reaction_description` *(req)*, `reaction_onset_date` *(opt, Y-m-d)*, `seriousness` *(req: serious|non_serious)*, `outcome` *(opt)*, `other_medicines`, `medical_history`, `other_comments` *(opt)*, `attachments[]` *(opt, max 3 files, 5 MB each, JPEG/PNG/GIF/WEBP/HEIC/HEIF/BMP/PDF)*.\n\n**Response (201):** `{ tracking_id, status: 'submitted', submitted_at, report: <AdrReportResource> }`.\n\n**Errors:** `401`, `403 MEMBERSHIP_INACTIVE`, `403 NO_DDA_LICENSE`, `422`."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/adr/reports',
                'description' => "## List ADR reports\n\nReturns a cursor-paginated list of ADR reports belonging to the authenticated member.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `adr_reporting`.\n\n**Query params:** `status` *(opt: submitted|under_review|reviewed)*, `per_page` *(opt, 1–50, default 20)*, `cursor` *(opt, opaque cursor string)*.\n\n**Response:** `{ data: [AdrReportSummary], meta: { next_cursor, prev_cursor, per_page } }`.\n\n**Errors:** `401`, `403 NOT_A_MEMBER`."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/adr/reports/{trackingId}',
                'description' => "## Get ADR report detail\n\nReturns the full ADR report resource including attachments and admin feedback, scoped to the authenticated member.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `adr_reporting`.\n\n**Path param:** `trackingId` — the ADR tracking ID (e.g. `ADR-2026-000001`).\n\n**Response:** `{ data: AdrReportResource }` with top-level `id`, `tracking_id`, `status`, `status_label`, `has_unread_feedback` (bool, derived from unread feedback), `submitted_at`, `reviewed_at`, plus nested `patient`, `drug`, `reaction`, `additional`, `pharmacy { member_id, name, dda_license_no }`, `attachments[]`, and `feedback[] { id, message, sent_at, read_at, sender, from_admin_name }`. Note: `sender` and `from_admin_name` carry the same admin display name; `from_admin_name` is kept for backward compatibility and may be removed in a future version.\n\n**Errors:** `401`, `403 NOT_A_MEMBER`, `404 NOT_FOUND`."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/adr/reports/{trackingId}/attachments/{attachment}',
                'description' => "## Get attachment signed URL\n\nGenerates a 60-minute temporary signed URL for downloading a private attachment on an ADR report owned by the authenticated member.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `adr_reporting`.\n\n**Path params:** `trackingId`, `attachment` (attachment ID).\n\n**Response:** `{ data: { url, expires_at, mime_type, original_name } }`.\n\n**Errors:** `401`, `403 NOT_A_MEMBER`, `404 NOT_FOUND`."], // <!-- auto-seeded -->

            ['method' => 'POST', 'uri' => 'api/v1/adr/reports/{trackingId}/feedback/read',
                'description' => "## Mark feedback as read\n\nMarks all unread admin feedback on an ADR report as read for the authenticated member.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `adr_reporting`.\n\n**Path param:** `trackingId`.\n\n**Response:** `{ data: { unread_count: 0 } }`.\n\n**Errors:** `401`, `403 NOT_A_MEMBER`, `404 NOT_FOUND`."], // <!-- auto-seeded -->

            // === Loans (module-gated: loans) ===
            ['method' => 'GET', 'uri' => 'api/v1/loans',
                'description' => "## List member loans\n\nReturns the authenticated member's loans, newest first, with cursor pagination. Returns an empty list if the member has no loans.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `loans`.\n\n**Query:** `page_size` (default 20), `cursor` (opaque token from `meta.cursors`).\n\n**Response:** `{ data: { items: [LoanResource] }, meta: { cursors: { next, prev } } }`. `next`/`prev` are null when there is no further page. Each `LoanResource` includes a `repayment_frequency: { name, interval_unit: 'days'|'weeks'|'months'|null, interval_count: int|null }` block describing the admin-chosen cadence.\n\n**Errors:** `401`, `403 MODULE_DISABLED`."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/loans/{loan}',
                'description' => "## Get loan detail\n\nReturns full details for a single loan including repayment schedule, next installment, and payment history. Enforces ownership — member can only view their own loans.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `loans`.\n\n**Path param:** `loan` — loan ID.\n\n**Response:** `{ data: { loan, installments: [], next_installment, payments: [] } }`. The `loan` payload includes a `repayment_frequency: { name, interval_unit: 'days'|'weeks'|'months'|null, interval_count: int|null }` block — clients should prefer the admin-supplied `name` (which may be 'Monthly', 'Quarterly', 'Every 45 days', etc.) and fall back to `interval_count`+`interval_unit` when `name` is null.\n\n**Errors:** `401`, `403 FORBIDDEN`, `404`."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/loans/{loan}/installments',
                'description' => "## Get loan repayment schedule\n\nReturns all installments ordered by installment number. Enforces ownership.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `loans`.\n\n**Response:** `{ data: { items: [LoanInstallmentResource] } }`.\n\n**Errors:** `401`, `403 FORBIDDEN`, `404`."], // <!-- auto-seeded -->

            ['method' => 'GET', 'uri' => 'api/v1/loans/{loan}/payments',
                'description' => "## Get loan payment history\n\nReturns all recorded payments ordered by payment date descending. Enforces ownership.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `loans`.\n\n**Response:** `{ data: { items: [LoanPaymentResource] } }`.\n\n**Errors:** `401`, `403 FORBIDDEN`, `404`."], // <!-- auto-seeded -->

            // === Voting / Polls (module-gated: voting) ===
            ['method' => 'GET', 'uri' => 'api/v1/polls',
                'description' => "## List member-visible polls\n\nReturns published + recently-closed polls whose per-poll audience includes the authenticated member, newest first, with cursor pagination. Drafts and polls the member is not eligible for are omitted.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `voting`.\n\n**Query:**\n- `page_size` *(optional integer, default 20)*\n- `cursor` *(optional)* — opaque token from `meta.cursors`\n- `open` *(optional boolean, default off)* — when truthy (`1`/`true`), returns ONLY polls currently accepting votes: `status = published` AND `opens_at` is null-or-past AND `closes_at` is null-or-future (half-open `[opens_at, closes_at)` — a poll closing exactly now is closed). Filtering happens in SQL, so an open-only client does not have to page-walk the full history. Omitting the param (or `open=0`) preserves the legacy unfiltered behaviour.\n\n**Response:** `{ data: { items: [Poll] }, meta: { cursors: { next, prev } } }`. Each item: `id`, `title`, `description`, `status`, `max_selections`, `allow_revote`, `opens_at`, `closes_at`, `is_open`, `has_voted`, `results_visible`, `total_votes`. `is_open` is the server-authoritative open state (same value as the detail payload) — clients should use it rather than recomputing openness from `opens_at`/`closes_at` against the device clock. `total_votes` is null unless `results_visible` (the member has voted OR the poll is closed). Tallies are anonymous — no member↔choice mapping is ever exposed.\n\n**Errors:** `401`, `404 MODULE_DISABLED`.",
                'fixtures' => [[
                    'name' => 'Success — open poll, not yet voted',
                    'status' => 200,
                    'body' => [
                        'data' => ['items' => [[
                            'id' => 12,
                            'title' => 'Pick the AGM venue',
                            'description' => 'Where should we host this year\'s AGM?',
                            'status' => 'published',
                            'max_selections' => 1,
                            'allow_revote' => false,
                            'opens_at' => '2026-06-10T09:00:00+05:45',
                            'closes_at' => '2026-06-20T17:00:00+05:45',
                            'is_open' => true,
                            'has_voted' => false,
                            'results_visible' => false,
                            'total_votes' => null,
                        ]]],
                        'meta' => ['cursors' => ['next' => null, 'prev' => null]],
                        'error' => null,
                    ],
                ]]],

            ['method' => 'GET', 'uri' => 'api/v1/polls/{poll}',
                'description' => "## Get poll detail\n\nReturns a poll with its options for the authenticated member. Results (per-option `votes_count` + `total_votes`) are revealed only when `results_visible` is true — i.e. the member has already voted OR the poll is closed; otherwise those fields are null to preserve the \"results after you vote\" guarantee.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `voting`.\n\n**Path param:** `poll` — poll ID.\n\n**Response:** `{ data: { poll (+ is_open), options: [{ id, label, sort_order, votes_count }], is_eligible, my_selection: [int], has_voted, results_visible, total_votes } }`. `my_selection` is the option ids the member chose (or `[]`). `votes_count`/`total_votes` are null when results are not visible.\n\n**Errors:** `401`, `403 FORBIDDEN` (audience excludes the member), `404`.",
                'fixtures' => [[
                    'name' => 'Success — detail before voting (results hidden)',
                    'status' => 200,
                    'body' => [
                        'data' => [
                            'poll' => [
                                'id' => 12,
                                'title' => 'Pick the AGM venue',
                                'description' => 'Where should we host this year\'s AGM?',
                                'status' => 'published',
                                'max_selections' => 1,
                                'allow_revote' => false,
                                'opens_at' => '2026-06-10T09:00:00+05:45',
                                'closes_at' => '2026-06-20T17:00:00+05:45',
                                'is_open' => true,
                            ],
                            'options' => [
                                ['id' => 31, 'label' => 'Pokhara', 'sort_order' => 0, 'votes_count' => null],
                                ['id' => 32, 'label' => 'Kathmandu', 'sort_order' => 1, 'votes_count' => null],
                            ],
                            'is_eligible' => true,
                            'my_selection' => [],
                            'has_voted' => false,
                            'results_visible' => false,
                            'total_votes' => null,
                        ],
                        'meta' => [],
                        'error' => null,
                    ],
                ]]],

            ['method' => 'POST', 'uri' => 'api/v1/polls/{poll}/vote',
                'description' => "## Cast a vote\n\nCasts (or, when `allow_revote` is true, replaces) the authenticated member's vote on a poll. On success returns the same shape as `GET /api/v1/polls/{poll}` with results now revealed.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `voting`.\n\n**Path param:** `poll` — poll ID.\n\n**Body:** `{ \"option_ids\": [int, ...] }` — required, at least one, each an integer; count must be ≤ the poll's `max_selections` and every id must belong to the poll.\n\n**Response (200):** `{ data: { poll (+ is_open), options (with votes_count), is_eligible, my_selection, has_voted: true, results_visible: true, total_votes } }`.\n\n**Rejections carry a distinct `error.code`** so the client can say what actually happened — do NOT infer the cause from the 422 status alone:\n\n| `error.code` | HTTP | Cause | What the member should be told |\n|---|---|---|---|\n| `POLL_NOT_OPEN` | 422 | Poll is draft/closed or outside its `[opens_at, closes_at)` window | \"This poll is closed — your vote was not recorded.\" |\n| `ALREADY_VOTED` | 422 | Member already voted and `allow_revote` is false | \"You have already voted.\" **Their vote IS recorded — never say it was not.** Re-fetch the poll to show their counted selection. |\n| `BAD_SELECTION` | 422 | Empty selection, unknown option id, or more options than `max_selections` | \"Please choose a valid option.\" |\n| `FORBIDDEN` | 403 | The poll's audience filters exclude this member | \"You are not eligible to vote in this poll.\" |\n\n**Errors:** `401`, `403 FORBIDDEN`, `422 POLL_NOT_OPEN` / `ALREADY_VOTED` / `BAD_SELECTION`, `422` (validation — empty/missing `option_ids`).",
                'fixtures' => [[
                    'name' => 'Success — vote cast, results revealed',
                    'request' => ['option_ids' => [31]],
                    'status' => 200,
                    'body' => [
                        'data' => [
                            'poll' => [
                                'id' => 12,
                                'title' => 'Pick the AGM venue',
                                'description' => 'Where should we host this year\'s AGM?',
                                'status' => 'published',
                                'max_selections' => 1,
                                'allow_revote' => false,
                                'opens_at' => '2026-06-10T09:00:00+05:45',
                                'closes_at' => '2026-06-20T17:00:00+05:45',
                                'is_open' => true,
                            ],
                            'options' => [
                                ['id' => 31, 'label' => 'Pokhara', 'sort_order' => 0, 'votes_count' => 1],
                                ['id' => 32, 'label' => 'Kathmandu', 'sort_order' => 1, 'votes_count' => 0],
                            ],
                            'is_eligible' => true,
                            'my_selection' => [31],
                            'has_voted' => true,
                            'results_visible' => true,
                            'total_votes' => 1,
                        ],
                        'meta' => [],
                        'error' => null,
                    ],
                ], [
                    'name' => 'Rejected — already voted (vote IS recorded)',
                    'request' => ['option_ids' => [32]],
                    'status' => 422,
                    'body' => [
                        'data' => null,
                        'meta' => ['request_id' => null],
                        'error' => [
                            'code' => 'ALREADY_VOTED',
                            'message' => 'You have already voted and changes are not allowed.',
                            'details' => [],
                        ],
                    ],
                ], [
                    'name' => 'Rejected — poll not open',
                    'request' => ['option_ids' => [31]],
                    'status' => 422,
                    'body' => [
                        'data' => null,
                        'meta' => ['request_id' => null],
                        'error' => [
                            'code' => 'POLL_NOT_OPEN',
                            'message' => 'This poll is not open for voting.',
                            'details' => [],
                        ],
                    ],
                ]]],

            // === Professionals (module-gated: professionals) ===
            ['method' => 'GET', 'uri' => 'api/v1/professionals',
                'description' => "## List approved professionals\n\nPublic list of approved professionals (status = `approved`). No authentication required.\n\n**Auth:** none. **Module-gated:** `professionals`.\n\n**Query params:**\n- `category` *(optional integer)* — filter by `ProfessionalCategory` id\n- `q` *(optional string)* — case-insensitive substring match against full name or license number\n- `city` *(optional string)* — exact match against the `city` column\n- `limit` *(optional integer, 1–50, default 20)* — page size\n\n**Response:** `{ data: { items: [ProfessionalSummary] }, meta: { next_cursor, prev_cursor } }`.\n\n**Errors:** `404` (module not enabled), `422` (invalid `limit`)."],

            ['method' => 'GET', 'uri' => 'api/v1/professionals/{id}',
                'description' => "## Show a single approved professional\n\nReturns one approved professional with category metadata and public-visible custom fields.\n\n**Auth:** none. **Module-gated:** `professionals`.\n\n**Path param:** `id` — Professional id (numeric).\n\n**Response:** `{ data: ProfessionalResource }` where `ProfessionalResource` includes `custom_fields` (public-visible field values, AD canonical for date fields) and `custom_fields_bs` (object of `{ fieldKey: {y,m,d} }` for date fields where the user originally entered a BS date — omitted keys mean no BS sibling was stored).\n\n**Errors:** `404` (not found, or status != `approved`)."],

            ['method' => 'GET', 'uri' => 'api/v1/professional-categories',
                'description' => "## List active professional categories\n\nReturns active categories along with their public-visible field definitions — used by mobile/web clients to render category pickers and per-category detail layouts.\n\n**Auth:** none. **Module-gated:** `professionals`.\n\n**Response:** `{ data: { items: [{ id, key, name_en, name_ne, description_en, description_ne, default_calendar, both_render_mode, fields: [{ key, label_en, label_ne, type, options, required, allowed_calendars? }] }] } }`. `default_calendar` (`ad`|`bs`) and `both_render_mode` (`toggle`|`side_by_side`) reflect the tenant-level date-field settings. `allowed_calendars` is present (and non-empty) only on fields with `type === 'date'`; other field types omit it.\n\n**Errors:** `404` (module not enabled)."],

            ['method' => 'POST', 'uri' => 'api/v1/professionals/apply',
                'description' => "## Apply to become a professional\n\nAuthenticated user submits an application to be listed as a professional. Creates a `Professional` record with `status = pending`.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `professionals`.\n\n**Body:** `professional_category_id` *(required integer)*, `full_name` *(required)*, `email` *(required)*, `phone` *(optional)*, `license_number` *(required)*, `address`/`city`/`district` *(optional free-text)*, `province_id` *(required)* + `district_id` *(required)* + `local_level_id` *(optional)* (FK location triple — district must belong to province, local level to district), `custom_fields` *(object — keys must match the category's field definitions)*.\n\n**Directory images (public):**\n- `photo_file_id` *(optional integer)* — id of a PUBLIC File in collection `professional_photo` (1:1). Upload first via `POST /api/v1/files` (`collection=professional_photo`).\n- `cover_file_id` *(optional integer)* — id of a PUBLIC File in collection `professional_cover` (16:9). Upload first via `POST /api/v1/files` (`collection=professional_cover`).\n- **Auto-fill:** when `photo_file_id` is omitted and the applicant already has a profile photo (member photo takes precedence, else the user-level photo), its bytes are COPIED into a new PUBLIC `professional_photo` File and linked. Likewise `cover_file_id` is auto-filled from the user's profile banner. The copies are independent — the private source files are never linked or exposed.\n\n**Response (201):** `{ data: ProfessionalResource }` — includes `photo_url` + `cover_url` (public URLs, or `null`), `custom_fields` (public-visible field values), and `custom_fields_bs` (`{ fieldKey: {y,m,d} }` map of BS date siblings for public date fields where a BS date was stored).\n\n**Errors:** `401`, `409` (user already has a professional record — use PATCH `/me` instead), `422` (validation, incl. an invalid/non-public/wrong-collection `photo_file_id`/`cover_file_id`)."],

            ['method' => 'GET', 'uri' => 'api/v1/professionals/me',
                'description' => "## My professional record\n\nReturns the authenticated user's professional record in any status (`pending`, `approved`, `rejected`).\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `professionals`.\n\n**Response:** `{ data: ProfessionalResource }`. Includes `custom_fields` (AD canonical values) and `custom_fields_bs` (`{ fieldKey: {y,m,d} }` for date fields where a BS date was stored; empty object when none). Also includes `rejection_reason` and `approved_at`.\n\n**Errors:** `401`, `404` (no record — user has not applied yet)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/professionals/me',
                'description' => "## Edit my professional record\n\nUpdates the authenticated user's own professional record. Allowed only while status is `pending` or `rejected`; after `approved`, edits must go through admin.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `professionals`.\n\n**Body:** any subset of `full_name`, `email`, `phone`, `license_number`, `address`, `city`, `district`, location FKs (`province_id`/`district_id`/`local_level_id`), `custom_fields`. Rejected records flip back to `pending` on edit.\n\n**Directory images (public):** `photo_file_id` (collection `professional_photo`, 1:1) and `cover_file_id` (collection `professional_cover`, 16:9). Upload via `POST /api/v1/files` first. Omitting a key leaves the stored image untouched; **no auto-fill on patch** (auto-fill is apply-only).\n\n**Response:** `{ data: ProfessionalResource }` — includes `photo_url` + `cover_url`, `custom_fields` (public-visible field values), and `custom_fields_bs` (`{ fieldKey: {y,m,d} }` map of BS date siblings for public date fields where a BS date was stored).\n\n**Errors:** `401`, `403` (status is `approved`), `404` (no record), `422` (incl. invalid/non-public/wrong-collection image file id)."],

            // === Activities (module-gated: activities) ===
            ['method' => 'GET', 'uri' => 'api/v1/activity-categories',
                'description' => "## List activity categories\n\nActive categories for the Our Works filter UI. No auth. Module-gated: `activities`.\n\n**Query:** `lang` (en|ne, default app locale) — localize the `name`/`description` field.\n\n**Response:** `{ data: { items: [{ id, slug, name, name_en, name_ne, description, description_en, description_ne }] }, meta: {}, error: null }`."],

            ['method' => 'GET', 'uri' => 'api/v1/activities',
                'description' => "## List published activities\n\nPublic list of published activities, ordered by event_date desc then sort_order. No auth. Module-gated: `activities`. Cursor-paginated (15 per page).\n\n**Query:** `category` (category slug to filter), `lang` (en|ne, default app locale).\n\n**Response:** `{ data: { items: [Activity] }, meta: { cursors: { next, prev } }, error: null }`.\n\nEach Activity: `{ id, slug, title, title_en, title_ne, description, event_date (ISO), category { id, slug, name, ... }, images [{ file_id, url, caption }] banner-first, tags [{ member_id, name }] }`.\n\n**Errors:** 404 (module disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/activities/{slug}',
                'description' => "## Show an activity\n\nOne published activity with its category, images and tags. No auth. Module-gated: `activities`.\n\n**Path:** `slug` — activity slug string.\n\n**Query:** `lang` (en|ne, default app locale).\n\n**Response:** `{ data: Activity, meta: {}, error: null }` — same Activity shape as the list endpoint.\n\n**Errors:** 404 (not found / not published / module disabled)."],

            // === Saving Schemes (module-gated: saving_schemes) ===
            ['method' => 'GET', 'uri' => 'api/v1/saving-schemes',
                'description' => "## List saving schemes\n\nPublic list of published, active saving schemes. No auth. Module-gated: `saving_schemes`.\n\n**Query:** `category` (id), `q` (name search en/ne), `limit` (1–50, default 20).\n\n**Response:** `{ data: { items: [SavingScheme] }, meta: { next_cursor, prev_cursor }, error: null }`.\n\n**Errors:** 404 (module disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/saving-schemes/{id}',
                'description' => "## Show a saving scheme\n\nOne published+active scheme with its category. No auth. Module-gated: `saving_schemes`.\n\n**Path:** `id` (numeric).\n\n**Response:** `{ data: SavingScheme, meta: {}, error: null }`.\n\n**Errors:** 404 (not found / not public)."],

            ['method' => 'GET', 'uri' => 'api/v1/saving-scheme-categories',
                'description' => "## List scheme categories\n\nActive categories for filter UI. No auth. Module-gated: `saving_schemes`.\n\n**Response:** `{ data: { items: [{ id, name_en, name_ne, description_en, description_ne }] }, meta: {}, error: null }`."],

            // === Central API — org discovery (central domain, no-auth) ===
            ['method' => 'GET', 'uri' => 'api/v1/orgs',
                'description' => "## List organizations (app picker)\n\nPublic, no-auth: returns every `active` tenant for the mobile app's organization picker. Hosted on the central domain; suspended / trial / pending-deletion tenants are omitted. Ordered by name.\n\n**Response:** `{ data: [{ id, name, slug, domain, status, branding }], meta: { count }, error: null }`. `data` is a flat array (not wrapped in `items`); `domain` is the tenant's full primary host; `branding` is the tenant branding object."],

            ['method' => 'GET', 'uri' => 'api/v1/orgs/{slug}',
                'description' => "## Org lookup (tenant resolution)\n\nPublic, no-auth: resolves a single `active` tenant by slug so the mobile app can bootstrap its tenant context. Hosted on the central domain.\n\n**Path:** `{slug}` — tenant slug (e.g. `ncda`).\n\n**Response:** `{ data: { id, name, slug, domain, status, branding }, meta: {}, error: null }`.\n\n**Errors:** `404 ORG_NOT_FOUND` (slug not found or tenant inactive)."],

            // === Platform API (central domain, no-auth) ===
            // NOTE: apis:sync does NOT auto-discover this route — its `api/platform/v1/`
            // prefix falls outside the `api/v1/` discovery filter — so this manual
            // entry is the ONLY way the live `api.platform.v1.tenant-config` route
            // appears in the tester. Keep it.
            ['method' => 'GET', 'uri' => 'api/platform/v1/tenant-config/{slug}',
                'description' => <<<'MD'
## Tenant platform UI config (public)

Public, no-auth: returns the per-tenant mobile-UI platform config used by white-label apps to pick the home renewal-card variant. Hosted on the central domain.

**Path parameters**

| Parameter | Description |
|-----------|-------------|
| `slug` | Tenant slug (e.g. `ncda`). Only `active` tenants resolve; suspended / trial / pending-deletion → `404 TENANT_NOT_FOUND`. |

**Request**

```http
GET https://fewaoms.com/api/platform/v1/tenant-config/ncda
Accept: application/json
```

**Response:** `{ data: { tenant_slug, schema_version, ui: { renewal_card_variant } } }`. Cached publicly (`s-maxage=300, max-age=60`).

**Errors:** `404 TENANT_NOT_FOUND`.
MD,
                'fixtures' => [
                    [
                        'name' => '200 OK',
                        'status' => 200,
                        'body' => [
                            'data' => [
                                'tenant_slug' => 'ncda',
                                'schema_version' => 1,
                                'ui' => ['renewal_card_variant' => 'progress_bar'],
                            ],
                            'meta' => ['request_id' => '01J0000000000000000000XXXX'],
                            'error' => null,
                        ],
                    ],
                ],
            ],

            // === Medicines module ===
            //
            // PUBLIC-VS-AUTH (Wave 3 ruling, 2026-07-17): the catalog BROWSE
            // endpoints are anonymous-allowed, each gated by its spec §7.3
            // visibility flag (`medicines.visible:<flag>` middleware). Behind the
            // previous blanket `auth:sanctum` there were no anonymous visitors, so
            // all six §7.3 settings were unreachable by construction. An
            // authenticated caller is never gated by a flag.
            //
            // The three paths the SHIPPED v1 app calls — `medicines` (list),
            // `medicines/{slug}`, `medicines/search` — keep `auth:sanctum`
            // unchanged and are NOT widened.
            ['method' => 'GET', 'uri' => 'api/v1/medicines/meta',
                'description' => "## Medicines meta\n\nLookups for medicines filter UIs. Cached 5 min (tenant-scoped, key `medicines:meta:v3`).\n\n**Response:** `units`, `tiers`, `price_tiers`, `default_price_tiers`, `pregnancy_categories`, `systems`, `therapeutics` (flat, with systemic name), `top_companies`.\n\n`tiers` and `price_tiers` are the SAME list under two keys: `tiers` is canonical (the v2 client reads it and locates the compulsory MRP tier through it); `price_tiers` is the v1 spelling, kept until that build is retired. Both are the fixed five — stockist, distributor, wholesale, retail, mrp.\n\n`systems` is the full browse tree: `[{ id, name, slug, children: [↻], therapeutics: [{ id, name, slug }] }]` — recursive to any depth, therapeutic classes embedded at each node, so one call serves the whole tree.\n\n`default_price_tiers` is a list of tier KEYS (never ids) the add-brand form pre-selects, from the `medicines.catalog_defaults` setting (§7.5). `mrp` can never be absent from it.\n\n`pregnancy_categories`: `{ id, code, note, sort_order }`. `code` may be the literal string `\"Not Classified\"` — a REAL grade carried by 568 generics, **not** an absence.\n\n`forms` and `pack_sizes` were REMOVED on 2026-07-14: they folded into `units` (a pack size's quantity half now lives on `medicine_prices.qty`).\n\n**Auth:** None — lookups only; it carries no generic, brand, company or supplier row, so no §7.3 flag applies.\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/definitions',
                'description' => "## Medicine glossary\n\nThe DIMS terminology glossary (16 seeded terms), **active terms only**. Not paginated — the client asks for the glossary as a whole; `meta.count` rather than `meta.cursors`.\n\n**Response:** flat `data.items[]`, each `{ id, group, level, name, explanation, example, example_explained, sort_order }`.\n\n`group` is `ladder` | `other_words` | `medical_details`. `level` is 1–5 for `ladder` terms and `null` otherwise; the ladder reads 1→5, everything else by `sort_order`. The client groups — the server returns a flat list, matching the house `data.items` envelope.\n\n**`name` IS NOT UNIQUE and must never be used as a key.** `terminology.json` deliberately defines \"Indication\" twice — once as the hierarchy concept (what a generic treats), once as the medicine's own summary line. Key by `id`.\n\nText fields are bilingual (hybrid-JSON i18n) and collapse to the requested `lang`, falling back to English when Nepali is absent.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `definitions` — anonymous callers get `403 medicines_not_public` when the tenant switches it off.\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/medicines',
                'description' => "## List medicines (brands)\n\nPaginated brands. **Published only** — drafts, pending member submissions and rejected brands never appear. Supports cursor-based pagination.\n\n**Filters (canonical — all take a SLUG, never a database id):** `q` (name substring), `company`, `generic`, `unit`, `therapeutic`, `cursor`.\n\n`therapeutic` matches **any** of the generic's therapeutic classes, not just the primary one. `unit` is matched against the brand's price rows (it absorbed the retired `form` dimension on 2026-07-14). An unknown slug returns an **empty** item list (it never falls back to \"all rows\").\n\n**Deprecated:** `company_id`, `generic_id`, `unit_id`, `therapeutic_id` — numeric-id aliases, still accepted for the mobile build already in production. When both a slug and its id twin are sent, **the slug wins**. Removed once the slug-sending app has rolled out; do not build against them. `form_id` was REMOVED on 2026-07-14 (folded into `unit`).\n\n**Item:** `{ id, name, slug, strength, mrp: { price_npr, unit_name, qty, price_per_base_unit } | null, company_name, generic_name, status, source, is_active }`.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines"],

            // Wave 3: the PUBLIC brand paths. `medicines` / `medicines/{slug}`
            // below are the v1 spellings of the same two reads and stay behind
            // `auth:sanctum` — the shipped app calls them.
            ['method' => 'GET', 'uri' => 'api/v1/medicines/brands',
                'description' => "## List brands (public)\n\nPaginated brands. **Published only** — drafts, pending member submissions and rejected brands never appear. Cursor-paginated.\n\nThis is the public, §7.3-gated spelling of `GET api/v1/medicines`. The two return an identical payload; the v1 path is retained only for the mobile build already in production and stays behind `auth:sanctum`.\n\n**Filters (canonical — all take a SLUG, never a database id):** `q` (name substring), `company`, `generic`, `unit`, `therapeutic`, `cursor`.\n\n`therapeutic` matches **any** of the generic's therapeutic classes, not just the primary one. `unit` is matched against the brand's price rows. An unknown slug returns an **empty** item list (it never falls back to \"all rows\").\n\n**Deprecated:** `company_id`, `generic_id`, `unit_id`, `therapeutic_id` — numeric-id aliases, still accepted. When both a slug and its id twin are sent, **the slug wins**.\n\n**Item:** `{ id, name, slug, strength, mrp: { price_npr, unit_name, qty, price_per_base_unit } | null, company_name, generic_name, status, source, is_active }`. `price_npr` is a **string** (Laravel casts `decimal` to string) — parse from string OR number.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `brands` — anonymous callers get `403 medicines_not_public` when off.\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/brands/{slug}',
                'description' => "## Brand detail (public)\n\nFull detail for a **published** brand: company, generic (with therapeutic + systemic + indications), and `prices` — one row per tier. The public, §7.3-gated spelling of `GET api/v1/medicines/{slug}`; identical payload.\n\n`prices: [{ id, tier: { id, key, label }, unit: { id, name, slug }, qty, price_npr, price_per_base_unit }]`. A brand's unit and pack quantity are per-TIER facts (a Box is 100 tablets of one brand and 60 of another), which is why they live on each price row rather than on the brand. `price_per_base_unit` is computed server-side (`price_npr / qty`) so web and mobile cannot disagree on rounding; `null` when price or qty is unknown.\n\nDrafts, pending submissions and rejected brands respond `404`.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `brands` — anonymous callers get `403 medicines_not_public` when off.\n**Module:** medicines\n**Errors:** `403` (`medicines_not_public`), `404` brand not found, not published, or inactive."],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/brands/{slug}/suppliers',
                'description' => "## Brand suppliers\n\nThe businesses that stock a **published** brand — one row per medicine claim that is **approved AND currently available**. A pending claim is an unverified assertion; a paused one is withheld by its own supplier. Neither is a public fact.\n\nCursor-paginated; `?page_size=` clamped to 5–50 (default 20).\n\n**Response:** `data.items[]`, plus `data.brand: { id, name, slug }`.\n\n**Item:** `{ id, source, name, category_slug, category_label, location, phone, is_available, own_price_npr, own_price_tier_label, can_message }`. `source` is the business's directory (`ncda_business_listings` | `business_listings`) — id alone is ambiguous across the fork. `own_price_npr` is a **string** or absent. `can_message` is the §7.4 communication-matrix verdict for the CALLER's own business (always `false` for anonymous callers and users with no approved listing).\n\n### Contact redaction (§7.3) — read `meta`, not the rows\nRedaction is **LIST-LEVEL**: `meta.contacts_redacted` (bool) and `meta.contacts_require_login` (bool). When redacted, rows **OMIT** `phone` entirely — there is **no per-row redaction flag**, deliberately: a row's absent phone is then indistinguishable from a business that has none on file, and the meta verdict is what tells the two apart. Do not infer \"hidden\" from an absent phone alone, or you will tell a user to log in for a number that does not exist.\n\n`email` is **never** emitted: neither directory table has an email column.\n\n**Auth:** None (anonymous allowed). An authenticated caller is never redacted.\n**Visibility:** §7.3 `supplier_directory` gates the endpoint (`403 medicines_not_public` when off for anonymous callers); §7.3 `supplier_phone_requires_login` **separately** withholds phone numbers from anonymous callers while leaving the list itself readable.\n**Module:** medicines\n**Errors:** `403` (`medicines_not_public`), `404` brand not found, not published, or inactive."],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/search',
                'description' => "## Autocomplete medicines\n\nPrefix-ranked medicine search. Requires minimum 2 characters. Returns at most 20 results.\n\n**Query:** `q` (required, min 2 chars)\n**Auth:** Bearer (sanctum)\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/{slug}',
                'description' => "## Medicine (brand) detail\n\nFull detail for a **published** brand: company, generic (with therapeutic + systemic + indications), and `prices` — one row per tier.\n\n`form` and `pack_size` were REMOVED on 2026-07-14. A brand's unit and pack quantity are per-TIER facts (a Box is 100 tablets of one brand and 60 of another), so they live on each price row instead: `prices: [{ id, tier: { id, key, label }, unit: { id, name, slug }, qty, price_npr, price_per_base_unit }]`. `price_per_base_unit` is computed server-side (`price_npr / qty`) so web and mobile cannot disagree on rounding; it is `null` when the price or qty is unknown.\n\nDrafts, pending submissions and rejected brands respond `404`.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines\n**Errors:** `404` brand not found, not published, or inactive."],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/generics',
                'description' => "## List generics\n\nPaginated generic medicines. Supports cursor-based pagination.\n\n**Filters (canonical — all take a SLUG, never a database id):** `q` (name substring), `therapeutic`, `systemic`, `cursor`.\n\nBoth class filters match across **all** of a generic's therapeutic classes (291 of the 1,853 DIMS generics carry more than one), not just the primary one. An unknown slug returns an **empty** item list (it never falls back to \"all rows\").\n\n**Deprecated:** `therapeutic_id`, `systemic_id` — numeric-id aliases, still accepted for the mobile build already in production. When both a slug and its id twin are sent, **the slug wins**. These are removed once the slug-sending app has rolled out; do not build against them.\n\n**Item:** `{ id, name, slug, therapeutic_name, pregnancy_category, brand_count }`.\n\n`pregnancy_category` on the LIST is the **string code or `null` — never a bare integer id**. `null` is correct for the 2 generics whose DIMS `pregnancy_id` names a row that does not exist; the literal `\"Not Classified\"` is a REAL grade carried by 568 generics and must not be rendered as \"no data\". (The DETAIL endpoint returns the nested object instead.)\n\n`brand_count` counts **published** brands only. It is **OMITTED entirely** — not sent as `0` — when §7.3 `brands` withholds brands from the caller: absent means \"not telling you\", `0` would be a false claim that none exist.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `generic_library` — anonymous callers get `403 medicines_not_public` when off.\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/generics/{slug}',
                'description' => "## Generic detail\n\nFull clinical detail for a generic: adult/child/renal doses, side effects, precautions, administration, mode of action, therapeutic + systemic classification, indications grouped by type (indication / contra_indication), and the brands under it (top 10).\n\n`therapeutics[]` is an **array** — a generic may carry up to 5 classes, and 212 carry zero. The scalar `therapeutic` keeps its exact legacy shape alongside it (sourced from the primary pivot row).\n\n`pregnancy_category` here is the nested object `{ id, code, note }` or `null` (unlike the LIST, which sends the string code). Contra-indications are **prose only** (`contra_indication_text`) — DIMS ships no structured contra-indication list.\n\n**Brands appear under BOTH `brands[]` (canonical) and `medicines[]` (deprecated).** They are the same rows. `medicines[]` is retained because the v1 build in production reads only that key and is not retired until Wave 5; it is removed then, with the app. Both are `[]` when §7.3 `brands` withholds brands from the caller — enforced at serialisation, not in the view.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `generic_library` gates the page; §7.3 `brands` separately gates the brand sub-list within it.\n**Module:** medicines\n**Errors:** `403` (`medicines_not_public`), `404` generic not found."],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/companies',
                'description' => "## List companies\n\nPaginated pharmaceutical companies (active only).\n\n**Filters:** `q` (name substring), `country` (ISO 2-letter, uppercased), `cursor`.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `companies` — anonymous callers get `403 medicines_not_public` when off.\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/medicines/companies/{slug}',
                'description' => "## Company detail\n\nCompany detail including `medicine_count` and up to 10 linked published medicines.\n\n**Auth:** None (anonymous allowed).\n**Visibility:** §7.3 `companies` — anonymous callers get `403 medicines_not_public` when off.\n**Module:** medicines\n**Errors:** `403` (`medicines_not_public`), `404` company not found."],

            // === Medicines — contributor surfaces (Wave 4; spec §10 + Appendix B) ===
            ['method' => 'GET', 'uri' => 'api/v1/me/medicines/capabilities',
                'description' => "## My medicine-catalog capabilities\n\nThe resolved §7.1 capability matrix for the CALLER'S BUSINESS. The mobile app calls this first and **hides** the surfaces it may not use.\n\n**Always `200`.** A user with no business listing is the ordinary case (§6.2 — any registered user *may* own a listing; most don't), not an error: the response is every flag `false` and `business: null`. Never `500` for \"this user has no business\".\n\n**Response:** `{ can_submit_medicines, can_claim_medicines, can_claim_company, business: { id, name, category_slug, category_label } | null, moderation: { brands: \"queue\"|\"instant\", claims: \"queue\"|\"instant\" } }`.\n\nCapabilities are resolved through `CapabilityResolver`, which additionally requires the listing to EXIST and be APPROVED, and checks the category against the business's OWN directory source (NCDA runs the `ncda_business_listings` fork).\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines"],

            ['method' => 'GET', 'uri' => 'api/v1/me/medicines/brands',
                'description' => "## My brand submissions\n\nCursor-paginated list of brands contributed by the caller's business, at **every** status (`draft`, `pending`, `published`, `rejected`) — this is the contributor's view, not the public catalog.\n\nA caller with no business listing gets an **empty list**, not an error.\n\n**Query:** `page_size` (clamped to 5–50, default 20), `cursor`.\n\n**Item:** `{ id, name, slug, strength, status, generic: { id, name, slug } | null, company: { id, name, slug, country, business_listing_id } | null, prices: [{ id, tier: { id, key, label }, unit: { id, name, slug }, qty, price_npr, price_per_base_unit }], reject_reason, submitted_at }`.\n\n`price_npr` is a **string** (Laravel casts `decimal` to string); ids are always ints.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines"],

            ['method' => 'POST', 'uri' => 'api/v1/me/medicines/brands',
                'description' => "## Submit a brand\n\nContributes a new brand to the catalog. Gated on the §7.1 capability matrix (`submit_medicines`) via `CapabilityResolver` — the caller's business must own an **approved** listing whose trade role holds the capability.\n\nWhether the brand publishes instantly or queues for moderation comes from the §7.2 policy (`medicines.moderation.brand_submissions`) — see `moderation.brands` on the capabilities endpoint. Status is `published` or `pending` accordingly.\n\n**Body:** `name` *(req)*, `strength` *(req)*, `company_id` *(req)*, `generic_id` *(req unless the `require_generic_on_submission` setting is off)*, `description` *(opt)*, `prices[]` *(req)* — each `{ tier_id | tier, unit_id, qty, price_npr }`.\n\n**An MRP price row is compulsory** (§5.3): a submission with no `mrp` tier row carrying a non-null `price_npr` is rejected `422` on `prices`.\n\n**Response (201):** the created brand, same shape as the list item.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines\n**Errors:** `403 CAPABILITY_DENIED` (no approved listing, or role may not submit), `422` (bad payload, missing MRP, duplicate tier)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/me/medicines/brands/{id}',
                'description' => "## Edit my brand\n\nFull-replace edit (the client resends the whole draft, not a sparse patch). Ownership is enforced in the service on the (business_listing_id, business_source) **pair**, and the capability gate is re-evaluated on every edit — a role whose `submit_medicines` an admin has since revoked cannot keep editing its back-catalogue.\n\nA `pending`/`rejected` brand **re-enters the queue** (or auto-approves per §7.2). A `published` brand's edit **stays live** and is audit-logged, so a price correction does not pull the product off the shelf.\n\n**Body:** identical to `POST me/medicines/brands`.\n\n**Errors:** `403 CAPABILITY_DENIED` — returned identically for \"not your brand\", \"your role may not submit\" and **\"no such brand\"**. This is deliberate: distinguishing them would make the status code an oracle for enumerating other businesses' unpublished submissions. `422` on a bad payload.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines"],

            ['method' => 'POST', 'uri' => 'api/v1/me/medicines/company-claims',
                'description' => "## Claim a company (identity)\n\nThe **identity** claim (§6.3): \"this business IS Magnus Pharma\". Distinct verb and distinct table from `me/medicines/claims` (supply). On approval the admin links `companies.business_listing_id` and the business gains the right to add/edit brands under that company.\n\n**Always queued** (§7.2) — there is no auto-approve path, whatever the settings say, because the claim grants brand-editing rights over a whole company. Status is always `pending` on this path.\n\n**Body:** `company_id` *(req)*.\n\n**Response (201):** `{ id, company: { id, name, slug }, status, reject_reason, submitted_at }`.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines\n**Errors:** `403 CAPABILITY_DENIED` (role may not claim companies / no approved listing), `409 COMPANY_ALREADY_CLAIMED` (another business owns this company's identity), `409 BUSINESS_ALREADY_REPRESENTS_COMPANY` (your business already is another company), `404` (no such company)."],

            ['method' => 'GET', 'uri' => 'api/v1/me/medicines/claims',
                'description' => "## My medicine claims\n\nCursor-paginated **supply** claims (§6.3): the brands the caller's business has declared it sells. A caller with no business listing gets an empty list.\n\n**Query:** `page_size` (clamped 5–50, default 20), `cursor`.\n\n**Item:** `{ id, medicine: { id, name, slug, strength, company_name, generic_name } | null, status, is_available, own_price_npr, own_price_tier: { id, key, label } | null, reject_reason, submitted_at }`.\n\n`status` is `pending|approved|rejected|revoked` — note brands use `published` where claims use `approved`. `is_available` is a real JSON boolean; `own_price_npr` is a string or null.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines"],

            ['method' => 'POST', 'uri' => 'api/v1/me/medicines/claims',
                'description' => "## Claim a medicine (supply)\n\nDeclares \"my business sells this brand\". Gated on `claim_medicines` (§7.1). Auto-approves or queues **per business category** (§7.2) — see `moderation.claims` on the capabilities endpoint.\n\nOnly a **published** brand is claimable: `medicine_id` naming a draft, pending or rejected brand responds `422`, because a claim is a public supplier record and would otherwise leak the existence of a rival's unpublished submission.\n\nRe-claiming after a rejection or an unclaim **updates the same row** — the unique index is on the (medicine, business, source) triple, which also makes the endpoint idempotent under a double-tap.\n\n**Body:** `medicine_id` *(req)*, `is_available` *(opt, bool, default true)*, `own_price_npr` *(opt, numeric ≥ 0)*, `own_price_tier_id` *(opt)*.\n\n**Response (201):** the claim, same shape as the list item.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines\n**Errors:** `403 CAPABILITY_DENIED`, `422` (unknown/unpublished medicine, bad payload)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/me/medicines/claims/{claim}',
                'description' => "## Update my claim\n\nSparse patch of price / availability. Ownership is `MedicineClaimPolicy`, which resolves the owning business **live** through the source adapter rather than trusting `medicine_claims.user_id` (a submitter snapshot) — so a listing that changes hands takes its claims with it.\n\nAn **approved** claim stays approved: toggling \"out of stock\" or nudging a price must not knock a live supplier back into the moderation queue — the supply relationship is what was approved, not the number. A pending/rejected claim re-enters the queue (or auto-approves).\n\n**Body (all optional; omitted keys are left untouched):** `is_available`, `own_price_npr`, `own_price_tier_id`.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines\n**Errors:** `403 PERMISSION_DENIED` (not your claim), `403 CAPABILITY_DENIED` (role lost `claim_medicines`), `404`, `422`."],

            ['method' => 'DELETE', 'uri' => 'api/v1/me/medicines/claims/{claim}',
                'description' => "## Unclaim a medicine\n\n\"I no longer sell this.\" **Hard-deletes** the claim row rather than parking it in a terminal state, so the (medicine, business) unique index stays free for a future re-claim. The audit row survives the delete.\n\n**Response (200):** `{ id, deleted: true }` — a JSON **object**, deliberately not `204`/`data: null`: the mobile client parses the envelope's `data` as a map even though it ignores the body, so an empty response would surface a successful unclaim as a failure.\n\n**Auth:** Bearer (sanctum)\n**Module:** medicines\n**Errors:** `403 PERMISSION_DENIED` (not your claim), `404`."],

            // === Site ticker (Track B2 — marquee) ===
            ['method' => 'GET', 'uri' => 'api/v1/site/ticker',
                'description' => "## News/Notices marquee ticker\n\nReturns the merged latest published News and Notices for the auto-scrolling marquee strip — up to 10 news + 10 notices, sorted by `published_at` desc.\n\n**Auth:** None (public endpoint, no module gate).\n**Query:** `?lang=en|ne` — controls the localized title field in each item.\n\n**Response:** `{ data: { items: [ { type, title, url, published_at } ] } }`\n\nEach item shape:\n- `type` — `\"news\"` or `\"notice\"`\n- `title` — localized headline string\n- `url` — absolute URL to the detail page\n- `published_at` — ISO-8601 timestamp"],

            // === Member types (public, always-on — no module gate) ===
            ['method' => 'GET', 'uri' => 'api/v1/member-types',
                'description' => "## List member types\n\nReturns active, public member types ordered by `order_index`. Always-on (no module gate). Covers both `curated` types (admin-maintained showcase rows) and `registration` types (open-for-signup membership tiers).\n\n**Auth:** None.\n**Query:** `?lang=en|ne` — localizes `name`.\n\n**Response:** `data.items: [{ id, slug, name, mode, icon, color_token, order_index, registration_open, member_count }]`, `meta.count`.\n- `mode` — `\"curated\"` or `\"registration\"`.\n- `member_count` — published-entry count for curated types; `null` for registration types.\n\nUse `GET /api/v1/members?membership_type_id=` to list the members of a registration type."],

            ['method' => 'GET', 'uri' => 'api/v1/member-types/home',
                'description' => "## Member-types home feed\n\nCombined feed for the mobile home screen: ordered **curated**, public member-type sections (board → founding → others) each with their published entries nested, so the whole member list loads in ONE call (no per-slug N+1). Types with no published entries are omitted.\n\n**Auth:** None (always-on, no module gate).\n**Query:** `?lang=en|ne` — localizes the section `name` and each entry's `name`/`role`.\n\n**Response:** `data.items: [{ slug, name, name_en, name_ne, icon, color_token, order_index, entries: [...] }]`, `meta.count`. Sections are ordered by `order_index` (board=10, founding=20, others 30+).\n\nEach entry: `{ id, name, role, photo_url, values, order_index }`.\n- `name` / `role` — derived per-locale from the conventional `name_*` / `role_title_*` slugs (founding types have no role → `role` is `null`).\n- `photo_url` — resolved public URL, or `null` when no real photo (the client renders initials from `name`; no baked placeholder).\n- `values` — full public-visible field map (localized), keyed by schema slug.\n\nReplaces the legacy `/board/members` + `/founding-members` endpoints + the home-feed `board_members` block for this feed."],

            ['method' => 'GET', 'uri' => 'api/v1/member-types/{slug}/entries',
                'description' => "## Curated member-type entries\n\nReturns the published entries of a **curated**, public member type. Only schema fields flagged `public_visible` are returned, each localized via `?lang`.\n\n**Auth:** None.\n**Path:** `{slug}` — curated member-type slug.\n**Query:** `?lang=en|ne`.\n\n**Response:** `data.items: [{ id, values, photo_url, order_index }]`, `meta.count`.\n- `values` — object keyed by the public field slugs (localized).\n- `photo_url` — resolved public URL, or `null`.\n\n**Errors:** `404` slug not found, not public, or not a curated type."],

            ['method' => 'GET', 'uri' => 'api/v1/member-types/{slug}/registration-schema',
                'description' => "## Member-type registration schema\n\nReturns the application schema for a **registration** member type — delegates to the membership application schema of its linked membership type.\n\n**Auth:** None.\n**Path:** `{slug}` — registration member-type slug.\n**Query:** `?lang=en|ne`.\n\n**Response:** `data: { fields, document_requirements, settings }` — the dynamic registration fields, required documents, and registration settings for that membership type.\n\n**Errors:** `404` slug not found, not public, or not a registration type."],

            // === Product Listings (module-gated: product_listings) ===
            ['method' => 'GET', 'uri' => 'api/v1/products/categories',
                'description' => "## List product categories\n\nReturns all active product categories ordered by `sort_order` then `id`. Honours the `product_listings.public_enabled` kill-switch — when disabled, returns `404`.\n\n**Module-gated:** `product_listings`. **Auth:** None.\n\n**Response:** `data.items: [{ id, name, name_ne, is_active }]`.\n\n**Errors:** `404` (module not enabled or public discovery disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/products',
                'description' => "## List active product listings\n\nPaginated list of active product listings. Honours the `product_listings.public_enabled` kill-switch — when disabled, returns `404`.\n\n**Module-gated:** `product_listings`.\n\n**Query params:**\n- `search` — substring match against `name`\n- `category_id` — filter by `product_category_id`\n- `business_id` — filter by `business_listing_id`\n- `page_size` *(default 20, range 5–50)*\n\n**Response:** `data.items: [{ id, name, description, price, is_negotiable, is_available, status, category: {id, name}|null, business: {id, name, phone_primary, whatsapp_url}|null, primary_image_url, created_at }]`, `meta: { page, page_size, total, total_pages }`.\n\n**Errors:** `404` (module not enabled or public discovery disabled)."],

            ['method' => 'GET', 'uri' => 'api/v1/products/{product}',
                'description' => "## Show single product listing\n\nReturns one active product listing by numeric id. Includes full image list, business info, and category.\n\n**Module-gated:** `product_listings`. Honours `product_listings.public_enabled` kill-switch.\n\n**Response:** `data.product: { id, name, description, price, is_negotiable, is_available, status, category: {id, name}|null, business: {id, name, phone_primary, whatsapp_url}|null, images: [url...], primary_image_url, created_at }`.\n\n**Errors:** `404` (not found, not active, module not enabled, or public discovery disabled)."],

            // === Owner product listings (auth:sanctum, module-gated: product_listings) ===
            ['method' => 'GET', 'uri' => 'api/v1/me/products',
                'description' => "## List caller's product listings\n\nReturns all product listings belonging to the authenticated user's active business listing.\n\n**Auth:** Bearer token (Sanctum). **Module-gated:** `product_listings`.\n\n**Response:** `data.items: [{ id, name, description, price, is_negotiable, is_available, status, category: {id, name}|null, primary_image_url, created_at }]`.\n\n**Errors:** `403` (no active business listing for this account)."],

            ['method' => 'POST', 'uri' => 'api/v1/me/products',
                'description' => "## Create a product listing\n\nCreates a new product listing for the authenticated user's active business listing. New listings are created with `pending` status pending admin approval.\n\n**Auth:** Bearer token (Sanctum). **Module-gated:** `product_listings`.\n\n**Body (multipart/form-data):** `name` (required, max 160), `description` (nullable, max 5000), `price` (nullable, numeric ≥0), `is_negotiable` (boolean), `is_available` (boolean), `product_category_id` (nullable, integer), `images[]` (array of images, max 6, each ≤5 MB).\n\n**Response:** `data.product: { id, name, description, price, is_negotiable, is_available, status, category, images, primary_image_url, created_at }`.\n\n**Errors:** `403` (no active business listing), `422` (validation)."],

            ['method' => 'PATCH', 'uri' => 'api/v1/me/products/{product}',
                'description' => "## Update a product listing\n\nUpdates an existing product listing owned by the authenticated user's active business listing.\n\n**Auth:** Bearer token (Sanctum). **Module-gated:** `product_listings`.\n\n**Path:** `{product}` — numeric product listing id.\n\n**Body (multipart/form-data):** All fields optional — `name` (max 160), `description` (nullable), `price` (nullable, numeric ≥0), `is_negotiable` (boolean), `is_available` (boolean), `product_category_id` (nullable, integer), `images[]` (replaces existing images, max 6).\n\n**Response:** `data.product: { id, name, ... }` — updated product.\n\n**Errors:** `403` (no active business listing or product belongs to a different business), `404` (product not found), `422` (validation)."],

            ['method' => 'DELETE', 'uri' => 'api/v1/me/products/{product}',
                'description' => "## Delete a product listing\n\nPermanently deletes a product listing and all its images. Only the owner's active business listing may delete its own products.\n\n**Auth:** Bearer token (Sanctum). **Module-gated:** `product_listings`.\n\n**Path:** `{product}` — numeric product listing id.\n\n**Response:** `data.deleted: true`.\n\n**Errors:** `403` (no active business listing or product belongs to a different business), `404` (product not found)."],

            ['method' => 'DELETE', 'uri' => 'api/v1/me/products/{product}/images/{image}',
                'description' => "## Delete a single product image\n\nDeletes one image from a product listing owned by the authenticated user's active business listing. If the deleted image was the primary image, the next remaining image (ordered by `sort_order`, then `id`) is automatically promoted to primary.\n\n**Auth:** Bearer token (Sanctum). **Module-gated:** `product_listings`.\n\n**Path:** `{product}` — numeric product listing id; `{image}` — numeric product image id.\n\n**Response:** `data.deleted: true`.\n\n**Errors:** `403` (no active business listing or product belongs to a different business), `404` (product or image not found, or image does not belong to that product)."],

            // === Product enquiry (auth:sanctum, module-gated: product_listings) ===
            ['method' => 'POST', 'uri' => 'api/v1/products/{product}/enquiry',
                'description' => "## Start a product enquiry DM\n\nBuyer opens (or reuses an existing) direct message chat with the product seller. The first message is auto-seeded with a product-reference body and the `product_listing_id` set.\n\n**Auth:** Bearer token (Sanctum). **Module-gated:** `product_listings`.\n\n**Path:** `{product}` — numeric product listing id (must be active).\n\n**Response:** `data: { chat_id, message_id }`.\n\n**Errors:** `401` (not authenticated), `404` (product not found or not active), `422` (buyer is the seller)."],

            // === Remittance (module-gated: remittance) ===
            ['method' => 'GET', 'uri' => 'api/v1/remittance',
                'description' => "## Remittance providers

Read-only mirror of the public Remittance web page — the admin-managed page header plus the provider card grid the tenant pays out for (IME, Western Union, Prabhu, …). Public, no auth. Module-gated: `remittance` (403 when the module is disabled for an API/JSON request).

Lists every `is_active` provider regardless of `is_example`, ordered by `sort_order` then `id`. Localised via `?lang=en|ne`: each `{base}_{locale}` value falls back to the other locale, else an empty string.

**Query:** `lang` (en|ne, default app locale).

**Response:** `{ data: { page, providers }, meta: {}, error: null }`.

- `page`: `{ title, subtitle, address, description, note }` — all strings, `''` when unset.
- `providers[]`: `{ id (int), name (string), description (string), logo_url (string|null), badge_color (string, default #6B7280), badge_short_name (string), website (string|null), sort_order (int) }`. `logo_url` is an absolute public-disk URL or `null` when no logo is uploaded (the app renders the badge fallback).

**Errors:** 403 (module disabled).", ],

            // === Availability Networks — public map/list (module-gated: availability_networks) ===
            ['method' => 'GET', 'uri' => 'api/v1/availability',
                'description' => '## Availability networks — published index

Public list of every PUBLISHED availability network (e.g. "Rabies Vaccine Availability Network"), with the coverage headline numbers used by the NCDA mobile home rail. Public, no auth. Module-gated: `availability_networks` (403 when the module is disabled for an API/JSON request).

Draft and closed networks are simply absent from the list — this endpoint never 404s on an empty catalogue, it returns `{ "items": [] }`, and the mobile client self-hides its home section on an empty list.

Counts come from `AvailabilityMapService` (cached 5 minutes per network) and only ever reflect published + moderated submissions.

**Query:** `lang` (en|ne, default app locale).

**Response:** `{ data: { items }, meta: {}, error: null }`.

- `items[]`: `{ slug (string), title (string), description (string|null), banner_url (string|null), districts_covered (int), districts_total (int), providers_available (int) }`.
- `districts_covered` / `districts_total`: active districts with at least one published+available submission, over all active districts.
- `providers_available`: total published+available submissions across every district.
- Ordered alphabetically by English title.

**Errors:** 403 (module disabled).', ],

            ['method' => 'GET', 'uri' => 'api/v1/availability/{network}',
                'description' => "## Availability network map

Public read-only summary for one Availability Networks map (e.g. a 'Rabies vaccine availability' locator) — network header + per-district counts feeding the choropleth/marker map, plus a per-district summary for list headers. Public, no auth. Module-gated: `availability_networks` (403 when the module is disabled for an API/JSON request). Draft/closed networks 404 even when the module is enabled — only `published` networks are exposed.

Counts/summary come from `AvailabilityMapService` and only ever reflect published+moderated submissions (never the moderation queue's pending edits).

**Query:** `lang` (en|ne, default app locale).

**Response:** `{ data: { network, counts, districts }, meta: {}, error: null }`.

- `network`: `{ slug (string), title (string), description (string|null) }`.
- `counts`: object keyed by district code → available-submission count, e.g. `{ \"KATHMANDU\": 3 }`. Only districts with at least one published+available submission appear.
- `districts[]`: `{ code, name_en, name_ne, province_id (int), available_count (int), total_count (int) }` — every district with at least one published submission (available or not).

**Errors:** 403 (module disabled), 404 (network not found or not published).", ],

            ['method' => 'GET', 'uri' => 'api/v1/availability/{network}/districts/{code}',
                'description' => '## Availability network — providers in a district

Drill-down for a single district on the availability map: the published provider list shown when a user taps/clicks a district marker or list row. Public, no auth. Module-gated: `availability_networks` (403 when the module is disabled). Draft/closed networks 404.

Providers are published (moderated) submissions only, ordered available-first then by business name. `{code}` is the district code (e.g. `KATHMANDU`), matched case-insensitively.

**Response:** `{ data: { items }, meta: {}, error: null }`.

- `items[]`: `{ business_name (string), is_available (bool), custom_fields (object), district_name (string) }`.

**Errors:** 403 (module disabled), 404 (network not found or not published).', ],

            // === Price List (module-gated: price_list) ===
            ['method' => 'GET', 'uri' => 'api/v1/prices/categories',
                'description' => '## List price categories

Active price categories for the rate-sheet filter UI. Public, no auth. Module-gated: `price_list`.

**Query:** `only_active` (bool, default true) — when false returns all categories; `lang` (en|ne).

**Response:** `{ data: [{ id, name, name_en, name_ne }], meta: {}, error: null }` — bare array in `data` (NOT data.items).

**Errors:** 403 (module disabled).', ],

            ['method' => 'GET', 'uri' => 'api/v1/prices/items',
                'description' => '## List price items

Cursor-paginated list of active price items with 5-tier prices. Public, no auth. Module-gated: `price_list`. Excludes inactive items and items whose category is inactive.

**Query:** `category_id` (filter by category id), `q` (search name_en/name_ne/brand), `page_size` (1–50, default 12), `cursor` (cursor token), `lang` (en|ne).

**Response:** `{ data: { items: [Item] }, meta: { next_cursor, prev_cursor, page_size }, error: null }`.

Each Item: `{ id, name, name_en, name_ne, brand, pack_size, image_url, category: { id, name, name_en, name_ne }, current_prices: { stockist, distributor, wholesale, retail, mrp }, last_updated (ISO) }`. All 5 price fields are nullable floats (null when not set). `image_url` is the product image URL (string) or `null` when no image is uploaded — no person-initials fallback (this is a product).

`current_prices` is resolved from the per-item `price_item_tiers` rows (active + currently effective; most-recent effective window wins). When an item has no tier value for a band, the legacy flat `price_*` column on the item is used as a fallback; both empty → `null` for that band.

**Errors:** 403 (module disabled).', ],

            // === Availability Networks (module-gated: availability_networks) ===
            ['method' => 'GET', 'uri' => 'api/v1/me/availability',
                'description' => "## List my joinable availability networks\n\nReturns every `published` AvailabilityNetwork the caller is eligible to join — i.e. `BusinessSourceResolver` resolves an approved listing for them on that network's configured `business_source` (mirrors the `/you/availability` Livewire panel). Networks the caller has no approved listing for are silently omitted (not an error).\n\n**Query:** `lang` (en|ne, default app locale) — localizes `title`/`description`/field `label`.\n\n**Response:** `{ data: { items: [{ network: { id, slug, title, description }, fields: [{ key, type, label, required, options }], status: { status, reject_reason, available, custom_fields } }] }, meta: {}, error: null }`.\n\n`status.status` is one of `none` (never submitted), `pending`, `approved`, `rejected`. `status.available`/`status.custom_fields` reflect the caller's current in-flight values — whatever is `pending`, or absent that, the last published values (never a mix of the two); both are `null`/`[]` when `status` is `none`.\n\n**Auth:** Bearer token (`auth:sanctum`). **Module-gated:** `availability_networks`.\n\n**Errors:** `401`, `403` (module disabled)."],

            ['method' => 'POST', 'uri' => 'api/v1/me/availability/{network}',
                'description' => "## Submit / update my availability for a network\n\nWrites the caller's availability answer into the network's PENDING moderation slot (two-version design — never the published `is_available`/`custom_fields` directly; an admin must approve). One row per (network, business), keyed off whichever business the caller owns on that network's `business_source` — a second submission updates the same row rather than creating a duplicate. `{network}` is the network's **slug**.\n\n**Body:** `available` *(required boolean)*, `custom_fields` *(object, keyed by the network's field `key`s)* — validated against the network's own field schema (see `GET /api/v1/me/availability`), same rule-builder as the public form-submission flow (required/type/regex/conditional-field rules per field).\n\n**Response:** `{ data: { submission: { id, network_id, status, available, custom_fields, submitted_at } }, meta: {}, error: null }`. `status` is always `pending` immediately after a successful submit.\n\n**Errors:** `401`, `403 OWNER_NOT_ELIGIBLE` (network not published, or caller has no approved listing on this network's business source), `404` (unknown network slug), `422` (missing/invalid `available` or `custom_fields.*`)."],

            // === Dynamic i18n (mobile-app translation API) ===
            ['method' => 'GET', 'uri' => 'api/v1/i18n',
                'description' => "## Language registry (picker)\n\nActive languages for a language-picker UI, plus the default locale and the current overlay `version`. Public, no auth, no module gate.\n\n**Response:** `{ data: { default_locale, active_locales: [code], version, languages: [{ code, name, native_name, is_default }] }, meta: { count }, error: null }`.\n\nDrawn from the central Language registry; when the registry is unseeded (flag-OFF file-only app) minimal rows are synthesised from the configured supported locales so the picker still works. Sends a strong `ETag`; `If-None-Match` or a matching `?v=<version>` returns `304 Not Modified`.",
                'fixtures' => [[
                    'name' => 'default',
                    'status' => 200,
                    'body' => [
                        'data' => [
                            'default_locale' => 'en',
                            'active_locales' => ['en', 'ne', 'ko'],
                            'version' => 1,
                            'languages' => [
                                ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_default' => true],
                                ['code' => 'ne', 'name' => 'Nepali', 'native_name' => 'नेपाली', 'is_default' => false],
                                ['code' => 'ko', 'name' => 'Korean', 'native_name' => '한국어', 'is_default' => false],
                            ],
                        ],
                        'meta' => ['count' => 3],
                        'error' => null,
                    ],
                ]]],

            ['method' => 'GET', 'uri' => 'api/v1/i18n/{locale}',
                'description' => "## Translation map for a locale\n\nThe tenant's fully-resolved translation map for `{locale}` — the compiled overlay (file ⊕ master ⊕ tenant), i.e. the same values `__()` returns with the `dynamic_i18n` flag ON — as a FLAT `{ \"group.key\": \"value\" }` map. Public, no auth, no module gate.\n\n**Flag behaviour:** the map is served regardless of the `dynamic_i18n` flag. Flag OFF → bundled file values only (apps can adopt the endpoint before the flag flips). Flag ON → DB master/tenant overrides are overlaid. Only PHP-array group files are included; natural-language JSON keys are excluded (P3).\n\n**Fallback:** keys missing in `{locale}` fall back to the default-locale value.\n\n**Response:** `{ data: { locale, default_locale, version, active_locales: [code], translations: { \"group.key\": \"value\" } }, meta: { count, dynamic }, error: null }` + `ETag`.\n\n**Caching:** the strong `ETag` derives from the overlay `version` + tenant scope + locale + flag state. Send `If-None-Match: <etag>` (or `?v=<version>`) → `304 Not Modified` when unchanged. The version bumps whenever a superadmin/tenant edits a string, changing the ETag so apps re-download.\n\n**Errors:** `404 locale_not_supported` (locale absent from the active/supported set per `Settings::supportedLocales()`).",
                'fixtures' => [[
                    'name' => 'default',
                    'status' => 200,
                    'body' => [
                        'data' => [
                            'locale' => 'en',
                            'default_locale' => 'en',
                            'version' => 1,
                            'active_locales' => ['en', 'ne', 'ko'],
                            'translations' => [
                                'common.cancel' => 'Cancel',
                                'common.save' => 'Save',
                            ],
                        ],
                        'meta' => ['count' => 2, 'dynamic' => true],
                        'error' => null,
                    ],
                ]]],

        ];
    }
}
