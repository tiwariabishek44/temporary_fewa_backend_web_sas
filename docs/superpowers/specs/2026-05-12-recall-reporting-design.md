# Recall Reporting Module — Design Spec

- **Status:** Approved (brainstorming)
- **Date:** 2026-05-12
- **Author:** tech.fewa@gmail.com (with Claude)
- **Module key:** `recall_reporting`
- **Initial tenant:** NCDA (Nepal Chemists & Druggists Association)
- **Sibling module:** `adr_reporting` (different domain — adverse drug reactions; this spec covers product recalls)
- **Reference form:** [DDA Recall Reporting Record (Google Form)](https://docs.google.com/forms/d/e/1FAIpQLSfm3Ub8BnlyBUIwWWG-wkLlKUfelbpXpVe2CD3P5keiLwQm_w/viewform)

## Goal

Provide a two-way recall workflow inside FewaOMS:

1. NCDA admin broadcasts a **Recall Notice** to pharmacies — title, description, one or more medicine items (medicine name, batch number, mfg/exp date, manufacturer, optional per-item reason), optional attachment of the DDA notice PDF.
2. Pharmacies receive the notice via in-app list + FCM push.
3. Pharmacies submit a **Recall Report** from the mobile app — their stock status (received / sold / stock-in / returned quantities) for the recalled batch.
4. NCDA admin sees aggregated reports per recall (e.g., "Recall #42: 47 of 120 pharmacies reported, 312 units still in stock, 891 sold, 12 returned").
5. Pharmacies may also submit **standalone reports** (a recall they noticed independently); admin can convert these into proper Recall Notices.

## Scope

### In scope (v1)
- New module `recall_reporting` registered in `config/modules.php`, superadmin-installable per tenant via existing `ModuleStateService` flow.
- 3 new tables: `recall_notices`, `recall_items`, `recall_reports`.
- 1 new reusable helper: `App\Support\Visibility\AudienceScope` — per-feature "registered vs members-only" gate, used by recall AND retrofitted onto business directory.
- 2 new `AppSetting` keys for audience scope: `recall.audience_scope`, `business_directory.audience_scope`. Default both to `registered`.
- 5 REST endpoints under `/api/v1/recalls*` and `/api/v1/recall-reports*` (Sanctum-authed).
- Retrofit existing `/api/v1/businesses` + public `BusinessDirectory\Index` Livewire with the same audience gate.
- 4 admin Livewire pages: recalls list, recall create/edit form (with multi-item repeater), recall detail (tabbed: overview / delivery / reports / actions), standalone-reports inbox.
- 1 new Settings tab: **Visibility** (`app/Livewire/Admin/Settings/Visibility.php`) — two toggles, one per feature.
- 4 new permissions: `recall.notices.manage`, `recall.notices.view`, `recall.reports.view`, `setting.visibility.edit`.
- Public web `/recalls` + `/recalls/{id}` read-only display, gated by module + audience scope.
- Reuse of existing Notification + DeviceToken (FCM push) infrastructure via `NotificationDispatcher`.
- API tester sync (`ApiEndpointDescriptionsSeeder` updated in same commit per project rule).

### Out of scope (v1)
- Flutter mobile integration — backend-only; Flutter feature module to be specced separately as a follow-up.
- Submitting recall reports from the web UI (mobile-only intake).
- Editing recall items after publish (immutable; correct via withdraw + republish).
- Scheduled publishing (publish-now only).
- Bilingual recall items (medicine_name, batch_number, manufacturer_name stay English-only; only `title_*` and `description_*` are bilingual).
- Bulk CSV export of reports (deferred until usage demands it).
- DDA API integration / e-notification to regulator.
- Follow-up "recall amended" notifications (use withdraw + new recall instead).
- Per-pharmacy reminder / nag flow for outstanding reports.

## Locked decisions (from brainstorming Q&A)

| # | Decision |
|---|---|
| Q1 | Recall reports MAY be linked to a notice OR standalone. `recall_reports.recall_notice_id` and `recall_reports.recall_item_id` are both nullable; validation requires them to be either **both NULL** (standalone) or **both set** (linked to a specific item) — no partial-link state. Mobile UI has two flows. |
| Q2 | Audience scope (registered vs members-only) lives in **global Settings**, not per-notice. One toggle in Settings → Visibility, snapshotted onto each recall at publish time. |
| Q3 | Same toggle pattern applies to **business listings** in this same feature branch. Two independent Settings keys, identical UX, one shared `AudienceScope` helper class. |
| Q4 | Architecture: new `recall_*` tables (Approach 2). Dispatch reuses existing `NotificationDispatcher` via polymorphic `Notification.subject` → `RecallNotice`. No paired `Notice` row. |
| Q5 | Module is NCDA-only at launch. Use the existing module registry pattern (`config/modules.php` + `tenant_module` + `CheckModuleEnabled` middleware) — NOT a custom app_settings flag. Default `default_install: false`. |
| Q6 | `title_*` and `description_*` are bilingual (en/ne) per project convention. Item fields (medicine_name, batch_number, manufacturer_name) are English-only — pharma identifiers, language-agnostic. |
| Q7 | Audience scope is snapshotted into `recall_notices.audience_scope_at_publish` at publish time. Subsequent Settings changes do NOT retroactively revoke visibility for already-published recalls. |
| Q8 | Linked report submissions: server copies `product_name` and `batch_number` FROM `recall_items` (ignoring client-supplied values) to keep historical reports immutable against later item edits. |
| Q9 | Standalone reports inbox has a "Convert to recall notice" action that prefills the recall form; on publish, the converted report is back-linked. |
| Q10 | Withdraw flow: status=`withdrawn`, fires follow-up dispatch with channel_mask = IN_APP only (no second push). Existing reports stay attached. New reports against withdrawn recalls → 422. |

## Architecture overview

### File layout

```
app/Models/
├── RecallNotice.php
├── RecallItem.php
└── RecallReport.php

app/Http/Controllers/Api/V1/Recall/
├── RecallNoticeController.php
└── RecallReportController.php

app/Http/Requests/Api/V1/Recall/
└── SubmitRecallReportRequest.php

app/Http/Resources/Api/V1/Recall/
├── RecallNoticeResource.php
├── RecallItemResource.php
└── RecallReportResource.php

app/Livewire/Admin/Recall/
├── Index.php                       # /admin/recalls
├── Form.php                        # /admin/recalls/{create,edit}
├── Detail.php                      # /admin/recalls/{id}  (tabbed)
└── ReportsInbox.php                # /admin/recall-reports (standalone-only)

app/Livewire/Public/Recalls/
├── Index.php                       # /recalls
└── Show.php                        # /recalls/{id}

app/Livewire/Admin/Settings/
└── Visibility.php                  # new tab

app/Support/Visibility/
└── AudienceScope.php               # reusable helper

app/Services/Recalls/
└── RecallPublishService.php        # encapsulates the publish transaction + dispatch

database/migrations/tenant/
├── 2026_05_12_xxxxxx_create_recall_notices_table.php
├── 2026_05_12_xxxxxx_create_recall_items_table.php
├── 2026_05_12_xxxxxx_create_recall_reports_table.php
└── 2026_05_12_xxxxxx_seed_visibility_settings.php

resources/views/livewire/
├── admin/recall/{index,form,detail,reports-inbox}.blade.php
├── admin/settings/visibility.blade.php
└── public/recalls/{index,show}.blade.php
```

### Data model

#### `recall_notices`
| column | type | notes |
|---|---|---|
| id | bigInteger PK | |
| title_en | string(255) | required |
| title_ne | string(255) | required |
| description_en | text | nullable |
| description_ne | text | nullable |
| reason_en | string(500) | nullable, notice-level reason |
| reason_ne | string(500) | nullable |
| status | enum('draft','published','withdrawn') | default 'draft', indexed |
| audience_scope_at_publish | enum('registered','members_only') | nullable until publish |
| attachment_file_id | bigInteger nullable | FK to existing `files` table (private files) |
| published_at | timestamp | nullable, indexed |
| withdrawn_at | timestamp | nullable |
| withdrawn_reason | string(500) | nullable |
| created_by_admin_id | bigInteger | FK to `admin_users` |
| timestamps | | |

Indexes: `(status, published_at)`, `(created_by_admin_id)`.

#### `recall_items`
| column | type | notes |
|---|---|---|
| id | bigInteger PK | |
| recall_notice_id | bigInteger | FK, ON DELETE CASCADE |
| medicine_name | string(255) | required |
| batch_number | string(100) | required, indexed |
| mfg_date | date | required |
| exp_date | date | required |
| manufacturer_name | string(255) | required |
| item_reason | string(500) | nullable (per-item override of notice-level reason) |
| order_index | smallInteger unsigned | for display ordering |
| timestamps | | |

Indexes: `(recall_notice_id, order_index)`, `(batch_number)` for cross-recall lookup.

#### `recall_reports`
| column | type | notes |
|---|---|---|
| id | bigInteger PK | |
| recall_notice_id | bigInteger | nullable FK, ON DELETE SET NULL |
| recall_item_id | bigInteger | nullable FK, ON DELETE SET NULL |
| user_id | bigInteger | FK to `users`, required |
| pharmacy_name | string(255) | required |
| address | string(500) | required |
| contact_no | string(50) | required |
| email | string(255) | required |
| contact_person_name | string(255) | nullable |
| product_name | string(255) | required (copied from recall_item if linked) |
| batch_number | string(100) | required, indexed (copied from recall_item if linked) |
| received_qty | integer unsigned | required |
| sold_qty | integer unsigned | required |
| stock_in_qty | integer unsigned | required |
| returned_qty | integer unsigned | nullable |
| vendor | string(255) | nullable |
| remarks | text | nullable |
| submitted_at | timestamp | required |
| ip_address | string(45) | nullable |
| timestamps | | |

Indexes: `(recall_notice_id, submitted_at)`, `(user_id, submitted_at)`, `(batch_number)`, `(submitted_at)` for the inbox sort.

### `AudienceScope` helper

```php
namespace App\Support\Visibility;

class AudienceScope
{
    public const REGISTERED   = 'registered';     // any authenticated User
    public const MEMBERS_ONLY = 'members_only';   // User with active, non-suspended Member row

    /** Read the current scope for a feature from AppSettings. */
    public static function get(string $featureKey): string;

    /** Gate a single user/feature pair. */
    public static function userCanSee(?User $user, string $featureKey): bool;

    /** Apply WHERE clauses to an Eloquent builder so non-eligible users see nothing. */
    public static function applyToQuery(Builder $q, string $featureKey, ?User $user): Builder;
}
```

Feature keys: `recall`, `business_directory`. New consumers register their own key — no enum lock-in.

`userCanSee` is the gate used inside controllers (`abort_if(!AudienceScope::userCanSee($user,'recall'), 403)`). `applyToQuery` is used for list endpoints that return empty results when the caller doesn't qualify (rather than 403'ing the whole list).

### Publish flow

```
Recalls\Form::publish()
  ├─ Validate items array (min 1)
  ├─ DB transaction:
  │   ├─ recall_notice.update({status:'published', published_at:now(),
  │   │     audience_scope_at_publish: AppSetting::get('recall.audience_scope')})
  │   ├─ RecallPublishService::dispatchNotification($notice)
  │   │   ├─ Create Notification (polymorphic subject → RecallNotice,
  │   │   │     channel_mask = IN_APP | PUSH,
  │   │   │     audience filter derived from snapshot)
  │   │   └─ NotificationDispatcher::dispatch($notification)
  │   │         ├─ Resolves audience → NotificationRecipient rows
  │   │         └─ Queues SendPushNotificationJob per recipient with FCM token
  │   │             Payload data: {type:"recall", recall_id:X, deep_link:"/recalls/X"}
  │   └─ commit
```

### Withdraw flow

```
Recalls\Detail::withdraw($reason)
  ├─ DB transaction:
  │   ├─ recall_notice.update({status:'withdrawn', withdrawn_at:now(),
  │   │     withdrawn_reason:$reason})
  │   └─ Notification (channel_mask = IN_APP only, payload {type:"recall_withdrawn",
  │         recall_id:X}) dispatched to original audience
```

Mobile app uses `type:"recall_withdrawn"` to overlay a "WITHDRAWN" banner on the cached recall view.

## API surface

All endpoints under `routes/tenant-api.php`, prefix `/api/v1`, auth `sanctum`, response envelope `{success, data, meta, errors}`, cursor pagination, `?lang=en|ne`. All gated by `module:recall_reporting` middleware (404 when module not installed for tenant).

| Method | Path | Purpose |
|---|---|---|
| GET    | `/api/v1/recalls` | Cursor-paginated published, non-withdrawn recalls visible to caller (via `AudienceScope::applyToQuery`). Response items include `id, title, description, reason, published_at, items_count, has_my_report, attachment_url, withdrawn_at?`. |
| GET    | `/api/v1/recalls/{id}` | Detail + items array + caller's reports on this recall. 403 if scope excludes caller. |
| POST   | `/api/v1/recall-reports` | Submit a report (linked OR standalone). Body: `{recall_notice_id?, recall_item_id?, pharmacy_name, address, contact_no, email, contact_person_name?, product_name, batch_number, received_qty, sold_qty, stock_in_qty, returned_qty?, vendor?, remarks?}`. Server copies `product_name`/`batch_number` from item when `recall_item_id` is set. |
| GET    | `/api/v1/recall-reports` | Caller's own reports list. Cursor-paginated. |
| GET    | `/api/v1/recall-reports/{id}` | Caller's own report detail (403 if not theirs). |

Retrofit (no new route, gate added to existing controllers):

| Method | Path | Change |
|---|---|---|
| GET | `/api/v1/businesses` | Apply `AudienceScope::applyToQuery($q, 'business_directory', $user)` before existing `.active()` scope. |
| GET | `/api/v1/businesses/{id}` | Add `abort_if(!AudienceScope::userCanSee($user, 'business_directory'), 403)` before existing checks. |

Every new endpoint gets a row in `database/seeders/ApiEndpointDescriptionsSeeder.php` in the same commit.

## Admin UI

### Recalls list (`/admin/recalls`)
- Table columns: title (en), items count, status badge, audience scope, published_at, reports count, actions
- Filters: status (all / draft / published / withdrawn), date range
- "+ New recall" CTA top-right
- Permission: `recall.notices.view`

### Recall form (`/admin/recalls/create`, `/admin/recalls/{id}/edit`)
- Top section: title (en + ne), description (en + ne), reason (en + ne, optional), attachment upload
- **Items repeater** — `wire:model="items"` array:
  - One row per medicine: medicine_name, batch_number, mfg_date, exp_date, manufacturer_name, item_reason (optional)
  - "+ Add another medicine" button, trash icon per row
  - Minimum 1 item, no hard max (soft warn at 25)
- Two save actions: **Save draft** (status stays draft) and **Publish now** (status → published, dispatch fires)
- Permission: `recall.notices.manage`

### Recall detail (`/admin/recalls/{id}`)
Tabbed view:
1. **Overview** — notice fields, items table (read-only after publish), attachment link
2. **Delivery** — reuses `NoticeDeliveryReport` rendering pattern: sent / failed counts per channel, pulled from `notification_recipients` joined on polymorphic subject
3. **Reports** — table of `recall_reports` for this notice. Default grouping: by `recall_item`. Per-item aggregate header: "Item: {medicine_name} ({batch_number}) — {N} reports, {sum_stock} units in stock, {sum_sold} sold, {sum_returned} returned"
4. **Actions** — Withdraw button (with confirmation modal + optional reason)

### Standalone reports inbox (`/admin/recall-reports`)
- Lists reports where `recall_notice_id IS NULL`, newest first
- Columns: submitted_at, pharmacy_name, product_name, batch_number, stock_in_qty, actions
- Action: **"Convert to recall notice"** — opens `Form` prefilled with product_name → medicine_name, batch_number, vendor → manufacturer_name. On publish, the source report is back-linked (`recall_notice_id` and `recall_item_id` populated).
- Permission: `recall.reports.view`

### Settings → Visibility tab (`/admin/settings/visibility`)
New Livewire component `app/Livewire/Admin/Settings/Visibility.php`. Two radio groups:
- "Recall notices visible to" — Registered users / Members only (only rendered when `recall_reporting` module is installed)
- "Business listings visible to" — Registered users / Members only

Writes to `AppSetting` keys `recall.audience_scope` and `business_directory.audience_scope`. Permission: `setting.visibility.edit`.

## Public web

| Route | Component | Notes |
|---|---|---|
| GET `/recalls` | `Public\Recalls\Index` | Lists published, non-withdrawn recalls visible to caller. Gated by module + AudienceScope. Anonymous → redirect to login (both scope values require an account). |
| GET `/recalls/{id}` | `Public\Recalls\Show` | Detail + items. Withdrawn recalls show banner. 403 if scope excludes caller. No report-submission form — mobile-only intake. |

Theme tokens per project convention: `text-text`, `text-text-muted`, `bg-brand-primary`, `border-border`, sharp edges, no `dark:` variants.

## Module registration

Add to `config/modules.php`:

```php
'recall_reporting' => [
    'name_en' => 'Recall Reporting',
    'name_ne' => 'रिकल रिपोर्टिङ',
    'description_en' => 'Broadcast medicine recalls to pharmacies and collect stock-status reports back.',
    'description_ne' => 'फार्मेसीहरूलाई औषधि रिकलको जानकारी पठाउनुहोस् र स्टक स्थितिको रिपोर्ट संकलन गर्नुहोस्।',
    'default_install' => false,
    'default_sectors' => ['*'],
    'permissions' => [
        'recall.notices.manage',
        'recall.notices.view',
        'recall.reports.view',
    ],
    'routes' => [
        'admin_prefix' => 'admin/recalls',
        'api_prefix'   => 'api/v1/recalls',
    ],
],
```

`CheckModuleEnabled` middleware handles the 404 gating; no custom flag needed.

Provisioning for NCDA: superadmin installs the module via the existing `TenantProvisioningPage` flow. No code change.

## Permissions

Append to `database/seeders/RolesAndPermissionsSeeder.php`:

| Permission | Description |
|---|---|
| `recall.notices.manage` | Create, edit, publish, withdraw recall notices. Also required to commit "Convert to recall notice" from the standalone inbox (the convert action needs both this AND `recall.reports.view`). |
| `recall.notices.view` | View recall notices list and detail in admin |
| `recall.reports.view` | View report inbox, per-recall aggregates, standalone inbox |
| `setting.visibility.edit` | Modify the two audience-scope toggles |

Assign all four to the existing **Tenant Admin** role for NCDA. Other tenant roles get them on request.

## Edge cases & invariants

1. **Item edits after publish**: forbidden. UI hides edit controls for items on published recalls. Only `title_*`, `description_*`, `reason_*` remain editable (typo fixes). To fix a batch number → withdraw + republish.
2. **Withdrawn recall + new report**: API returns 422 `RECALL_WITHDRAWN`. Mobile app shows "this recall is no longer accepting reports".
3. **Audience scope change after publish**: only affects FUTURE publications. The per-notice `audience_scope_at_publish` snapshot pins visibility for already-published recalls.
4. **Module uninstall**: routes 404, but data persists (no destructive uninstall). Reinstall is a no-op for existing rows.
5. **Standalone report → notice conversion**: creates a fresh `recall_notices` row; the source report's `recall_notice_id` and `recall_item_id` are populated post-publish. Other standalone reports referencing the same batch_number are NOT auto-linked — admin reviews and links manually.
6. **Push payload deep link**: `{type:"recall"|"recall_withdrawn", recall_id:int, deep_link:"/recalls/{id}"}`. Mobile app routes on `type`.
7. **Concurrent publish**: `RecallPublishService` uses a row-level lock on `recall_notices` to prevent double-publish dispatching duplicate push notifications.
8. **Empty items array**: publish-time validation rejects with 422; UI disables Publish button when items array is empty.

## Branch & rollout

**Branch:** `feature/recall-reporting`, cut from `production`.

**Commits (in order):**
1. `feat(recall): register recall_reporting module in registry`
2. `feat(recall): add config/recall.php with audience scope constants`
3. `feat(recall): add recall_notices, recall_items, recall_reports migrations`
4. `feat(recall): seed visibility settings + permissions`
5. `feat(recall): add AudienceScope helper + tests`
6. `feat(recall): add models + relationships`
7. `feat(recall): add RecallPublishService`
8. `feat(recall): add admin Livewire pages (Index, Form, Detail, ReportsInbox)`
9. `feat(recall): add Settings → Visibility tab`
10. `feat(recall): add mobile API controllers + resources + requests`
11. `feat(recall): add public web routes + Livewire components`
12. `feat(business-directory): apply AudienceScope to controller + Livewire`
13. `chore(api-tester): sync ApiEndpointDescriptionsSeeder for recall endpoints`

**Smoke tests (xyz.fewaoms.com — module NOT installed):**
- `/admin/recalls` → 404 ✓
- `/api/v1/recalls` → 404 ✓
- `/admin/business-directory` still works ✓
- Settings → Visibility tab shows business-listings row only ✓

**Smoke tests (NCDA tenant — module installed):**
- Admin creates recall with 3 items, publishes → push delivered to test device, deep-link opens correct screen
- Mobile submits linked report → server copies product_name/batch_number from item, ignores client-supplied values
- Mobile submits standalone report → appears in standalone inbox
- Admin clicks "Convert to recall notice" → form prefilled, publishes → source report back-linked
- Admin withdraws → mobile shows WITHDRAWN banner, new report submission rejected with 422
- Toggle audience scope from registered → members_only: existing published recalls remain visible to all who could see them before (snapshot pinned); next new recall obeys the new scope

## Open questions / follow-ups

- Flutter app side (NCDA): submission wizard UI, prefill logic for linked vs standalone reports, push notification handlers — separate spec.
- Reminder / nag flow for pharmacies that have not submitted a report after N days — deferred until usage signals need.
- CSV/PDF export of reports per recall — deferred.
- Standalone report grouping (auto-suggest linking to existing notice by batch_number) — deferred.
