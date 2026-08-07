# Account & Data Removal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. TDD throughout: write the failing test, see it fail, implement minimally, see it pass, commit.

**Goal:** Let end-users request account or data removal from public web pages (and from the NCDA app), collect those in an admin inbox, and give admins FK-safe one-click actions — anonymize+free-phone+soft-delete for account removal; unlist business listings + hide public details for data removal.

**Architecture:** Mirror the existing Contact-form pattern (public form → tenant model → admin Livewire table). Two public pages feed one `removal_requests` table. Two pure transactional Action classes do the heavy lifting; the admin table invokes them after matching the requester to a `User` by phone. Reuses the orphaned `users.deletion_requested_at/deletion_reason/deleted_at` columns. Mobile adds two Settings tiles that open the web pages.

**Tech Stack:** Laravel 11 (multi-tenant, stancl/tenancy), Livewire 3, Pest tests, Blade + Tailwind (tenant design tokens), Flutter (NCDA app, BLoC, url_launcher).

**Reference spec:** `docs/superpowers/specs/2026-06-02-account-data-removal-design.md`

**Conventions every web task must honor:**
- Tenant admin pages use design tokens (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`), sharp edges, no `dark:` — match app-slider/notes.
- Stage explicit paths only on commit; verify branch `feature/account-data-removal` first.
- Tenant-web feature tests may 404 without tenant context — prefer service/unit tests for logic; for HTTP, follow the existing Contact test setup if one exists, else assert at service level.
- After the migration, regenerate schema with `php artisan tenants:dump-schema` (never hand-edit the dump).
- No new public API endpoint → do NOT touch `ApiEndpointDescriptionsSeeder`.

---

## File Structure

**Web (worktree `.worktrees/feature-account-data-removal`):**
- Create `database/migrations/tenant/2026_06_02_120000_create_removal_requests_table.php` — the inbox table.
- Create `app/Models/RemovalRequest.php` — request model.
- Modify `app/Models/User.php` — add `SoftDeletes` trait + `canBeNotified()` + fillable additions if needed.
- Create `app/Actions/Account/AnonymizeUserAction.php` — account-removal core.
- Create `app/Actions/Account/DeactivatePublicDataAction.php` — data-removal core.
- Modify `app/Services/Notifications/SmsNotifier.php`, `PushNotifier.php` (+ dispatch path) — honor `canBeNotified()`.
- Create `app/Http/Controllers/Web/PublicRemovalRequestController.php` — both public pages (account + data via type).
- Create `app/Http/Requests/Web/RemovalRequestStoreRequest.php` — validation.
- Modify `routes/tenant-web.php` — public routes + admin route.
- Create `resources/views/public/account-deletion.blade.php`, `resources/views/public/data-deletion.blade.php`.
- Modify `resources/views/components/public/footer.blade.php` — two conditional links.
- Create `app/Livewire/Admin/Cms/RemovalRequestTable.php` + `resources/views/livewire/admin/cms/removal-request-table.blade.php`.
- Modify `database/seeders/RolesAndPermissionsSeeder.php` — two permissions.
- Modify admin nav partial (where `cms.contact.messages` link lives) — add inbox link.
- Modify `app/Support/Settings/Settings.php` consumers / create settings panel wiring — 4 AppSettings.
- Add i18n keys: `lang/en/*.php` + `lang/ne/*.php` (nav + page copy).
- Modify `CLAUDE.md` — orchestration-protocol pointer (this branch only).
- Tests under `tests/Feature/...` and `tests/Unit/...`.

**Mobile (worktree NCDA off main):**
- Modify `lib/features/settings/widgets/settings_sections.dart` — two tiles after Terms.
- Add l10n strings in the app's `.arb` files (en + ne).
- Possibly a small helper to resolve the public host from API base config.

---

## WORKSTREAM W — WEB

### Task W1: `removal_requests` table + `RemovalRequest` model + User SoftDeletes

**Files:**
- Create: `database/migrations/tenant/2026_06_02_120000_create_removal_requests_table.php`
- Create: `app/Models/RemovalRequest.php`
- Modify: `app/Models/User.php`
- Test: `tests/Unit/Models/RemovalRequestTest.php`

- [ ] **Step 1: Write failing test** — `tests/Unit/Models/RemovalRequestTest.php`:

```php
<?php
use App\Models\RemovalRequest;

it('creates a removal request with casts and defaults', function () {
    $r = RemovalRequest::create([
        'type' => 'account',
        'name' => 'Ram',
        'phone' => '9800000001',
        'email' => null,
        'reason' => 'No longer use the app',
    ]);

    expect($r->type)->toBe('account')
        ->and($r->status)->toBe('pending')
        ->and($r->submitted_at)->not->toBeNull();
});
```

- [ ] **Step 2: Run it, verify it fails** — `php artisan test --filter=RemovalRequestTest` → FAIL (class/table missing).

- [ ] **Step 3: Migration** (mirror `contact_messages` shape):

```php
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('removal_requests', function (Blueprint $table): void {
            $table->id();
            $table->enum('type', ['account', 'data']);
            $table->string('name', 160);
            $table->string('phone', 25);
            $table->string('email', 160)->nullable();
            $table->text('reason');
            $table->enum('status', ['pending', 'in_progress', 'completed', 'rejected'])->default('pending');
            $table->unsignedBigInteger('matched_user_id')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();
            $table->index(['type', 'status'], 'removal_requests_type_status_idx');
            $table->index('phone', 'removal_requests_phone_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('removal_requests'); }
};
```

- [ ] **Step 4: Model** `app/Models/RemovalRequest.php`:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RemovalRequest extends Model
{
    protected $fillable = [
        'type', 'name', 'phone', 'email', 'reason',
        'status', 'matched_user_id', 'handled_by', 'handled_at',
        'ip_address', 'submitted_at',
    ];

    protected $casts = [
        'handled_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected static function booted(): void
    {
        static::creating(function (RemovalRequest $r): void {
            $r->submitted_at ??= now();
        });
    }

    public function matchedUser() { return $this->belongsTo(User::class, 'matched_user_id'); }
}
```

- [ ] **Step 5: Add SoftDeletes to User** — in `app/Models/User.php`, add `use Illuminate\Database\Eloquent\SoftDeletes;` import and `use SoftDeletes;` in the trait block. (Columns already exist from `2026_04_20_171500_...`.) Add `deletion_requested_at`/`deletion_reason` to `$fillable` if mass-assigned by the action; the action sets them explicitly so fillable is optional — set them explicitly to be safe.

- [ ] **Step 6: Run migration on test DB + run test** — `php artisan test --filter=RemovalRequestTest` → PASS.

- [ ] **Step 7: Commit**

```bash
git add database/migrations/tenant/2026_06_02_120000_create_removal_requests_table.php app/Models/RemovalRequest.php app/Models/User.php tests/Unit/Models/RemovalRequestTest.php
git commit -m "feat(removal): removal_requests table + model + User SoftDeletes"
```

### Task W2: `AnonymizeUserAction` (account-removal core) — TDD

**Files:**
- Create: `app/Actions/Account/AnonymizeUserAction.php`
- Test: `tests/Unit/Actions/AnonymizeUserActionTest.php`

**Behaviour:** transactional. `name→"Account User"`, `phone→null`, `email→null` (verify `users.email` nullability first — if NOT NULL, tombstone `deleted+{id}@removed.local` and note it), clear `avatar_url, profile_photo_path, profile_photo_file_id, profile_banner_path, profile_banner_file_id, user_address, pan_number_en, pan_number_ne, user_name, google_id`, set `deletion_requested_at=now()`, `deletion_reason=$reason`, `is_active=false`, `is_member=false`, deactivate device tokens, then `$user->delete()` (soft). NO hard delete. Confirm exact column names against the users migrations before writing (some PII columns above are from `2025_10_08_005504_add_registration_fields_to_users_table.php` — only clear columns that exist).

- [ ] **Step 1: Write failing tests** — `tests/Unit/Actions/AnonymizeUserActionTest.php`:

```php
<?php
use App\Actions\Account\AnonymizeUserAction;
use App\Models\DeviceToken;
use App\Models\User;

it('anonymizes the user, frees phone, soft-deletes, and stops notifications', function () {
    $user = User::factory()->create(['name' => 'Sita', 'phone' => '9811111111', 'email' => 's@x.com', 'is_active' => true]);
    DeviceToken::create(['user_id' => $user->id, 'token' => 'tok-1', 'is_active' => true]);

    (new AnonymizeUserAction())($user->fresh(), 'left the org');

    $user->refresh();
    expect($user->name)->toBe('Account User')
        ->and($user->phone)->toBeNull()
        ->and($user->email)->toBeNull()
        ->and($user->is_active)->toBeFalse()
        ->and($user->deletion_requested_at)->not->toBeNull()
        ->and($user->deletion_reason)->toBe('left the org')
        ->and($user->trashed())->toBeTrue()
        ->and($user->canBeNotified())->toBeFalse();
    expect(DeviceToken::where('user_id', $user->id)->where('is_active', true)->count())->toBe(0);
});

it('frees the phone number so the same number can register again', function () {
    $user = User::factory()->create(['phone' => '9822222222', 'email' => 'a@b.com']);
    (new AnonymizeUserAction())($user, null);

    // The unique index must no longer hold the freed number.
    $fresh = User::factory()->create(['phone' => '9822222222', 'email' => 'new@b.com']);
    expect($fresh->id)->not->toBe($user->id)
        ->and(User::where('phone', '9822222222')->count())->toBe(1);
});
```

- [ ] **Step 2: Run, verify fail** — `php artisan test --filter=AnonymizeUserActionTest` → FAIL.

- [ ] **Step 3: Implement** `app/Actions/Account/AnonymizeUserAction.php`:

```php
<?php
namespace App\Actions\Account;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AnonymizeUserAction
{
    /**
     * Anonymize a user for account-removal: strip PII, free the phone/email
     * unique keys so they can be reused, stop all notifications, soft-delete.
     * FK-safe: the row is kept (soft-deleted), so every user_id reference stays valid.
     */
    public function __invoke(User $user, ?string $reason = null): void
    {
        DB::transaction(function () use ($user, $reason): void {
            $user->forceFill([
                'name' => 'Account User',
                'phone' => null,
                'email' => null,
                'avatar_url' => null,
                'profile_photo_path' => null,
                'profile_photo_file_id' => null,
                'profile_banner_path' => null,
                'profile_banner_file_id' => null,
                'user_address' => null,
                'pan_number_en' => null,
                'pan_number_ne' => null,
                'user_name' => null,
                'google_id' => null,
                'deletion_requested_at' => now(),
                'deletion_reason' => $reason,
                'is_active' => false,
                'is_member' => false,
            ])->save();

            DeviceToken::where('user_id', $user->id)->update(['is_active' => false]);

            $user->delete(); // soft-delete
        });
    }
}
```

> NOTE: Only include `forceFill` keys for columns that actually exist on `users`. Verify against the migrations; drop any that don't exist. If `email` is NOT NULL, use `'email' => "deleted+{$user->id}@removed.local"` instead of null and adjust the re-registration test to register with a different email (phone is the freed key that matters most).

- [ ] **Step 4: Run, verify pass.** Iterate column names until green.

- [ ] **Step 5: Commit** `git add app/Actions/Account/AnonymizeUserAction.php tests/Unit/Actions/AnonymizeUserActionTest.php && git commit -m "feat(removal): AnonymizeUserAction (free phone, soft-delete, stop notifications)"`

### Task W3: `User::canBeNotified()` + notifier guards

**Files:** Modify `app/Models/User.php`, `app/Services/Notifications/SmsNotifier.php`, `app/Services/Notifications/PushNotifier.php`. Test: `tests/Unit/Notifications/NotifierSkipsAnonymizedUserTest.php`.

- [ ] **Step 1: Failing test** — assert `SmsNotifier`/`PushNotifier` short-circuit (no send, no exception thrown as "delivered") when `$user->canBeNotified()` is false (phone null OR inactive OR trashed). Model the test on the existing notifier tests; if SMS currently throws on null phone, assert it is skipped *before* throwing.

- [ ] **Step 2: Run, fail.**

- [ ] **Step 3: Implement** — add to `User`:

```php
public function canBeNotified(): bool
{
    return ! is_null($this->phone) && (bool) $this->is_active && ! $this->trashed();
}
```

In `SmsNotifier::send()` and `PushNotifier::send()` (and the shared dispatch path / `SendPushNotificationJob` resolution), at the top: `if (! $user->canBeNotified()) { return [...skipped...]; }` matching each method's existing return contract. Keep the change minimal and consistent with current return types.

- [ ] **Step 4: Run, pass.**

- [ ] **Step 5: Commit** `git commit -m "feat(removal): canBeNotified guard so anonymized users get no SMS/push"`

### Task W4: `DeactivatePublicDataAction` (data-removal core) — TDD + discovery

**Files:** Create `app/Actions/Account/DeactivatePublicDataAction.php`. Test: `tests/Unit/Actions/DeactivatePublicDataActionTest.php`.

**DISCOVERY FIRST:** read `app/Models/BusinessListing.php`, `app/Services/PublicSite/MembersDirectory.php`, `app/Http/Controllers/Web/PublicMembersController.php`, `PublicAssociatesController.php`. Determine exactly what makes a user's data public beyond business listings. If there is a clean visibility flag, disable it; **if there is no clean flag (e.g. visibility is derived from membership status), STOP and report to the orchestrator — do not invent schema or cancel memberships.**

- [ ] **Step 1: Failing test:**

```php
<?php
use App\Actions\Account\DeactivatePublicDataAction;
use App\Models\BusinessListing;
use App\Models\User;

it('unlists the users business listings but keeps the account active', function () {
    $user = User::factory()->create(['is_active' => true]);
    $listing = BusinessListing::factory()->create(['user_id' => $user->id, 'status' => 'active']);

    (new DeactivatePublicDataAction())($user);

    expect($listing->refresh()->status)->toBe('unlisted')
        ->and($user->refresh()->is_active)->toBeTrue()
        ->and($user->trashed())->toBeFalse();
});
```

(If no `BusinessListing` factory exists, create a minimal one or build the row via `BusinessListing::create([...])` with required fields.)

- [ ] **Step 2: Run, fail.**

- [ ] **Step 3: Implement:**

```php
<?php
namespace App\Actions\Account;

use App\Models\BusinessListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeactivatePublicDataAction
{
    /** Hide a user's public-facing data (data-removal request). Account stays active. */
    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            BusinessListing::where('user_id', $user->id)
                ->whereIn('status', ['active', 'pending'])
                ->update(['status' => 'unlisted']);

            // Other public-directory visibility — fill in per discovery findings.
            // If discovery found no clean flag, this method stays listings-only
            // and the gap is reported to the orchestrator.
        });
    }
}
```

- [ ] **Step 4: Run, pass.**

- [ ] **Step 5: Commit** `git commit -m "feat(removal): DeactivatePublicDataAction (unlist listings, keep account)"`

### Task W5: Public controllers + routes + validation

**Files:** Create `app/Http/Controllers/Web/PublicRemovalRequestController.php`, `app/Http/Requests/Web/RemovalRequestStoreRequest.php`. Modify `routes/tenant-web.php`. Test: `tests/Feature/Web/RemovalRequestSubmitTest.php` (service-level if tenant-web HTTP 404s locally).

- [ ] **Step 1: Failing test** — submitting valid data to the account page creates a `RemovalRequest{type:account}`; missing `phone` fails validation; missing `name`/`reason` fails. Model on the Contact submit test if present.

- [ ] **Step 2: Run, fail.**

- [ ] **Step 3: FormRequest** `RemovalRequestStoreRequest`:

```php
public function rules(): array {
    return [
        'name'   => ['required', 'string', 'max:160'],
        'phone'  => ['required', 'string', 'max:25'],
        'email'  => ['nullable', 'string', 'email', 'max:160'],
        'reason' => ['required', 'string', 'max:2000'],
        'website' => ['nullable', 'size:0'], // honeypot — must be empty
    ];
}
```

- [ ] **Step 4: Controller** — mirror `PublicContactController`. `show(string $type)` returns the matching blade; `store(RemovalRequestStoreRequest $request, string $type)` creates `RemovalRequest::create([... 'type'=>$type, 'ip_address'=>$request->ip()])` and redirects back with a localized `status`. Reject the honeypot. `$type` constrained to `account|data`.

- [ ] **Step 5: Routes** in `routes/tenant-web.php` inside the `module:cms_pages` group, near contact:

```php
Route::get('/account-deletion', [PublicRemovalRequestController::class, 'show'])->defaults('type', 'account')->name('public.account-deletion');
Route::post('/account-deletion', [PublicRemovalRequestController::class, 'store'])->defaults('type', 'account')->middleware('throttle:6,1')->name('public.account-deletion.submit');
Route::get('/data-deletion', [PublicRemovalRequestController::class, 'show'])->defaults('type', 'data')->name('public.data-deletion');
Route::post('/data-deletion', [PublicRemovalRequestController::class, 'store'])->defaults('type', 'data')->middleware('throttle:6,1')->name('public.data-deletion.submit');
```

Gate visibility additionally on the AppSetting toggles from W7 (controller `abort_unless(Settings::get('account_removal_enabled', true), 404)` etc.).

- [ ] **Step 6: Run, pass. Step 7: Commit** `git commit -m "feat(removal): public account/data deletion pages (controller, routes, validation)"`

### Task W6: Public blade views + footer links + i18n

**Files:** Create `resources/views/public/account-deletion.blade.php`, `resources/views/public/data-deletion.blade.php`. Modify `resources/views/components/public/footer.blade.php`. Add i18n keys.

- [ ] **Step 1:** Build the two views matching `resources/views/public/privacy.blade.php` / `contact` layout and tenant tokens. Each: heading, short explanatory copy (what the request does, response time), the form (name, phone, email optional, reason textarea, hidden honeypot `website`), CSRF, validation-error display, success `@if(session('status'))` banner. Wire to the `*.submit` route. **(A ui-mockup agent provides the visual target; match it.)**

- [ ] **Step 2:** Footer — after the privacy/terms block in the bottom bar, add (each guarded by its toggle):

```blade
@if(\App\Support\Settings\Settings::get('account_removal_enabled', true))
    <span class="text-white/20">|</span>
    <a href="{{ route('public.account-deletion') }}" class="text-xs font-medium text-white/60 hover:text-white">{{ __('nav.public.account_deletion') }}</a>
@endif
@if(\App\Support\Settings\Settings::get('data_removal_enabled', true))
    <span class="text-white/20">|</span>
    <a href="{{ route('public.data-deletion') }}" class="text-xs font-medium text-white/60 hover:text-white">{{ __('nav.public.data_deletion') }}</a>
@endif
```

- [ ] **Step 3:** Add i18n keys to `lang/en` + `lang/ne`: `nav.public.account_deletion`, `nav.public.data_deletion`, and page-copy keys (title/intro/labels/success). Follow existing `nav.public.*` and `cms.contact.*` key style.

- [ ] **Step 4:** Manual render check (browser-preview agent). **Step 5: Commit** `git commit -m "feat(removal): public deletion views + footer links + i18n"`

### Task W7: AppSettings configs

**Files:** wherever module/CMS settings are toggled in admin + reads via `Settings::get()`. Test: `tests/Feature/...` toggle hides route/footer.

- [ ] Define 4 settings keys (defaults): `removal_requests_enabled`=true (master), `account_removal_enabled`=true, `data_removal_enabled`=true, `removal_requests_notify_email`=null. Master toggle short-circuits both pages+links. Surface toggles in the relevant admin settings UI (follow [[reference_settings_api]]: `AppSetting::updateValue` + `Settings::flushCache()`). Write a test: with `account_removal_enabled=false`, GET `/account-deletion` → 404 and footer link absent. Commit `feat(removal): config toggles + notify email`.

### Task W8: Permissions

**Files:** Modify `database/seeders/RolesAndPermissionsSeeder.php`.

- [ ] Add `cms.removal-requests.view` and `cms.removal-requests.manage` (group `content`, display names), sync into superadmin role and any content role holding `cms.contact.messages.*`. Test that a fresh seed creates them. Commit `feat(removal): admin permissions for removal-requests`.

### Task W9: Admin inbox Livewire + actions

**Files:** Create `app/Livewire/Admin/Cms/RemovalRequestTable.php` + `resources/views/livewire/admin/cms/removal-request-table.blade.php`. Modify `routes/tenant-web.php` (admin route) + admin nav partial. Test: `tests/Feature/Admin/RemovalRequestTableTest.php`.

- [ ] **Step 1: Failing tests** — permission gate (`cms.removal-requests.view`); listing + filter by type/status; **match by phone** resolves the right user; account action runs `AnonymizeUserAction` and sets status=completed + `matched_user_id`/`handled_by`/`handled_at`; data action runs `DeactivatePublicDataAction`.

- [ ] **Step 2: Run, fail.**

- [ ] **Step 3: Implement** — mirror `app/Livewire/Admin/Cms/ContactMessageTable.php` (WithPagination, search, `$this->authorize` / permission check at mount). Add: `filterType`, `filterStatus`, computed matched user (`User::withTrashed()->where('phone',$r->phone)->first() ?? ...->where('email',$r->email)->first()`), and methods `anonymize($id)`, `deactivatePublicData($id)`, `setStatus($id,$status)` — each checks `cms.removal-requests.manage`, runs in the action, records audit fields. Use `wire:confirm` with the exact change list.

- [ ] **Step 4: View** — table with columns type/name/phone/email/reason/status/submitted_at + matched-user cell + action buttons (gated). Tenant design tokens, sharp edges, no `dark:`.

- [ ] **Step 5: Route** `/admin/cms/removal-requests` → `RemovalRequestTable` with `admin.permission:cms.removal-requests.view`. **Nav:** add a link next to Contact Messages.

- [ ] **Step 6: Run, pass. Step 7: Commit** `git commit -m "feat(removal): admin inbox with match-by-phone + anonymize/deactivate actions"`

### Task W10: Admin notification on new request

**Files:** controller `store()` + a notification path. Test: asserts an admin in-app Notification (and email when `removal_requests_notify_email` set) is created on submit.

- [ ] Reuse the existing admin-alert path (see how new ContactMessage / other admin events notify, if any). Low-volume/transient ([[reference_notification_dispatcher_api]]). Email to the configured address if present. Do not notify the requester. TDD + commit `feat(removal): notify admins on new removal request`.

### Task W11: Schema dump + CLAUDE.md pointer

- [ ] `php artisan tenants:dump-schema` to regenerate `database/schema/tenant-schema.sql` (never hand-edit). Verify the diff only adds `removal_requests` + the (pre-existing) user columns if not already dumped.
- [ ] Add to `CLAUDE.md` (this branch) the orchestration-protocol pointer (one bullet) + a one-line note that account/data removal lives in `app/Actions/Account/*` + `RemovalRequestTable`.
- [ ] Commit `chore(removal): tenant schema dump + CLAUDE.md notes`.

---

## WORKSTREAM M — MOBILE (NCDA, independent)

### Task M1: Settings tiles → web deletion pages

**Files:** Modify `lib/features/settings/widgets/settings_sections.dart`. Add l10n strings (en + ne `.arb`). Possibly a host-resolver helper.

- [ ] **Step 1:** Determine how the app knows its public web host (inspect the API base-URL config / env). The deletion URLs are `https://<host>/account-deletion` and `/data-deletion`.
- [ ] **Step 2:** In the **About** `_SettingsCard`, immediately **after the Terms `_SettingsTile`** (and its divider), add two tiles:

```dart
const _SettingsDivider(),
_SettingsTile(
  icon: Icons.person_off_outlined,
  title: l10n.settingsRequestAccountRemoval,
  onTap: () => _openUrl(context, '$publicHost/account-deletion'),
),
const _SettingsDivider(),
_SettingsTile(
  icon: Icons.delete_sweep_outlined,
  title: l10n.settingsRequestDataRemoval,
  onTap: () => _openUrl(context, '$publicHost/data-deletion'),
),
```

with a `_openUrl` helper using `url_launcher` (`launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication)`), guarded for failures. Confirm `url_launcher` is already a dependency (it is used elsewhere or add it).

- [ ] **Step 3:** Add l10n keys `settingsRequestAccountRemoval`, `settingsRequestDataRemoval` (en + ne) and run codegen.
- [ ] **Step 4:** Verify on the **running** emulator (reuse the booted AVD; production flavour). Tap each tile → opens the correct URL.
- [ ] **Step 5: Commit** on the NCDA feature branch `feat(settings): account/data removal links after Terms`.

---

## Self-Review (orchestrator)

**Spec coverage:** §4 data→W1; §5 public pages/footer→W5,W6; §6 anonymize→W2; §6 notifications guard→W3; §7 data-removal→W4; §8 admin→W9; §9 configs→W7; §10 notify→W10; §11 mobile→M1; §12 re-registration→W2 test; §13 testing→each task; §14 schema/CLAUDE→W11; §16 open item→W4 discovery-and-stop. All covered.

**Placeholders:** W4 leaves "other public details" intentionally open with an explicit STOP-and-report instruction (a known unknown surfaced to the user, not a vague TODO). All other steps have concrete code/commands.

**Type consistency:** `AnonymizeUserAction.__invoke(User,?string)`, `DeactivatePublicDataAction.__invoke(User)`, `User::canBeNotified():bool`, `RemovalRequest` fillable/casts, settings keys (`removal_requests_enabled`,`account_removal_enabled`,`data_removal_enabled`,`removal_requests_notify_email`), permissions (`cms.removal-requests.view|manage`), route names (`public.account-deletion[.submit]`,`public.data-deletion[.submit]`) — consistent across W5/W6/W7/W9.
