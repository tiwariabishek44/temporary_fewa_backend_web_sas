# Account & Data Removal — Design Spec

- **Date:** 2026-06-02
- **Status:** Approved direction (pending spec review)
- **Branches/worktrees:** web `feature/account-data-removal` (`.worktrees/feature-account-data-removal`, off `main` @ ee52285); mobile `feature/account-removal-link` (NCDA, off `main`)
- **Drives:** Google Play "Data deletion" / account-deletion compliance for the NCDA mobile app and the tenant public sites.

## 1. Goal

Let an end-user request **account removal** or **data removal** from a public web page (and via a link in the mobile app), have those requests land in an **admin inbox**, and give admins a **one-click, FK-safe action** to fulfil each request:

- **Account removal** → anonymize the user, **free their phone number** so the same number can register again, and **stop all notifications** to that number.
- **Data removal** → **unlist the user's business listings and hide their other public details**, while keeping the account usable.

Handling model (decided): **record + notify admin → admin actions manually.** No self-service auto-deletion in this phase.

## 2. Existing scaffolding to REUSE (do not duplicate)

A prior session added — but never wired up — account-deletion columns on the tenant `users` table:

- `database/migrations/tenant/2026_04_20_171500_add_account_deletion_columns_to_users_table.php` adds `deletion_requested_at`, `deletion_reason (500)`, `deleted_at` (softDeletes) + index `users_deletion_requested_idx`.
- **No** `ExecuteAccountDeletion` job, route, API, or UI exists; `App\Models\User` does **not** yet apply the `SoftDeletes` trait. (The only live `deletion_requested_at` usage is for **Tenant** deletion — unrelated, finished superadmin feature.)

→ This design **reuses** those three columns for the account-removal action and adds the `SoftDeletes` trait to `User`. No new user-table columns for deletion.

Key facts (cited):
- `users.phone` = `string()->nullable()->unique()` (`2025_10_08_005504_add_registration_fields_to_users_table.php:12`). Nulling it frees the unique index → same number can re-register.
- `users.email` = `unique`. Nulling/tombstoning frees it too.
- Push targets active rows in `device_tokens` (`PushNotifier::tokensForUser`, `app/Services/Notifications/PushNotifier.php:119`). SMS reads `$user->phone` at send time (`app/Services/Notifications/SmsNotifier.php:23`).
- Contact pattern to mirror: `PublicContactController` (`submit()` at :39), `App\Models\ContactMessage`, `contact_messages` table (in `2025_10_12_214300_create_static_pages_tables.php:165`), admin `App\Livewire\Admin\Cms\ContactMessageTable` (perm `cms.contact.messages.view`).
- Permissions seeded in `database/seeders/RolesAndPermissionsSeeder.php` (e.g. `cms.contact.messages.view` ~:60).
- Business listings: `business_listings.status` enum `pending|active|rejected|unlisted`, owner `user_id`, index `(user_id, status)` (`2026_04_30_120000_create_business_listings_table.php` + `2026_05_10_160000_extend_business_listings_for_moderation.php`). Model `App\Models\BusinessListing`.
- Public directory surfaces: `App\Services\PublicSite\MembersDirectory` (board/founders/membership groups), `PublicMembersController`, `PublicAssociatesController`.

## 3. Decisions (from brainstorming)

| Topic | Decision |
|---|---|
| Submit action | Record request + notify admin; admin actions manually. |
| Form structure | **Two separate public pages** (`/account-deletion`, `/data-deletion`), each its own footer link. |
| Form fields | **name (required), phone (required), email (optional), reason (required).** Phone is the match key. |
| Storage | **One** `removal_requests` table with a `type` column; two pages feed it; one admin inbox filters by type. |
| Account removal action | Anonymize + free phone + soft-delete + kill notifications. |
| Data removal action | Unlist user's business listings + hide other public details; **account stays active.** |
| Mobile | **Two tiles** in NCDA Settings → About card, after the Terms tile, each opening its web page via `url_launcher`. |
| Business UI/UX (originally mentioned) | Re-scoped by the user into the data-removal action above; no separate UI task this round. |

## 4. Data model

New tenant migration → `removal_requests`:

| Column | Type | Notes |
|---|---|---|
| `id` | bigint pk | |
| `type` | enum(`account`,`data`) | which page submitted it |
| `name` | string(160) | required |
| `phone` | string(25) | required; match key |
| `email` | string(160) nullable | optional |
| `reason` | text | required |
| `status` | enum(`pending`,`in_progress`,`completed`,`rejected`) default `pending` | |
| `matched_user_id` | bigint nullable | FK-soft (no cascade) to `users.id`; set when admin matches/actions |
| `handled_by` | bigint nullable | admin user id |
| `handled_at` | timestamp nullable | |
| `ip_address` | string(45) nullable | like ContactMessage |
| `submitted_at` | timestamp useCurrent | |
| timestamps | | |

Model `App\Models\RemovalRequest` (mass-assign the form fields; cast enums; `submitted_at`/`handled_at` datetimes). Add `SoftDeletes` trait to `App\Models\User` (columns already exist).

## 5. Public web pages (tenant)

Mirror the Contact controller. Gated by `module:cms_pages` **and** the master AppSetting toggle (below). Routes in `routes/tenant-web.php` near the contact routes:

- `GET /account-deletion` → show form; `POST /account-deletion` → store `type=account`.
- `GET /data-deletion` → show form; `POST /data-deletion` → store `type=data`.

Controllers: `PublicAccountDeletionController`, `PublicDataDeletionController` (or one `PublicRemovalRequestController` with a `$type` param — implementer's call; keep it close to `PublicContactController`). Validation: `name` required ≤160; `phone` required string ≤25; `email` nullable email ≤160; `reason` required ≤2000. Add a honeypot + `throttle` middleware (light abuse protection; Contact lacks it — improve here). On submit → create `RemovalRequest` + dispatch admin notification (see §8) → redirect back with a localized thank-you `status`. Blade views under `resources/views/public/` matching the privacy/terms/contact look; use tenant design tokens.

**Footer:** add two links in `resources/views/components/public/footer.blade.php` bottom bar next to `public.privacy` / `public.terms` (only render when the corresponding toggle is on). i18n keys under `nav.public.*`.

## 6. Account-removal action — `App\Actions\Account\AnonymizeUserAction`

Pure, single-responsibility, **transactional**, TDD'd. `__invoke(User $user, ?string $reason = null): void`:

1. `name → "Account User"`.
2. `phone → null` (frees unique index → re-registration works).
3. `email → null` (frees unique index; or tombstone `deleted+{id}@removed.local` if a NOT NULL constraint surfaces — verify and prefer null).
4. Clear remaining PII: `avatar_url`, `profile_photo_path/file_id`, `profile_banner_path/file_id`, `user_address`, `pan_number_en/ne`, `user_name`, `google_id`.
5. `deletion_requested_at = now()`, `deletion_reason = $reason`.
6. `is_active = false`, `is_member = false`.
7. **Deactivate device tokens**: `DeviceToken::where('user_id',$id)->update(['is_active'=>false])` (or delete).
8. `$user->delete()` (soft-delete; row stays → every `user_id` FK remains valid).

**No hard delete. No cascade.** Everything in one DB transaction.

Defense-in-depth for "no notifications to the number" ([[feedback_permanent_fixes]] philosophy):
- Add `User::canBeNotified(): bool` → `!is_null($this->phone) && $this->is_active && !$this->trashed()`.
- Make `SmsNotifier` / `PushNotifier` / dispatch path **skip** users where `canBeNotified()` is false (belt-and-suspenders; nulled phone + inactive tokens already block delivery, but add the explicit guard so future code can't reintroduce it).

## 7. Data-removal action — `App\Actions\Account\DeactivatePublicDataAction`

`__invoke(User $user): void`, transactional:

1. Unlist all owned business listings: `BusinessListing::where('user_id',$id)->update(['status'=>'unlisted'])`.
2. Hide the user from other public directory surfaces — **DISCOVERY REQUIRED**: implementer must read `MembersDirectory`, `PublicMembersController`, `PublicAssociatesController` and enumerate exactly what makes a user public, then disable it via the least-invasive flag (without cancelling membership). If the mechanism is ambiguous (no clean visibility flag), **stop and ask** before inventing schema.
3. **Account stays active** — no anonymize, no soft-delete, login unaffected.

This action is reversible by design (statuses can be flipped back) — note that for admin UX.

## 8. Admin management

Livewire `App\Livewire\Admin\Cms\RemovalRequestTable`, route `/admin/cms/removal-requests` in `routes/tenant-web.php`, perm `cms.removal-requests.view` (+ `cms.removal-requests.manage` for actions). Mirror `ContactMessageTable` (search, pagination, ordering by `submitted_at desc`). Surface near Contact Messages in the admin nav.

- Columns: `type`, `name`, `phone`, `email`, `reason` (truncated), `status`, `submitted_at`, handled-by/at.
- Filters: by `type` and `status`.
- **Match + action:** resolve the user by `phone` (exact), fallback `email`. Show the matched user inline. Action buttons gated by `.manage`:
  - For `type=account`: **"Anonymize & free number"** → confirm dialog listing exact changes → run `AnonymizeUserAction` → set status `completed`, `matched_user_id`, `handled_by/at`.
  - For `type=data`: **"Deactivate public data"** → confirm → run `DeactivatePublicDataAction` → status `completed` + audit fields.
  - Always available: mark `in_progress`, `rejected` (with optional note), `completed` (manual).
- If no user matches the phone, allow `rejected`/`completed` with a note (don't block).
- Permissions added to `RolesAndPermissionsSeeder` and synced to the superadmin role (+ any content role that holds `cms.contact.messages.*`).

## 9. Configs ("better control") — AppSettings

Via `AppSetting::updateValue(...)` + `Settings::flushCache()`; read via `Settings::get()` ([[reference_settings_api]]):

- `removal_requests_enabled` (bool, default true) — master switch for both public pages + both footer links.
- `account_removal_enabled` (bool, default true) — `/account-deletion` page + footer link.
- `data_removal_enabled` (bool, default true) — `/data-deletion` page + footer link.
- `removal_requests_notify_email` (string, nullable) — extra address to email on new requests (default: org/admin email; also always create an in-app admin Notification).

Add a small admin settings panel (or fold into existing CMS settings) to toggle these. Public routes/footer check the relevant toggle.

## 10. Notifications on new request

Reuse the in-app admin notification path used by other admin alerts (and `removal_requests_notify_email` for email). Keep it low-volume / transient ([[reference_notification_dispatcher_api]]). Do **not** notify the requester (no verified channel; public form).

## 11. Mobile (NCDA Flutter)

In `lib/features/settings/widgets/settings_sections.dart`, **About** card, **after the Terms tile**, add two `_SettingsTile`s:

- "Request account removal" → `url_launcher` → `https://<tenant-public-host>/account-deletion`.
- "Request data removal" → `url_launcher` → `https://<tenant-public-host>/data-deletion`.

Derive the public host from existing app config (the API base host). Add l10n strings (en + ne) mirroring `settingsPrivacy`/`settingsTerms`. Icons: `Icons.delete_outline` / `Icons.privacy_tip_outlined` (pick distinct, on-theme). Verify on the running emulator ([[feedback_emulator_reuse_running_avd]]); build the **production** flavour to test (dev Firebase is broken per [[reference_ncda_icon_splash]]).

## 12. Re-registration correctness (the conflict you raised)

After account removal: phone=null + email=null + soft-deleted row. The unique indexes on `phone`/`email` no longer hold the freed values (nulls don't collide), so a fresh registration with the **same number** succeeds and creates a **new** user row. The old anonymized row persists for FK/audit. **Test this explicitly** (anonymize → re-register same phone → expect success + new id).

## 13. Testing (TDD)

- Feature: `POST /account-deletion` and `/data-deletion` store a `RemovalRequest` (correct type/fields), reject missing required fields, redirect with thank-you. (Tenant-web feature tests may 404 without tenant context — verify via service-level tests + live curl per [[feedback_tenant_api_tests_404_locally]].)
- Unit: `AnonymizeUserAction` → asserts every field change, tokens deactivated, soft-deleted, `canBeNotified()==false`, **same phone re-registers**, all referenced FK rows still resolve.
- Unit: `DeactivatePublicDataAction` → listings unlisted, account still active, login works.
- Admin: `RemovalRequestTable` permission gate; match-by-phone; action transitions status + audit fields.
- No new public API endpoint → **no** `ApiEndpointDescriptionsSeeder` change ([[feedback_api_tester_sync]]).

## 14. Worktrees, deploy, hygiene

- Web work in `.worktrees/feature-account-data-removal` only; **never** touch `web/` base or sibling worktrees; no `dump-autoload` from a worktree ([[feedback_worktree_removal_breaks_autoloader]]).
- Stage explicit paths only; verify branch before commit ([[feedback_parallel_branch_commit_hygiene]], [[feedback_verify_branch_before_commit]]).
- Per-task completion: PR → merge to `main` → ff-sync `production→main` → deploy + verify; **confirm at the merge/deploy gate** ([[feedback_production_main_sync]], [[reference_fewaoms_manual_deploy]]).
- Add the orchestration-protocol pointer + this feature's notes to `web/CLAUDE.md` on this clean branch (not the dirty `production` CLAUDE.md).
- Regenerate tenant schema via `php artisan tenants:dump-schema` after the migration — never hand-edit ([[feedback_tenant_schema_dump_no_hand_edit]]).

## 15. Out of scope (this phase)

- Self-service in-app deletion, email/OTP verification, 30-day grace window, automated `ExecuteAccountDeletion` job (schema is left compatible so this can be layered on later).
- Notifying the requester of status changes.
- Central/marketing-site deletion page (per-tenant pages cover the app-store requirement).

## 16. Open item

§7 step 2 ("other public details"): exact directory-visibility mechanism to be confirmed during implementation discovery; surface to the user if no clean flag exists.
