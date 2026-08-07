# Availability Networks — Phase 2 (Submission + Moderation) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Approved businesses self-report availability (a required boolean + custom fields) for a published Network via a web page + mobile API; submissions land `pending`; admins moderate (approve promotes pending→published; reject with reason); notifications fire on submit/approve/reject; and a business being unlisted unpublishes its availability.

**Architecture:** A greenfield `AvailabilitySubmissionService` owns write + moderation transitions (mirroring `App\Services\BusinessDirectory\ListingService`), with an `AvailabilityAnswerValidator` (mirroring `FormValidationRuleBuilder`) validating owner answers against `AvailabilityNetworkField` definitions. Owner surfaces: a `/you/availability` Livewire page (web) + `/api/v1/me/availability` (sanctum). Admin surface: a per-network moderation queue Livewire under `admin/availability/networks/{network:id}/submissions`. Notifications via `NotificationDispatcher`. A new `BusinessListingUnlisted`/`NcdaBusinessListingUnlisted` event (dispatched from the business-directory unlist paths) drives an auto-discovered listener that unpublishes availability.

**Tech Stack:** Laravel 12, Livewire 3, Sanctum, PHPUnit. Builds on the Phase 0+1 module already on `main`.

**Spec:** `docs/superpowers/specs/2026-07-05-availability-networks-design.md` (§6 submission, §7 moderation, §9 owner modal, §10 API, §12 edge cases).

## Global Constraints

- **Test harness (copy exactly):** extends `Tests\TestCase`; `use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;` + `use RefreshDatabase;`; in `setUp()` `parent::setUp();` then `Event::fake([\Stancl\Tenancy\Events\TenantCreated::class, \Stancl\Tenancy\Events\TenantDeleted::class]);` — BUT when a test asserts a domain event/notification is dispatched, fake only the tenancy events and use `Notification`/`Event` spies scoped to the class under test (do not blanket-fake the events you're asserting). Admin auth: `AdminUser::factory()->create()` + grant `Permission` via `->permissions()->syncWithoutDetaching([$id])` + `session()->start(); $this->actingAs($admin, 'admin')`. Web-user auth: `User::factory()->create()` + `$this->actingAs($user, 'web')`. API auth: `Sanctum::actingAs($user)`.
- **Run tests:** `php artisan test --configuration=phpunit.availability.xml --filter=<Class>` from the worktree. (A bare exit 1 from pre-existing PHPUnit-11 doc-comment deprecations elsewhere is unrelated — confirm your class shows passing.)
- **Permissions:** owner surfaces need no new permission (gated by auth + approved-listing). Admin moderation uses `availability.moderate` (already seeded in Phase 0+1). Mount-guard admin components with `PermissionHelper::adminCan(auth('admin')->user(), 'availability.moderate')`; re-guard every mutating action.
- **Two-version invariant (spec §4.3):** owner submit/edit writes ONLY `pending` (json `{is_available: bool, custom_fields: array}`), sets `status='pending'`, `submitted_at=now()`; NEVER touches published `is_available`/`custom_fields`/`is_published`. **Approve** promotes: `is_available = pending['is_available']`, `custom_fields = pending['custom_fields']`, `pending = null`, `status='approved'`, `is_published=true`, stamp `approved_at/by`. **Reject** keeps `pending` intact, `status='rejected'`, `reject_reason` set, stamp `rejected_at/by`; published cols unchanged.
- **Upsert key:** one submission per `(network_id, business_source, business_id)` — `updateOrCreate` on those three.
- **Owner gate:** only the owner of an `status='active'` listing on the network's `business_source` may submit — resolve via `app(BusinessSourceResolver::class)->for($network->business_source)->forUser($user->id)`; null ⇒ 403/blocked. Snapshot `business_name`/`province_id`/`district_id`/`local_level_id`/`business_id` from the returned `BusinessRef` at submit time.
- **Network must be `status='published'`** to accept submissions (draft/closed ⇒ blocked).
- **API-tester sync (non-negotiable):** every `/api/v1/*` change updates `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit.
- **Audit:** write an `AvailabilityAuditLog` row (inline `create()` inside the same transaction as the state change), `action` ∈ {submit, edit, approve, reject, unpublish}, `actor_type` ∈ {member, admin, system}, `actor_id`, `meta` for reason/context. `timestamps()` is auto-managed — don't set `created_at`.
- **Bilingual + tokens:** en/ne lang parity; admin views use `text-text`/`text-text-muted`/`border-border`/`bg-brand-primary`, sharp edges, no `dark:`. Public/owner pages: controller+Blade+vanilla-JS OR Livewire on `layouts.dashboard` (the `/you/*` area is dashboard-layout Livewire, so Livewire is fine here — it's authenticated, not public).
- **Commit hygiene:** branch-guarded commits on `feature/availability-networks-p2`, explicit staged paths only.

---

## File Structure

- Create `app/Support/Availability/AvailabilityAnswerValidator.php` (rule builder from network fields)
- Create `app/Services/Availability/AvailabilitySubmissionService.php` (submit/update + approve/reject + audit + events)
- Create `app/Events/Availability/AvailabilitySubmitted.php`, `AvailabilityApproved.php`, `AvailabilityRejected.php`
- Create `app/Listeners/NotifyAdminsOnAvailabilitySubmitted.php`, `NotifyOwnerOnAvailabilityApproved.php`, `NotifyOwnerOnAvailabilityRejected.php`
- Modify `app/Models/AvailabilityAuditLog.php` (action + actor_type constants)
- Create `app/Livewire/User/Availability/NetworksPanel.php` + view `resources/views/livewire/user/availability/networks-panel.blade.php`
- Modify `app/Support/Navigation/AdminNavBuilder.php` (portal nav "Availability" entry)
- Modify `routes/tenant-web.php` (user route `/you/availability`; admin route `.../submissions`)
- Create `app/Livewire/Admin/Availability/AvailabilitySubmissionsPage.php` + view
- Create `app/Http/Controllers/Api/V1/Availability/MyAvailabilityController.php` + `App\Http\Requests\Api\V1\Availability\StoreMyAvailabilityRequest` + `App\Http\Resources\Availability\AvailabilityNetworkResource` (+ submission resource)
- Modify `routes/tenant-api.php` (`/api/v1/me/availability`) + `database/seeders/ApiEndpointDescriptionsSeeder.php`
- Create `app/Events/BusinessListingUnlisted.php`, `app/Events/NcdaBusinessListingUnlisted.php`; modify `app/Services/BusinessDirectory/ListingService.php` (+ NCDA service) + `app/Actions/Account/DeactivatePublicDataAction.php` to dispatch them
- Create `app/Listeners/UnpublishAvailabilityOnBusinessUnlisted.php`
- Lang: extend `lang/en/availability.php` + `lang/ne/availability.php`

---

## Task 1: `AvailabilityAnswerValidator` (rules from network fields)

**Files:** Create `app/Support/Availability/AvailabilityAnswerValidator.php`; Test `tests/Feature/Availability/AvailabilityAnswerValidatorTest.php`

**Interfaces:**
- Produces: `AvailabilityAnswerValidator::rules(AvailabilityNetwork $network): array` — returns a Laravel rules array keyed `custom_fields.<key>` (mirroring `FormValidationRuleBuilder` keyed `answers.<key>`), dispatching by `$field->type` over `FieldType`. Required fields → `required`, else `nullable`. Reads `validation_json` (min/max/regex), `options_json` (select/radio/checkbox `In` rule), `conditional_json` (prepend `Rule::excludeIf`). Also `available` (bool) is validated by the caller separately (required boolean).

- [ ] **Step 1: failing test** — assert `rules($network)` for a network with a required `text` field `batch_no` and an optional `select` field `pack` (options a,b) yields `custom_fields.batch_no => [required, string, ...]` and `custom_fields.pack => [nullable, ...In(a,b)]`. Build the network + fields via factories.
- [ ] **Step 2: run → fail** (`--filter=AvailabilityAnswerValidatorTest`).
- [ ] **Step 3: implement** — Study `app/Services/Forms/FormValidationRuleBuilder.php` and mirror its `match($field->type)` dispatch (`scalarRules`, `inRule` via `Rule::in(...)`, `presence`, `appendRegex`/`normalizeRegex`, file/location/checkbox arms) but iterate `$network->fields` and key under `custom_fields.<key>`. Reuse `App\Support\Forms\FieldType` constants. Keep it a pure rules-builder (no persistence). If `FormValidationRuleBuilder` has private helpers you'd duplicate heavily, it is acceptable to copy the small pure helpers (normalizeRegex, presence) with attribution comments — do NOT refactor the form_generator class.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** (`app/Support/Availability/AvailabilityAnswerValidator.php`, test) — `feat(availability): answer validator from network field definitions`.

---

## Task 2: `AvailabilitySubmissionService` — owner submit/update (→ pending)

**Files:** Create `app/Services/Availability/AvailabilitySubmissionService.php`; Create `app/Events/Availability/AvailabilitySubmitted.php`; Test `tests/Feature/Availability/AvailabilitySubmissionServiceTest.php`

**Interfaces:**
- Consumes: `BusinessSourceResolver`, `AvailabilityAnswerValidator`, `AvailabilityAuditLog`.
- Produces:
  - `AvailabilitySubmitted` event: `__construct(public AvailabilitySubmission $submission)` (Dispatchable + SerializesModels).
  - `AvailabilitySubmissionService::submitForOwner(AvailabilityNetwork $network, int $userId, bool $available, array $customFields): AvailabilitySubmission` — guards network published + owner has approved listing (via resolver `forUser`); throws `App\Services\Availability\Exceptions\OwnerNotEligibleException` if not; `updateOrCreate` on `(network_id, business_source, business_id)`, snapshotting business ref fields, writing `pending = ['is_available'=>$available, 'custom_fields'=>$customFields]`, `status='pending'`, `submitted_at=now()`, `user_id=$userId`; leaves published cols untouched; writes an audit row (`action` = submit on first create, edit on update; `actor_type='member'`, `actor_id=$userId`); dispatches `AvailabilitySubmitted`; returns the submission.

- [ ] **Step 1: failing test** — (a) first submit creates a `pending` row (status pending, is_published false, published `is_available` null, `pending` json correct, business snapshot from a seeded `business_listings` active row); (b) second submit UPDATES the same row (no duplicate; unique key holds), audit action `edit`; (c) `AvailabilitySubmitted` dispatched (`Event::fake([AvailabilitySubmitted::class, ...tenancy])`); (d) owner without an active listing → `OwnerNotEligibleException`; (e) draft network → exception. Seed a published network + a `business_listings` active row for the user.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** service + event + `OwnerNotEligibleException`. Wrap the write + audit in `DB::transaction`. Resolve ref: `app(BusinessSourceResolver::class)->for($network->business_source)->forUser($userId)`. Validation of `$customFields` is the CALLER's job (Livewire/API validate via `AvailabilityAnswerValidator::rules()`); the service trusts inputs (same split as `ListingService`/`FormSubmissionService`) but still assembles `custom_fields` over defined field keys only (drop unknown keys), mirroring `FormSubmissionService` lines 44-79.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): submission service submit/update to pending + audit + event`.

---

## Task 3: `AvailabilitySubmissionService` — approve / reject (moderation)

**Files:** Modify `app/Services/Availability/AvailabilitySubmissionService.php`; Create `app/Events/Availability/AvailabilityApproved.php`, `AvailabilityRejected.php`; Test `tests/Feature/Availability/AvailabilityModerationServiceTest.php`

**Interfaces:**
- Produces:
  - `AvailabilityApproved` event `__construct(public AvailabilitySubmission $submission)`; `AvailabilityRejected` `__construct(public AvailabilitySubmission $submission, public string $reason)`.
  - `approve(AvailabilitySubmission $submission, AdminUser $admin): AvailabilitySubmission` — promotes `pending → published` (per the two-version invariant), `status='approved'`, `is_published=true`, `approved_at=now()`, `approved_by=$admin->id`, clears `rejected_*`; audit `approve`/`actor_type='admin'`; dispatch `AvailabilityApproved`.
  - `reject(AvailabilitySubmission $submission, AdminUser $admin, string $reason): AvailabilitySubmission` — `status='rejected'`, `reject_reason=$reason`, `rejected_at=now()`, `rejected_by=$admin->id`; published cols UNCHANGED; `pending` kept; audit `reject` (`meta['reason']`); dispatch `AvailabilityRejected`.

- [ ] **Step 1: failing test** — (a) approve on a pending submission: published `is_available`/`custom_fields` now equal the former `pending`, `pending` null, `is_published` true, status approved; (b) EDIT-after-approve then approve again re-promotes and public stays last-approved while pending (assert an edit sets pending but keeps published until re-approve — cross-check with Task 2's update path); (c) reject sets reason + status, keeps `pending`, published unchanged; (d) events dispatched.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** approve/reject in the service (transaction + audit + event).
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): moderation approve/reject with two-version promote + audit + events`.

---

## Task 4: `AvailabilityAuditLog` constants

**Files:** Modify `app/Models/AvailabilityAuditLog.php`; Test: fold into Task 2/3 (no separate test).

- [ ] **Step 1:** Add `const ACTION_SUBMIT='submit'`, `ACTION_EDIT='edit'`, `ACTION_APPROVE='approve'`, `ACTION_REJECT='reject'`, `ACTION_UNPUBLISH='unpublish'`; `const ACTOR_MEMBER='member'`, `ACTOR_ADMIN='admin'`, `ACTOR_SYSTEM='system'` (mirroring `BusinessDirectoryAuditLog`'s action constants). Update Tasks 2/3 service code to use these constants instead of string literals.
- [ ] **Step 2: run Task 2+3 tests → still pass.**
- [ ] **Step 3: commit** — `refactor(availability): audit action/actor constants` (fold into Task 3's commit if done together).

---

## Task 5: Owner web page — `/you/availability` Livewire panel (list networks + status)

**Files:** Create `app/Livewire/User/Availability/NetworksPanel.php` + view; Modify `routes/tenant-web.php`, `app/Support/Navigation/AdminNavBuilder.php`; extend lang; Test `tests/Feature/User/Availability/NetworksPanelTest.php`

**Interfaces:**
- Produces: Livewire `NetworksPanel` (auth:web) at `/you/availability` (name `user.availability.index`, middleware `['auth:web','module:availability_networks']`, `->layout('layouts.dashboard')`). `render()` lists all `status='published'` networks whose `business_source` matches a directory where the current user has an `status='active'` listing (resolve per network via `BusinessSourceResolver->for($n->business_source)->forUser($user->id)`), each with the user's current submission status (none/pending/approved/rejected + reject_reason). Nav: append an "Availability" item to the portal `$navItems` branch in `AdminNavBuilder` (lines ~497-506), gated by `Settings::isModuleEnabled('availability_networks')` AND the user having any approved listing.

- [ ] **Step 1: failing test** — (a) unauthenticated → redirect/401; (b) with a published network + the user's active `business_listings` row, `render()` shows the network + status "not submitted"; (c) after a pending submission exists, shows "pending"; (d) a network whose source the user has NO approved listing on is NOT listed.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** component + view + route + nav entry + lang. View mirrors a simple dashboard list (tokens). Nav gate reuses `Settings::isModuleEnabled` + resolver.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): owner /you/availability page listing joinable networks + status`.

---

## Task 6: Owner submit/update modal (web)

**Files:** Modify `app/Livewire/User/Availability/NetworksPanel.php` + view; Test `tests/Feature/User/Availability/OwnerSubmitTest.php`

**Interfaces:**
- Consumes: `AvailabilitySubmissionService`, `AvailabilityAnswerValidator`.
- Produces: `NetworksPanel` actions `openForm(int $networkId)` (loads the network's fields + any existing pending/published values into a form buffer), `submit(AvailabilitySubmissionService $svc)` (validates `available` (required boolean) + `custom_fields.*` via `AvailabilityAnswerValidator::rules($network)`, calls `$svc->submitForOwner(...)`, toasts, closes modal). Business identity is read-only (from the resolver ref, shown not edited).

- [ ] **Step 1: failing test** — (a) submit with `available=true` + a required field filled → creates pending submission (assert via DB); (b) missing required custom field → validation error, no write; (c) editing an approved submission creates a new pending while published stays (assert published `is_available` unchanged, `pending` set, status pending); (d) a user without an approved listing on that network cannot submit (guarded — `OwnerNotEligibleException` surfaced as a 403/error).
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** the modal form + actions + validation. Render the network's fields dynamically by `type` (reuse the admin field-render switch pattern from `remittance-entry-form.blade.php` for the input types you support: text/textarea/number/select/radio/checkbox/date/url/phone). `available` is a required toggle. Catch `OwnerNotEligibleException` → toastError + abort.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): owner submit/update availability modal (validated, two-version)`.

---

## Task 7: API `/api/v1/me/availability` (list + submit/update)

**Files:** Create `app/Http/Controllers/Api/V1/Availability/MyAvailabilityController.php`, `App\Http\Requests\Api\V1\Availability\StoreMyAvailabilityRequest`, `App\Http\Resources\Availability\{AvailabilityNetworkResource, MyAvailabilitySubmissionResource}`; Modify `routes/tenant-api.php`, `database/seeders/ApiEndpointDescriptionsSeeder.php`; Test `tests/Feature/Api/V1/Availability/MyAvailabilityApiTest.php`

**Interfaces:**
- Produces (inside the `['auth:sanctum','throttle:60,1']` group, wrapped `Route::middleware('module:availability_networks')`, prefix `v1`):
  - `GET me/availability` → `index`, name `api.v1.me.availability.index` — envelope `data.items[]` = joinable published networks (title/slug/description + the field schema + the user's current submission status/values), locale via `?lang`.
  - `POST me/availability/{network}` → `store`, `.store` — submit/update; `{network}` bound `{network:id}` or `{network:slug}` (use `:slug`, public-style). Body `{ available: bool, custom_fields: {} }` validated by `StoreMyAvailabilityRequest` (which builds rules from `AvailabilityAnswerValidator::rules($network)` + `available` required bool). Calls `AvailabilitySubmissionService::submitForOwner(...)`. 403 (via ApiResponse::error) if `OwnerNotEligibleException`.
- Envelope via `App\Support\Api\ApiResponse::success|error`. Mirror `MyBusinessListingController` shape.

- [ ] **Step 1: failing test** — `Sanctum::actingAs($user)`; seed published network + user's active listing. (a) GET returns envelope with the network + status; (b) POST with valid body creates pending (assert DB + envelope success); (c) POST missing required field → 422 envelope; (d) user without approved listing → 403 envelope. Note the memory: tenant-API tests may 404 locally without tenant context — assert via the controller/service where possible, or use the established tenant-API test pattern in `tests/Feature/Api/V1/...` (check a sibling like `MyBusinessListingApiTest` for how it boots tenant context).
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** controller + request + resources + routes + **ApiEndpointDescriptionsSeeder entries** (one per new route). Run `php artisan apis:sync` mentally — add the seeder block.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): /api/v1/me/availability list + submit (sanctum) + api-tester sync`.

---

## Task 8: Admin moderation queue (Livewire)

**Files:** Create `app/Livewire/Admin/Availability/AvailabilitySubmissionsPage.php` + view; Modify `routes/tenant-web.php` (add `admin.availability.networks.submissions`), `app/Livewire/Admin/Availability/AvailabilityNetworksPage.php` (link "Submissions" per network) + its view; extend lang; Test `tests/Feature/Admin/Availability/AvailabilitySubmissionsPageTest.php`

**Interfaces:**
- Consumes: `AvailabilitySubmissionService::approve/reject`.
- Produces: Livewire `AvailabilitySubmissionsPage` scoped to a network via `mount(AvailabilityNetwork $network)` (guards `availability.moderate`), route `GET admin/availability/networks/{network:id}/submissions` name `admin.availability.networks.submissions`. Lists submissions **pending-first** (order by `status='pending' desc, submitted_at`), each showing business name · district · Available? · custom values, and a published-vs-pending **diff** when `pending` is set. Actions `approve(int $id)`, `reject(int $id)` (captures `reject_reason` via `$this->validate(['rejectReason'=>['required','string','max:500']])`, mirroring `BusinessDirectory\Detail`). Re-guard `availability.moderate` on each action.

- [ ] **Step 1: failing test** — (a) mount requires `availability.moderate` (403 without); (b) approve promotes (assert published values + status via DB + service); (c) reject with reason sets status/reason; (d) reject without reason → validation error.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** component + view (mirror `BusinessDirectory\Index`/`Detail` UX + tokens) + route + the per-network "Submissions" link on the networks list + lang.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): admin moderation queue (approve/reject with reason, diff view)`.

---

## Task 9: Notifications (submit→admins, approve/reject→owner)

**Files:** Create `app/Listeners/NotifyAdminsOnAvailabilitySubmitted.php`, `NotifyOwnerOnAvailabilityApproved.php`, `NotifyOwnerOnAvailabilityRejected.php`; Test `tests/Feature/Availability/AvailabilityNotificationsTest.php`

**Interfaces:**
- Consumes: `AvailabilitySubmitted`/`AvailabilityApproved`/`AvailabilityRejected` events, `NotificationDispatcher`.
- Produces: auto-discovered listeners (typed `handle()`; constructor-inject `NotificationDispatcher`; implement `ShouldQueue` like sibling notification listeners). Submit→admins: dispatch with `audience_filters => ['include_admins' => true]` (mirror `NoticeForm`), `type='availability_submission_pending'`, `link` to `admin/availability/networks/{id}/submissions`. Approve/reject→owner: dispatch to `user_id=$submission->user_id`, `type='availability_approved'`/`'availability_rejected'`, `link='/you/availability'`, `channel_mask = IN_APP|PUSH`; reject appends `Reason: {$reason}` to the body (mirror `SendBusinessListingRejectedNotification`). Bilingual title/body.

- [ ] **Step 1: failing test** — spy `NotificationDispatcher` (bind a mock/spy in the container). (a) firing `AvailabilityApproved` dispatches a notification to the owner with `link=/you/availability` and IN_APP|PUSH; (b) `AvailabilityRejected` includes the reason in the body; (c) `AvailabilitySubmitted` dispatches with `include_admins`. Assert on the payload array passed to `dispatch()`.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** the three listeners (mirror `SendBusinessListing{Approved,Rejected}Notification`).
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): submit/approve/reject notifications`.

---

## Task 10: `BusinessListingUnlisted` events (dispatch from unlist paths)

**Files:** Create `app/Events/BusinessListingUnlisted.php`, `app/Events/NcdaBusinessListingUnlisted.php`; Modify `app/Services/BusinessDirectory/ListingService.php` (+ the NCDA listing service) `unlist()`; Modify `app/Actions/Account/DeactivatePublicDataAction.php`; Test `tests/Feature/BusinessDirectory/UnlistEventTest.php`

**Interfaces:**
- Produces: `BusinessListingUnlisted` `__construct(public BusinessListing $listing)`, `NcdaBusinessListingUnlisted` `__construct(public NcdaBusinessListing $listing)` (Dispatchable + SerializesModels). Dispatched at the end of the unlist transaction in each service, and once per unlisted listing in `DeactivatePublicDataAction`.

- [ ] **Step 1: failing test** — `Event::fake([BusinessListingUnlisted::class])`; call `ListingService::unlist($listing, $admin, $reason)`; assert `BusinessListingUnlisted` dispatched with that listing. (Repeat minimal for NCDA if the NCDA service is easily instantiable; else note it and cover generic.)
- [ ] **Step 2: run → fail** (event doesn't exist / not dispatched).
- [ ] **Step 3: implement** events; add `BusinessListingUnlisted::dispatch($fresh)` after the unlist state-change+audit in `ListingService::unlist()` (and NCDA equivalent), and dispatch per-listing in `DeactivatePublicDataAction`'s unlist loop. **This is a cross-module change to business_directory — keep it minimal (add-only), do not alter existing unlist behavior/notifications.**
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(business-directory): emit BusinessListingUnlisted event for downstream consumers`.

---

## Task 11: `UnpublishAvailabilityOnBusinessUnlisted` listener

**Files:** Create `app/Listeners/UnpublishAvailabilityOnBusinessUnlisted.php`; Test `tests/Feature/Availability/UnpublishOnUnlistTest.php`

**Interfaces:**
- Consumes: `BusinessListingUnlisted`, `NcdaBusinessListingUnlisted`.
- Produces: auto-discovered listener with TWO typed handlers (or one `handle` per event via separate methods — Laravel auto-discovers each typed `handle*`; if only single `handle()` is discovered, make two small listener classes instead). On the event, set `is_published=false` for `availability_submissions` where `business_source = <source-for-this-listing-type> AND business_id = $listing->id`, and write an `unpublish` audit row per affected submission (`actor_type='system'`). Source key: `'business_listings'` for `BusinessListingUnlisted`, `'ncda_business_listings'` for the NCDA event.

- [ ] **Step 1: failing test** — seed a published availability submission for a business, dispatch `BusinessListingUnlisted($listing)` (with `$listing->id == business_id`), assert the submission's `is_published` flips to false and an `unpublish` audit row exists. Also assert a submission for a DIFFERENT business is untouched.
- [ ] **Step 2: run → fail.**
- [ ] **Step 3: implement** listener(s). Prefer two focused listener classes (`UnpublishAvailabilityOnBusinessUnlisted` for generic, `UnpublishAvailabilityOnNcdaBusinessUnlisted` for NCDA) to keep auto-discovery unambiguous, OR one class with two typed handle methods if verified to auto-register both.
- [ ] **Step 4: run → pass.**
- [ ] **Step 5: commit** — `feat(availability): unpublish availability when its business is unlisted`.

---

## Final verification
- [ ] `php artisan test --configuration=phpunit.availability.xml tests/Feature/Availability tests/Feature/Admin/Availability tests/Feature/User/Availability tests/Feature/Api/V1/Availability tests/Feature/BusinessDirectory/UnlistEventTest.php` — all green.
- [ ] Adversarial whole-branch review (opus) before the merge/deploy gate.

## Self-Review (author's check vs spec)
- §6 submission (owner web + API) → Tasks 5,6,7. ✓
- §7 moderation (queue, approve/reject, diff) → Task 8 (+ service Task 3). ✓
- §9 owner modal (boolean + custom fields, business read-only, re-approval) → Tasks 2,3,6. ✓
- §10 public API — owner half (`/me/availability`) → Task 7; PUBLIC read API (`/api/v1/availability/{slug}`) is **Phase 3** (needs aggregation) — not here. ✓
- §12 unpublish-on-unlist → Tasks 10,11. ✓ (Reject path via `AvailabilityRejected` is owner-facing only; business-reject→unpublish is covered by the unlist event since reject applies to never-live listings.)
- Notifications → Task 9. ✓
- Placeholder scan: none. Type consistency: `submitForOwner`/`approve`/`reject` signatures stable across Tasks 2,3,6,7,8; event names stable across 2,3,9; audit constants (Task 4) used in 2,3,11.
- **Deferred (natural phase):** public map/list + aggregation + public API (P3); mobile owner submit + public view (P4); reports (P5).
