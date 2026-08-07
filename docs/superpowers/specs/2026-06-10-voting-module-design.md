# Voting (Polls) Module — Design

- **Date:** 2026-06-10
- **Module key:** `voting`
- **Repos:** `web` (Laravel multi-tenant backend) + `fewaoms_clients_apps/ncda` (Flutter mobile)
- **Branch:** `feature/voting-module` (worktree in each repo, branched from `origin/main`)
- **Status:** Approved design → spec

## 1. Summary

A module-gated **member polls/ballots** feature. A tenant admin creates a poll (a question with N options), targets an **audience** of eligible members, and members vote in the NCDA mobile app. Tallies are **anonymous** (only aggregate counts are ever exposed — never who voted what). Results are revealed to a member **after they vote** (and to everyone once the poll closes). Whether a member may change their vote before close is a **per-poll toggle**.

The feature appears in the NCDA app **only when the `voting` module is enabled** for the tenant — reusing the existing `meta/config` → `ModuleFlags` mechanism that already gates `chats`, `gpsTracking`, `announcementBanner`, etc.

### Locked decisions (from brainstorming)

| Decision | Choice |
| --- | --- |
| Voting type | Member polls/ballots (not elections, not AGM motions) |
| Privacy | **Anonymous tally** — member↔choice never exposed via any UI/endpoint |
| Re-vote | **Per-poll toggle** (`allow_revote`) |
| Results visibility | **After you vote** (and to all once the poll is closed) |
| Eligibility | **Admin picks audience per poll** (reuses notification audience filter vocabulary) |
| Audience resolution | **Shared `AudienceResolver`** extracted from `NotificationDispatcher` (one source of truth) |
| Choice arity | Single-choice default; per-poll multi-select via `max_selections` (≥1) |
| Description | Plain text |
| Open-poll alert | Push + in-app notification to the poll audience on publish |
| APK | Emulator-verified; release build deferred unless requested |

## 2. Reference patterns (do not reinvent)

- **Module template:** the `loans` module is the exact structural template (models, tenant migrations, `Api/V1/Loans` controllers + resources, `Livewire/Admin/Loans` components + Blade, services, console command, tests).
- **Module manifest:** `config/modules.php` entry → `TenantModule` pivot → `ModuleStateService` → `CheckModuleEnabled` (`module:voting` route middleware) → mirrored to `app_settings` (`modules.voting`) → surfaced in `GET /api/v1/meta/config`.
- **API envelope:** `App\Support\Api\ApiResponse::success($data, $meta)`; lists use `data.items` + `meta.cursors`; singles call `->resolve()` on resources. Sanctum auth via `auth('sanctum')->user()`. `?lang=en|ne` sets locale.
- **Audience vocabulary:** `notification_audiences.filters` JSON keys (`broadcast`, `membership_status`, `membership_type_ids`, `user_ids`, `member_is_active`, `member_is_lifetime`, `account_source`, `preferred_locales`, `expiring_within_days`, `missing_documents`, `include_admins`) resolved today inside `NotificationDispatcher::determineRecipientIds()`.
- **Notifications:** `NotificationDispatcher::dispatch([...])` with `title_en/ne`, `body_en/ne`, `channel_mask`, audience filters; FCM via the push pipeline.
- **API tester:** every `/api/v1/*` route requires a matching `ApiEndpointDescriptionsSeeder` entry in the same change.
- **Mobile:** BLoC/Cubit, feature-first under `lib/features/`, `HttpApiClient` (Dio) with envelope parser, `go_router`, ARB l10n (`app_en.arb`/`app_ne.arb`), `AppColors` (navy `#2E4F7E` / red `#DE2228` / teal `#2DCDA4`), `NotoSansDevanagari`, notification routing in `notification_router.dart`.

## 3. Backend (`web`)

### 3.1 Module manifest

Add to `config/modules.php`:

```php
'voting' => [
    'name' => 'Voting',
    'description' => 'Member polls and ballots with anonymous tallies and per-poll audiences.',
    'icon' => 'how-to-vote',          // match the icon convention used by siblings
    'color' => '#7C3AED',
    'category' => 'Engagement',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => null,
    'requires' => ['members'],
    'permissions' => [
        'voting.view',
        'voting.create',
        'voting.update',
        'voting.publish',
        'voting.close',
        'voting.delete',
        'voting.view_results',
    ],
    'routes' => [
        'admin_prefix' => 'admin/voting',
        'api_prefix' => 'api/v1/polls',
    ],
    'version' => '1.0',
],
```

### 3.2 Data model (tenant DB)

Three migrations under `database/migrations/tenant/` (timestamp-ordered after current head).

**`polls`**

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `title` | string | required |
| `description` | text nullable | plain text |
| `status` | string (enum) | `draft` \| `published` \| `closed` |
| `max_selections` | unsigned int | default `1`; `1` = single choice, `>1` = multi-select cap |
| `allow_revote` | boolean | default `false` |
| `audience_filters` | json | filter vocabulary; `{"broadcast": true}` = all active members |
| `opens_at` | timestamp nullable | optional scheduled open; participates in `isOpen()` (a published poll is not open until `now >= opens_at`) |
| `closes_at` | timestamp nullable | optional auto-close cutoff; `CloseDuePollsCommand` flips status → closed past this time |
| `published_at` | timestamp nullable | set when status → published |
| `closed_at` | timestamp nullable | set when status → closed |
| `created_by_admin_user_id` | bigint nullable | FK admin_users |
| `timestamps`, `softDeletes` | | |

**`poll_options`**

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `poll_id` | FK → polls, cascade delete | |
| `label` | string | required |
| `sort_order` | unsigned int | default 0 |
| `timestamps` | | |

**`poll_votes`**

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint PK | |
| `poll_id` | FK → polls, cascade delete | |
| `member_id` | FK → members, cascade delete | stored for dedup/re-vote/"have you voted"; **never exposed** |
| `poll_option_id` | FK → poll_options, cascade delete | |
| `timestamps` | | |
| unique | (`poll_id`,`member_id`,`poll_option_id`) | prevents duplicate selection of the same option |

Anonymity is a **disclosure guarantee**: no admin screen, API resource, or log line ever maps a member to their choice. Tallies are `COUNT(*) GROUP BY poll_option_id`.

### 3.3 Models

`app/Models/Poll.php`, `PollOption.php`, `PollVote.php`.

- `Poll`: casts (`status`, `audience_filters` → array, datetime fields, `allow_revote` bool); relations `options()` (ordered by `sort_order`), `votes()`, `creator()`; helpers `isOpen()` (status=published AND now within [opens_at?, closes_at?] AND not closed), `hasMemberVoted(Member)`, `tally()` (option_id → count), `totalVotes()`.
- `PollOption`: `poll()`, `votes()`.
- `PollVote`: `poll()`, `option()`, `member()`.

### 3.4 Services

**`app/Services/Audience/AudienceResolver.php`** (NEW — shared source of truth)

- Extract the recipient-resolution logic currently private in `NotificationDispatcher::determineRecipientIds()` into this service.
- Public API:
  - `resolveUserIds(array $filters): \Illuminate\Support\Collection` (user IDs)
  - `count(array $filters): int`
  - `includes(array $filters, int $userId): bool` (efficient single-user check)
- **Refactor `NotificationDispatcher` to delegate** to `AudienceResolver::resolveUserIds()` so notifications + polls share one definition. Existing notification tests MUST stay green (review gate + tests cover this; this is the only change touching the notification path).

**`app/Services/Voting/PollVoteService.php`** (NEW)

- `castVote(Poll $poll, Member $member, array $optionIds): void` inside a DB transaction:
  1. Reject if `! $poll->isOpen()` → domain exception → API 409/422.
  2. Reject if `! AudienceResolver::includes($poll->audience_filters, $member->user_id)` → 403.
  3. Validate `$optionIds` all belong to `$poll` and `count <= max_selections` and `count >= 1`.
  4. If member already voted: reject unless `allow_revote`; when re-voting, delete prior `poll_votes` for (poll, member) then insert new (replace semantics).
  5. Insert the new vote rows.
- `tally(Poll $poll): array` and `hasVoted/selection` helpers as needed (or read from model helpers).

### 3.5 API (`routes/tenant-api.php`, group `middleware('module:voting')`, sanctum)

Controllers under `app/Http/Controllers/Api/V1/Voting/`; resources under `app/Http/Resources/Api/V1/Voting/` (`PollResource`, `PollOptionResource`).

| Method | URI | Name | Behavior |
| --- | --- | --- | --- |
| GET | `api/v1/polls` | `api.v1.polls.index` | Member-visible polls (published + recently closed, and only polls whose audience includes the member). Cursor-paginated. Each item: `id`, `title`, `status`, `opens_at`, `closes_at`, `max_selections`, `allow_revote`, `has_voted`, `results_visible`, `total_votes` (only when `results_visible`). |
| GET | `api/v1/polls/{poll}` | `api.v1.polls.show` | Detail: `poll` + `options`. Adds `is_eligible`, `my_selection` (option ids the member chose, or `[]`), and — only if `results_visible` (member has voted OR poll closed) — per-option `votes_count` + `total_votes`. 403 if poll's audience excludes the member. |
| POST | `api/v1/polls/{poll}/vote` | `api.v1.polls.vote` | Body `{ "option_ids": [int,...] }`. Runs `PollVoteService::castVote`. On success returns the same shape as `show` with results now revealed. Errors: 403 (ineligible), 409/422 (closed / re-vote not allowed / bad selection count). |

`ApiEndpointDescriptionsSeeder`: add the 3 entries (same change set), with success fixtures.

### 3.6 Admin UI (Livewire under `app/Livewire/Admin/Voting/`)

Theme tokens only (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`, sharp edges, no `dark:`). Routes in `routes/tenant-web.php` under `module:voting` + `admin.permission:voting.*`.

- **`PollList`** — table: title, status badge, audience size (via `AudienceResolver::count`), total votes, opens/closes, actions (edit, publish, close, results, delete). `WithPagination`, search + status filter.
- **`PollForm`** (create/edit) — title, description, **options repeater** (add/remove/reorder), `max_selections`, `allow_revote`, optional `opens_at`/`closes_at`, and an **audience picker** showing a **live eligible-member count**. Save-as-draft and Publish actions. Publish triggers the open-poll notification.
  - Audience picker: a focused subset of the notice audience vocabulary — **broadcast-all (default)**, membership status(es), membership type(s), and specific members — producing the same `filters` JSON. Built as a self-contained section in `PollForm` (we do **not** refactor the existing inlined `NoticeForm` picker in this change to avoid touching that working surface; the shared piece we extract is the *resolver*, not the UI).
- **`PollResults`** — anonymous results dashboard: bar per option (count + %), total votes, turnout = total votes / audience count. No per-member disclosure.

Superadmin enables the module for a tenant through the existing module management flow (`ModuleStateService`), no new superadmin UI needed.

### 3.7 Notifications + scheduling

- On publish: `NotificationDispatcher::dispatch` with the poll's `audience_filters`, `type = 'poll.opened'`, `topic = 'voting'`, bilingual title/body ("New poll" / "नयाँ मतदान"), `link` to the poll, `channel_mask = IN_APP | PUSH`.
- `app/Console/Commands/Voting/CloseDuePollsCommand.php` — closes polls past `closes_at` (status published → closed, set `closed_at`). Registered on the scheduler (mirrors the loans reminder command). Optional "closing soon" reminder is **out of scope for v1**.

### 3.8 Tests (`web`)

- **Service** (`tests/Unit/Services/Voting/`, `tests/Unit/Services/Audience/`): `PollVoteService` (cast, re-vote replace, re-vote-blocked, max_selections enforcement, eligibility rejection, closed-poll rejection, anonymity — no member exposure in tally); `AudienceResolver` (count, includes, broadcast, by-status, by-type, specific-users).
- **API feature** (`tests/Feature/Api/V1/Voting/`): list shape + audience filtering, detail results-gating (hidden before vote, shown after vote / when closed), vote success, ineligible 403, closed 409, re-vote toggle. Use the tenant-API test pattern (`withoutMiddleware` central-domain guards + enable `modules.voting` via `AppSetting` + `Settings::flushCache()`).
- **Regression:** existing notification tests stay green after the `AudienceResolver` extraction.

## 4. Mobile (`fewaoms_clients_apps/ncda`)

### 4.1 Module gating

- Add `voting` bool to `ModuleFlags` (`lib/core/meta/models/meta_config.dart`), parsed from `/api/v1/meta/config`.
- Home tile in `lib/features/home/widgets/home_shortcuts_section.dart`, gated on `config?.modules.voting ?? false`: icon `Icons.how_to_vote_rounded`, label `l10n.homeShortcutVoting`, brand color, `onTap: () => context.push('/voting')`.

### 4.2 Feature module `lib/features/voting/`

```
data/
  models/        poll.dart, poll_option.dart, poll_results.dart
  repositories/  voting_repository.dart (abstract), voting_repository_impl.dart
presentation/
  bloc/          poll_list/ (event/state/bloc), poll_detail/ (event/state/bloc)
  cubit/         cast_vote_cubit.dart
  pages/         poll_list_page.dart, poll_detail_page.dart
```

- Repository methods: `listPolls({String? cursor})` (cursor pagination), `showPoll(int id)`, `vote(int id, List<int> optionIds)` — all via `HttpApiClient.get/post` with envelope parsers.
- `poll_list_page`: list with status badges (Open/Closed) + a "Voted" indicator; pull-to-refresh + cursor paging.
- `poll_detail_page`: question + options as radio (single) or checkboxes (multi, capped at `max_selections`); Vote button → `CastVoteCubit`; on success, reveal results bars (count + %). If already voted / closed, show results immediately. Ineligible → friendly "not eligible" state.

### 4.3 Routing + notifications

- `app_router.dart`: `GoRoute('/voting' → PollListPage)`, `GoRoute('/voting/:id' → PollDetailPage)`.
- `notification_router.dart`: handle `type == 'poll.opened'` → resolve poll id from payload → `/voting/{id}`.

### 4.4 Localization + theming

- Add keys to `app_en.arb` + `app_ne.arb` (e.g. `homeShortcutVoting` = "Voting" / "मतदान", plus list/detail/vote/results strings), run `flutter gen-l10n`.
- Use `AppColors` + `LayoutInsets`; Devanagari via the bundled font.

### 4.5 Verify

- Reuse the **already-booted emulator** (`adb devices` first; never spawn a second AVD). Launch via the user's flavor runner (`~/bin/code_4`, production flavor — dev Firebase is broken per memory).
- Verify: tile hidden when module off; tile visible when on → list → vote → results-after-vote; multi-select cap; re-vote toggle behavior; closed poll read-only; ineligible state; notification tap deep-link.

## 5. Delivery

- **Web:** PR `feature/voting-module` → review gate (adversarial diff review) → merge to `main` → manual prod deploy (ff `production`→`main`, `build-and-deploy.sh`); run tenant migration on prod; enable `voting` for NCDA via module management. Confirm at the merge/deploy gate (production).
- **Mobile:** PR `feature/voting-module` → review → merge to `main`; emulator-verified; APK release at user's call.
- **Cleanup:** after merge + prod verify + sync to local/remote, remove both worktrees and delete the feature branches (no leftover WIP).

## 6. Out of scope (YAGNI for v1)

- Elections (candidates/seats/nominations) and AGM motions (quorum/thresholds).
- Attributed (non-anonymous) voting and admin per-member vote disclosure.
- Region/local-level and membership-category audience dimensions (resolver can gain them later; v1 uses the existing notification vocabulary subset).
- "Always live" results and "closing soon" reminders.
- Web member-facing voting UI (members vote in the mobile app; admin-only on web).
- Refactoring the existing `NoticeForm` inlined audience picker into a shared component (only the *resolver* is shared in v1).
