# Voting (Polls) Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a module-gated member polls/ballots feature in the FewaOMS backend and integrate it into the NCDA Flutter app, where members vote on anonymous polls whose eligible audience is chosen per-poll by a tenant admin.

**Architecture:** Backend mirrors the `loans` module (tenant migrations → models → services → `Api/V1` controllers+resources → `Livewire/Admin` UI → console command → tests), gated by `module:voting`. A shared `AudienceResolver` (extracted from `NotificationDispatcher`) is the single source of truth for who-is-in-an-audience, used for vote-eligibility, turnout counts, and open-poll push targeting. The mobile app reuses its existing `meta/config` → `ModuleFlags` gating to show a home tile and a `lib/features/voting/` BLoC feature.

**Tech Stack:** PHP 8.4 / Laravel + Livewire + Sanctum + PHPUnit (web); Flutter + flutter_bloc + Dio + go_router + intl (ncda). Spec: `docs/superpowers/specs/2026-06-10-voting-module-design.md`.

**Worktrees (already created from `origin/main`):**
- web: `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/web/.worktrees/feature-voting-module` (branch `feature/voting-module`)
- ncda: `/home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/fewaoms_clients_apps/ncda/.worktrees/feature-voting-module` (branch `feature/voting-module`)

**Git rules (every commit):** chain the branch check, stage explicit paths only, never `git add -A`/`.`:
```bash
[ "$(git branch --show-current)" = "feature/voting-module" ] || { echo "ABORT: wrong branch"; exit 1; }
git add <explicit paths>
git commit -m "..."   # end body with: Co-Authored-By: Claude Opus 4.8 (1M context) <noreply@anthropic.com>
```

**Phase dependency graph (for parallel dispatch):**
- **Phase A (web foundation)** → blocks B and C.
- **Phase B (web API)** and **Phase C (web admin+notify)** → parallel after A.
- **Phase D (mobile)** → depends only on the API contract in the spec; runs in parallel with B/C in the ncda worktree.
- **Phase E** → integration verify, review gate, deploy, emulator verify, cleanup (orchestrator).

---

## PHASE A — Web foundation

### Task A0: Web worktree toolchain + clean baseline

**Files:** none (environment).

- [ ] **Step 1: Provision vendor + env + test DBs** following the `feedback_parallel_worktree_testing` memory strategy (copy `.env` from the main web checkout, set per-worktree test DB pair, ensure `vendor/` resolves for this worktree, apply the PHP platform_check patch if needed). Working dir: the web worktree.
- [ ] **Step 2: Run the existing suite to confirm a green baseline.**

Run (from web worktree): `php artisan test --parallel` (or the project's standard test command).
Expected: existing suite passes (record counts). If anything fails pre-change, STOP and report.

---

### Task A1: Register the `voting` module manifest

**Files:**
- Modify: `config/modules.php` (add the `voting` entry)

- [ ] **Step 1: Add the manifest entry** (place alphabetically/with siblings; pick a real icon token that exists in the icon set used by neighbors — inspect an existing entry's `icon` and reuse a valid one such as the closest available):

```php
'voting' => [
    'name' => 'Voting',
    'description' => 'Member polls and ballots with anonymous tallies and per-poll audiences.',
    'icon' => 'how-to-vote',
    'color' => '#7C3AED',
    'category' => 'Engagement',
    'default_sectors' => ['*'],
    'default_install' => false,
    'plan_capability' => null,
    'requires' => ['members'],
    'permissions' => [
        'voting.view', 'voting.create', 'voting.update',
        'voting.publish', 'voting.close', 'voting.delete', 'voting.view_results',
    ],
    'routes' => ['admin_prefix' => 'admin/voting', 'api_prefix' => 'api/v1/polls'],
    'version' => '1.0',
],
```

- [ ] **Step 2: Verify the registry loads it.**

Run: `php artisan tinker --execute="dump(app(App\Support\Modules\ModuleRegistry::class)->get('voting')?->key);"`
Expected: prints `"voting"`. (If the registry is static, call the equivalent static accessor used by siblings.)

- [ ] **Step 3: Commit.**

```bash
git add config/modules.php
git commit -m "feat(voting): register voting module manifest"
```

---

### Task A2: Tenant migrations (polls, poll_options, poll_votes)

**Files:**
- Create: `database/migrations/tenant/2026_06_10_120000_create_polls_table.php`
- Create: `database/migrations/tenant/2026_06_10_120100_create_poll_options_table.php`
- Create: `database/migrations/tenant/2026_06_10_120200_create_poll_votes_table.php`

> Inspect `database/migrations/tenant/2026_05_13_100000_create_loans_table.php` for the exact column/FK/style conventions (e.g. how it references `members`, soft deletes, admin_users FK nullability) and match them.

- [ ] **Step 1: Write `create_polls_table`:**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('polls', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft')->index(); // draft|published|closed
            $table->unsignedInteger('max_selections')->default(1);
            $table->boolean('allow_revote')->default(false);
            $table->json('audience_filters')->nullable();
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by_admin_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('polls');
    }
};
```

- [ ] **Step 2: Write `create_poll_options_table`:**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('poll_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_options');
    }
};
```

- [ ] **Step 3: Write `create_poll_votes_table`:**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('poll_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('poll_id')->constrained('polls')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('poll_option_id')->constrained('poll_options')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['poll_id', 'member_id', 'poll_option_id'], 'poll_votes_unique_choice');
            $table->index(['poll_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_votes');
    }
};
```

- [ ] **Step 4: Run tenant migrations against the test DB** (use the project's tenant test migration path; tenant migrations run inside the tenant connection during tests via the base TestCase). Confirm via:

Run: `php artisan migrate --path=database/migrations/tenant --database=<tenant_test_conn> --pretend` (or rely on the test harness that migrates tenant schema; verify no SQL errors).
Expected: three CREATE TABLE statements, no errors.

- [ ] **Step 5: Regenerate the tenant schema dump** (never hand-edit it — `feedback_tenant_schema_dump_no_hand_edit`):

Run: `php artisan tenants:dump-schema`
Expected: `database/schema/tenant-schema.sql` (or the project's dump path) updated to include the three new tables.

- [ ] **Step 6: Commit.**

```bash
git add database/migrations/tenant/2026_06_10_1200*_*.php database/schema/*
git commit -m "feat(voting): tenant migrations for polls, options, votes"
```

---

### Task A3: Models (Poll, PollOption, PollVote)

**Files:**
- Create: `app/Models/Poll.php`, `app/Models/PollOption.php`, `app/Models/PollVote.php`
- Test: `tests/Unit/Models/PollTest.php`

> Mirror `app/Models/Loan.php` for connection/trait conventions (tenant connection trait if used, soft deletes, casts style).

- [ ] **Step 1: Write the failing model test:**

```php
<?php

namespace Tests\Unit\Models;

use App\Models\Poll;
use App\Models\PollOption;
use Tests\TestCase;
// + tenant test setup trait used by other tenant model tests

class PollTest extends TestCase
{
    public function test_is_open_requires_published_status_and_open_window(): void
    {
        $poll = new Poll(['status' => 'draft']);
        $this->assertFalse($poll->isOpen());

        $poll = new Poll(['status' => 'published', 'opens_at' => null, 'closes_at' => null]);
        $this->assertTrue($poll->isOpen());

        $poll = new Poll(['status' => 'published', 'opens_at' => now()->addDay()]);
        $this->assertFalse($poll->isOpen(), 'not open until opens_at');

        $poll = new Poll(['status' => 'published', 'closes_at' => now()->subMinute()]);
        $this->assertFalse($poll->isOpen(), 'closed after closes_at');

        $poll = new Poll(['status' => 'closed']);
        $this->assertFalse($poll->isOpen());
    }

    public function test_audience_filters_casts_to_array(): void
    {
        $poll = new Poll(['audience_filters' => ['broadcast' => true]]);
        $this->assertSame(['broadcast' => true], $poll->audience_filters);
    }
}
```

- [ ] **Step 2: Run, expect fail** (`Poll` not found).

Run: `php artisan test --filter=PollTest`
Expected: FAIL.

- [ ] **Step 3: Implement `Poll`:**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Poll extends Model
{
    use SoftDeletes;
    // + tenant connection trait if Loan.php uses one

    protected $fillable = [
        'title', 'description', 'status', 'max_selections', 'allow_revote',
        'audience_filters', 'opens_at', 'closes_at', 'published_at', 'closed_at',
        'created_by_admin_user_id',
    ];

    protected $casts = [
        'audience_filters' => 'array',
        'allow_revote' => 'boolean',
        'max_selections' => 'integer',
        'opens_at' => 'datetime',
        'closes_at' => 'datetime',
        'published_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }

    public function isOpen(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }
        $now = now();
        if ($this->opens_at !== null && $now->lt($this->opens_at)) {
            return false;
        }
        if ($this->closes_at !== null && $now->gte($this->closes_at)) {
            return false;
        }
        return true;
    }

    public function hasMemberVoted(int $memberId): bool
    {
        return $this->votes()->where('member_id', $memberId)->exists();
    }

    /** @return array<int,int> option_id => count */
    public function tally(): array
    {
        return $this->votes()
            ->selectRaw('poll_option_id, COUNT(*) as c')
            ->groupBy('poll_option_id')
            ->pluck('c', 'poll_option_id')
            ->map(fn ($v) => (int) $v)
            ->toArray();
    }

    public function totalVotes(): int
    {
        return $this->votes()->distinct('member_id')->count('member_id');
    }
}
```

- [ ] **Step 4: Implement `PollOption`:**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PollOption extends Model
{
    // + tenant connection trait if used
    protected $fillable = ['poll_id', 'label', 'sort_order'];
    protected $casts = ['sort_order' => 'integer'];

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }
}
```

- [ ] **Step 5: Implement `PollVote`:**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PollVote extends Model
{
    // + tenant connection trait if used
    protected $fillable = ['poll_id', 'member_id', 'poll_option_id'];

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(PollOption::class, 'poll_option_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
```

- [ ] **Step 6: Run, expect pass.**

Run: `php artisan test --filter=PollTest`
Expected: PASS.

- [ ] **Step 7: Add model factories** (`database/factories/PollFactory.php`, `PollOptionFactory.php`, `PollVoteFactory.php`) mirroring `LoanFactory` style — `PollFactory` defaults `status => 'published'`, `max_selections => 1`, `audience_filters => ['broadcast' => true]`. Needed by later tests.

- [ ] **Step 8: Commit.**

```bash
git add app/Models/Poll.php app/Models/PollOption.php app/Models/PollVote.php database/factories/Poll*Factory.php tests/Unit/Models/PollTest.php
git commit -m "feat(voting): Poll/PollOption/PollVote models + factories"
```

---

### Task A4: Extract shared `AudienceResolver` from `NotificationDispatcher`

**Files:**
- Create: `app/Services/Audience/AudienceResolver.php`
- Modify: `app/Services/Notifications/NotificationDispatcher.php` (delegate to the resolver)
- Test: `tests/Unit/Services/Audience/AudienceResolverTest.php`

> CRITICAL: This is the only task touching the notification path. First READ `NotificationDispatcher::determineRecipientIds()` in full and move its logic verbatim into the resolver; the dispatcher must call the resolver and behave identically. Existing notification tests are the regression guard.

- [ ] **Step 1: Write the failing resolver test** (covers the filter keys the resolver must support — adapt user/member factory calls to local factories):

```php
<?php

namespace Tests\Unit\Services\Audience;

use App\Models\Member;
use App\Models\User;
use App\Services\Audience\AudienceResolver;
use Tests\TestCase;
// + tenant test setup trait

class AudienceResolverTest extends TestCase
{
    public function test_broadcast_returns_all_active_members(): void
    {
        $u1 = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $u1->id, 'is_active' => true]);
        $u2 = User::factory()->create(['is_active' => false]);
        Member::factory()->create(['user_id' => $u2->id, 'is_active' => true]);

        $resolver = app(AudienceResolver::class);
        $ids = $resolver->resolveUserIds(['broadcast' => true]);

        $this->assertTrue($ids->contains($u1->id));
        $this->assertFalse($ids->contains($u2->id));
        $this->assertSame(1, $resolver->count(['broadcast' => true]));
        $this->assertTrue($resolver->includes(['broadcast' => true], $u1->id));
        $this->assertFalse($resolver->includes(['broadcast' => true], $u2->id));
    }

    public function test_specific_user_ids_filter(): void
    {
        $u1 = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $u1->id]);
        $u2 = User::factory()->create(['is_active' => true]);
        Member::factory()->create(['user_id' => $u2->id]);

        $resolver = app(AudienceResolver::class);
        $this->assertTrue($resolver->includes(['user_ids' => [$u1->id]], $u1->id));
        $this->assertFalse($resolver->includes(['user_ids' => [$u1->id]], $u2->id));
    }
}
```

- [ ] **Step 2: Run, expect fail.** `php artisan test --filter=AudienceResolverTest` → FAIL.

- [ ] **Step 3: Implement `AudienceResolver`** by moving the exact where-clause logic out of `determineRecipientIds()`. Skeleton (fill the body with the dispatcher's real conditions — broadcast, membership_status, membership_type_ids, user_ids, account_source, preferred_locales, member_is_active, member_is_lifetime, expiring_within_days, missing_documents, include_admins):

```php
<?php

namespace App\Services\Audience;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AudienceResolver
{
    /** @param array<string,mixed> $filters @return Collection<int,int> */
    public function resolveUserIds(array $filters): Collection
    {
        return $this->baseQuery($filters)->pluck('id');
    }

    /** @param array<string,mixed> $filters */
    public function count(array $filters): int
    {
        return $this->baseQuery($filters)->count();
    }

    /** @param array<string,mixed> $filters */
    public function includes(array $filters, int $userId): bool
    {
        return $this->baseQuery($filters)->whereKey($userId)->exists();
    }

    /** @param array<string,mixed> $filters */
    private function baseQuery(array $filters): Builder
    {
        $query = User::query()->select('id')->where('is_active', true);
        // === BEGIN: moved verbatim from NotificationDispatcher::determineRecipientIds() ===
        // broadcast => whereHas('member')
        // membership_status, membership_type_ids, user_ids, account_source,
        // preferred_locales, member_is_active, member_is_lifetime,
        // expiring_within_days, missing_documents, include_admins
        // === END ===
        return $query;
    }
}
```

- [ ] **Step 4: Refactor `NotificationDispatcher`** so `determineRecipientIds()` delegates: `return app(AudienceResolver::class)->resolveUserIds($audienceFilters);` (preserve any dispatcher-specific post-processing such as `include_admins` union if it lived outside the base query — move it into the resolver so behavior is identical).

- [ ] **Step 5: Run the resolver test AND the full notification test suite.**

Run: `php artisan test --filter=AudienceResolverTest` → PASS.
Run: `php artisan test --filter=Notification` (and any dispatcher/notice tests) → PASS (regression guard — must stay green).
Expected: both green. If any notification test regresses, fix the resolver to match prior behavior before continuing.

- [ ] **Step 6: Commit.**

```bash
git add app/Services/Audience/AudienceResolver.php app/Services/Notifications/NotificationDispatcher.php tests/Unit/Services/Audience/AudienceResolverTest.php
git commit -m "refactor(audience): extract shared AudienceResolver; NotificationDispatcher delegates"
```

---

### Task A5: `PollVoteService`

**Files:**
- Create: `app/Services/Voting/PollVoteService.php`
- Create: `app/Exceptions/Voting/PollVoteException.php` (or reuse a project domain-exception base if one exists)
- Test: `tests/Unit/Services/Voting/PollVoteServiceTest.php`

- [ ] **Step 1: Write the failing service test:**

```php
<?php

namespace Tests\Unit\Services\Voting;

use App\Exceptions\Voting\PollVoteException;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use App\Services\Voting\PollVoteService;
use Tests\TestCase;
// + tenant test setup trait

class PollVoteServiceTest extends TestCase
{
    private function makePoll(array $attrs = [], int $options = 2): Poll
    {
        $poll = Poll::factory()->create(array_merge(['status' => 'published', 'audience_filters' => ['broadcast' => true]], $attrs));
        PollOption::factory()->count($options)->create(['poll_id' => $poll->id]);
        return $poll->fresh('options');
    }

    private function activeMember(): Member
    {
        $user = User::factory()->create(['is_active' => true]);
        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    public function test_member_can_cast_single_vote(): void
    {
        $poll = $this->makePoll();
        $member = $this->activeMember();
        $option = $poll->options->first();

        app(PollVoteService::class)->castVote($poll, $member, [$option->id]);

        $this->assertSame(1, $poll->votes()->where('member_id', $member->id)->count());
        $this->assertSame([$option->id => 1], $poll->fresh()->tally());
    }

    public function test_revote_replaces_when_allowed(): void
    {
        $poll = $this->makePoll(['allow_revote' => true]);
        $member = $this->activeMember();
        [$a, $b] = [$poll->options[0], $poll->options[1]];

        $svc = app(PollVoteService::class);
        $svc->castVote($poll, $member, [$a->id]);
        $svc->castVote($poll, $member, [$b->id]);

        $this->assertSame([$b->id => 1], $poll->fresh()->tally());
    }

    public function test_revote_rejected_when_not_allowed(): void
    {
        $poll = $this->makePoll(['allow_revote' => false]);
        $member = $this->activeMember();
        $svc = app(PollVoteService::class);
        $svc->castVote($poll, $member, [$poll->options[0]->id]);

        $this->expectException(PollVoteException::class);
        $svc->castVote($poll, $member, [$poll->options[1]->id]);
    }

    public function test_rejects_more_than_max_selections(): void
    {
        $poll = $this->makePoll(['max_selections' => 1]);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, $poll->options->pluck('id')->all());
    }

    public function test_rejects_closed_poll(): void
    {
        $poll = $this->makePoll(['status' => 'closed']);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$poll->options[0]->id]);
    }

    public function test_rejects_ineligible_member(): void
    {
        $poll = $this->makePoll(['audience_filters' => ['user_ids' => [-1]]]);
        $member = $this->activeMember();
        $this->expectException(PollVoteException::class);
        app(PollVoteService::class)->castVote($poll, $member, [$poll->options[0]->id]);
    }
}
```

- [ ] **Step 2: Run, expect fail.** `php artisan test --filter=PollVoteServiceTest` → FAIL.

- [ ] **Step 3: Implement the exception:**

```php
<?php

namespace App\Exceptions\Voting;

use RuntimeException;

class PollVoteException extends RuntimeException
{
    public static function notOpen(): self { return new self('This poll is not open for voting.'); }
    public static function ineligible(): self { return new self('You are not eligible to vote in this poll.'); }
    public static function alreadyVoted(): self { return new self('You have already voted and changes are not allowed.'); }
    public static function badSelection(): self { return new self('Invalid number of selections for this poll.'); }
}
```

- [ ] **Step 4: Implement `PollVoteService`:**

```php
<?php

namespace App\Services\Voting;

use App\Exceptions\Voting\PollVoteException;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollVote;
use App\Services\Audience\AudienceResolver;
use Illuminate\Support\Facades\DB;

class PollVoteService
{
    public function __construct(private readonly AudienceResolver $audience) {}

    /** @param array<int,int> $optionIds */
    public function castVote(Poll $poll, Member $member, array $optionIds): void
    {
        if (! $poll->isOpen()) {
            throw PollVoteException::notOpen();
        }
        if (! $this->audience->includes($poll->audience_filters ?? [], (int) $member->user_id)) {
            throw PollVoteException::ineligible();
        }

        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        $validIds = $poll->options()->pluck('id')->all();
        if ($optionIds === [] || array_diff($optionIds, $validIds) !== []) {
            throw PollVoteException::badSelection();
        }
        if (count($optionIds) > (int) $poll->max_selections) {
            throw PollVoteException::badSelection();
        }

        $alreadyVoted = $poll->hasMemberVoted($member->id);
        if ($alreadyVoted && ! $poll->allow_revote) {
            throw PollVoteException::alreadyVoted();
        }

        DB::transaction(function () use ($poll, $member, $optionIds, $alreadyVoted): void {
            if ($alreadyVoted) {
                $poll->votes()->where('member_id', $member->id)->delete();
            }
            foreach ($optionIds as $optionId) {
                PollVote::create([
                    'poll_id' => $poll->id,
                    'member_id' => $member->id,
                    'poll_option_id' => $optionId,
                ]);
            }
        });
    }
}
```

- [ ] **Step 5: Run, expect pass.** `php artisan test --filter=PollVoteServiceTest` → PASS.

- [ ] **Step 6: Commit.**

```bash
git add app/Services/Voting/PollVoteService.php app/Exceptions/Voting/PollVoteException.php tests/Unit/Services/Voting/PollVoteServiceTest.php
git commit -m "feat(voting): PollVoteService with eligibility, max_selections, revote rules"
```

---

## PHASE B — Web API (parallel with C, after A)

### Task B1: API resources

**Files:**
- Create: `app/Http/Resources/Api/V1/Voting/PollResource.php`, `PollOptionResource.php`

> Mirror `app/Http/Resources/Api/V1/Loans/LoanResource.php` style. Results fields are conditionally included by the controller (see B2/B3), not the resource, to keep the resource dumb.

- [ ] **Step 1: `PollOptionResource`:**

```php
<?php

namespace App\Http\Resources\Api\V1\Voting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PollOptionResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'sort_order' => (int) $this->sort_order,
            // votes_count injected by controller when results are visible:
            'votes_count' => $this->whenNotNull($this->votes_count ?? null),
        ];
    }
}
```

- [ ] **Step 2: `PollResource`:**

```php
<?php

namespace App\Http\Resources\Api\V1\Voting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PollResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'max_selections' => (int) $this->max_selections,
            'allow_revote' => (bool) $this->allow_revote,
            'opens_at' => optional($this->opens_at)?->toIso8601String(),
            'closes_at' => optional($this->closes_at)?->toIso8601String(),
        ];
    }
}
```

- [ ] **Step 3: Commit.**

```bash
git add app/Http/Resources/Api/V1/Voting/
git commit -m "feat(voting): API resources for polls and options"
```

---

### Task B2: `PollController` index + show + routes

**Files:**
- Create: `app/Http/Controllers/Api/V1/Voting/PollController.php`
- Modify: `routes/tenant-api.php` (add `module:voting` group)
- Test: `tests/Feature/Api/V1/Voting/PollApiTest.php`

> Use the tenant-API test pattern: in `setUp`, `withoutMiddleware` the central-domain guards + tenancy init, set `AppSetting modules.voting => true`, `Settings::flushCache()`. Mirror `tests/Feature/Api/V1/Loans/LoanApiTest.php`.

- [ ] **Step 1: Write failing API tests:**

```php
<?php

namespace Tests\Feature\Api\V1\Voting;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use App\Support\Settings\Settings; // adjust to real facade/class
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
// + tenant test setup trait

class PollApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // withoutMiddleware central-domain guards + tenancy init (copy from LoanApiTest)
        AppSetting::query()->updateOrCreate(['key' => 'modules.voting'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function actingMember(): Member
    {
        $user = User::factory()->create(['is_active' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        Sanctum::actingAs($user);
        return $member;
    }

    public function test_index_lists_published_polls_with_cursor_meta(): void
    {
        $this->actingMember();
        $poll = Poll::factory()->create(['status' => 'published', 'audience_filters' => ['broadcast' => true]]);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        $this->getJson('/api/v1/polls')
            ->assertOk()
            ->assertJsonStructure(['data' => ['items'], 'meta' => ['cursors' => ['next', 'prev']]])
            ->assertJsonPath('data.items.0.has_voted', false);
    }

    public function test_show_hides_results_until_member_votes(): void
    {
        $member = $this->actingMember();
        $poll = Poll::factory()->create(['status' => 'published', 'audience_filters' => ['broadcast' => true]]);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        $res = $this->getJson("/api/v1/polls/{$poll->id}")->assertOk();
        $res->assertJsonPath('data.results_visible', false);
        $this->assertNull($res->json('data.options.0.votes_count'));
    }
}
```

- [ ] **Step 2: Run, expect fail.** `php artisan test --filter=PollApiTest` → FAIL (routes 404 / no controller).

- [ ] **Step 3: Implement `PollController` index + show:**

```php
<?php

namespace App\Http\Controllers\Api\V1\Voting;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Voting\PollOptionResource;
use App\Http\Resources\Api\V1\Voting\PollResource;
use App\Models\Poll;
use App\Services\Audience\AudienceResolver;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PollController extends Controller
{
    public function __construct(private readonly AudienceResolver $audience) {}

    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;
        if (! $member) {
            return ApiResponse::success(['items' => []], ['cursors' => ['next' => null, 'prev' => null]]);
        }

        $page = Poll::query()
            ->whereIn('status', ['published', 'closed'])
            ->orderByDesc('published_at')->orderByDesc('id')
            ->cursorPaginate($request->integer('page_size', 20));

        $items = collect($page->items())
            ->filter(fn (Poll $p) => $this->audience->includes($p->audience_filters ?? [], (int) $user->id))
            ->map(function (Poll $p) use ($member): array {
                $hasVoted = $p->hasMemberVoted($member->id);
                $resultsVisible = $hasVoted || $p->status === 'closed';
                return array_merge((new PollResource($p))->resolve(), [
                    'has_voted' => $hasVoted,
                    'results_visible' => $resultsVisible,
                    'total_votes' => $resultsVisible ? $p->totalVotes() : null,
                ]);
            })->values()->all();

        return ApiResponse::success(
            ['items' => $items],
            ['cursors' => ['next' => $page->nextCursor()?->encode(), 'prev' => $page->previousCursor()?->encode()]]
        );
    }

    public function show(Poll $poll): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;
        if (! $member || ! $this->audience->includes($poll->audience_filters ?? [], (int) $user->id)) {
            return ApiResponse::error('FORBIDDEN', 'You are not eligible for this poll.', [], 403);
        }

        return ApiResponse::success($this->detailPayload($poll, $member));
    }

    /** @return array<string,mixed> Shared by show() and vote(). */
    public function detailPayload(Poll $poll, $member): array
    {
        $poll->load('options');
        $hasVoted = $poll->hasMemberVoted($member->id);
        $resultsVisible = $hasVoted || $poll->status === 'closed';
        $tally = $resultsVisible ? $poll->tally() : [];

        $mySelection = $poll->votes()
            ->where('member_id', $member->id)
            ->pluck('poll_option_id')->map(fn ($v) => (int) $v)->all();

        $options = $poll->options->map(function ($o) use ($resultsVisible, $tally): array {
            $arr = (new PollOptionResource($o))->resolve();
            $arr['votes_count'] = $resultsVisible ? (int) ($tally[$o->id] ?? 0) : null;
            return $arr;
        })->all();

        return [
            'poll' => array_merge((new PollResource($poll))->resolve(), [
                'is_open' => $poll->isOpen(),
            ]),
            'options' => $options,
            'is_eligible' => true,
            'my_selection' => $mySelection,
            'has_voted' => $hasVoted,
            'results_visible' => $resultsVisible,
            'total_votes' => $resultsVisible ? $poll->totalVotes() : null,
        ];
    }
}
```

- [ ] **Step 4: Add routes** to `routes/tenant-api.php` inside the v1 group (mirror the loans block placement):

```php
use App\Http\Controllers\Api\V1\Voting\PollController;
use App\Http\Controllers\Api\V1\Voting\PollVoteController;

Route::middleware('module:voting')->group(function (): void {
    Route::get('polls', [PollController::class, 'index'])->name('api.v1.polls.index');
    Route::get('polls/{poll}', [PollController::class, 'show'])->name('api.v1.polls.show');
    Route::post('polls/{poll}/vote', [PollVoteController::class, 'store'])->name('api.v1.polls.vote');
});
```

- [ ] **Step 5: Run, expect pass.** `php artisan test --filter=PollApiTest` → PASS (the two B2 tests).

- [ ] **Step 6: Commit.**

```bash
git add app/Http/Controllers/Api/V1/Voting/PollController.php routes/tenant-api.php tests/Feature/Api/V1/Voting/PollApiTest.php
git commit -m "feat(voting): polls index+show API with results-after-vote gating"
```

---

### Task B3: Vote endpoint

**Files:**
- Create: `app/Http/Controllers/Api/V1/Voting/PollVoteController.php`
- Create: `app/Http/Requests/Api/V1/Voting/CastVoteRequest.php`
- Test: add to `tests/Feature/Api/V1/Voting/PollApiTest.php`

- [ ] **Step 1: Add failing vote tests** to `PollApiTest`:

```php
public function test_member_can_vote_and_then_sees_results(): void
{
    $member = $this->actingMember();
    $poll = \App\Models\Poll::factory()->create(['status' => 'published', 'audience_filters' => ['broadcast' => true]]);
    $opts = \App\Models\PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

    $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
        ->assertOk()
        ->assertJsonPath('data.results_visible', true)
        ->assertJsonPath('data.my_selection.0', $opts[0]->id)
        ->assertJsonPath('data.options.0.votes_count', 1);
}

public function test_ineligible_member_cannot_vote(): void
{
    $member = $this->actingMember();
    $poll = \App\Models\Poll::factory()->create(['status' => 'published', 'audience_filters' => ['user_ids' => [-1]]]);
    $opts = \App\Models\PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

    $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
        ->assertStatus(403);
}

public function test_cannot_vote_on_closed_poll(): void
{
    $this->actingMember();
    $poll = \App\Models\Poll::factory()->create(['status' => 'closed', 'audience_filters' => ['broadcast' => true]]);
    $opts = \App\Models\PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

    $this->postJson("/api/v1/polls/{$poll->id}/vote", ['option_ids' => [$opts[0]->id]])
        ->assertStatus(422);
}
```

- [ ] **Step 2: Run, expect fail.** → FAIL.

- [ ] **Step 3: Implement `CastVoteRequest`:**

```php
<?php

namespace App\Http\Requests\Api\V1\Voting;

use Illuminate\Foundation\Http\FormRequest;

class CastVoteRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'option_ids' => ['required', 'array', 'min:1'],
            'option_ids.*' => ['integer'],
        ];
    }
}
```

- [ ] **Step 4: Implement `PollVoteController`** (maps `PollVoteException` to status codes; 403 for ineligibility, 422 otherwise):

```php
<?php

namespace App\Http\Controllers\Api\V1\Voting;

use App\Exceptions\Voting\PollVoteException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Voting\CastVoteRequest;
use App\Models\Poll;
use App\Services\Audience\AudienceResolver;
use App\Services\Voting\PollVoteService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PollVoteController extends Controller
{
    public function __construct(
        private readonly PollVoteService $service,
        private readonly AudienceResolver $audience,
    ) {}

    public function store(CastVoteRequest $request, Poll $poll): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;
        if (! $member) {
            return ApiResponse::error('FORBIDDEN', 'Member account required.', [], 403);
        }

        try {
            $this->service->castVote($poll, $member, $request->input('option_ids', []));
        } catch (PollVoteException $e) {
            $status = str_contains(strtolower($e->getMessage()), 'eligible') ? 403 : 422;
            $code = $status === 403 ? 'FORBIDDEN' : 'VOTE_REJECTED';
            return ApiResponse::error($code, $e->getMessage(), [], $status);
        }

        $detail = app(PollController::class)->detailPayload($poll->fresh('options'), $member);
        return ApiResponse::success($detail);
    }
}
```

- [ ] **Step 5: Run, expect pass.** `php artisan test --filter=PollApiTest` → all PASS.

- [ ] **Step 6: Commit.**

```bash
git add app/Http/Controllers/Api/V1/Voting/PollVoteController.php app/Http/Requests/Api/V1/Voting/CastVoteRequest.php tests/Feature/Api/V1/Voting/PollApiTest.php
git commit -m "feat(voting): cast-vote endpoint with eligibility + state guards"
```

---

### Task B4: API tester seeder entries (mandatory)

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

> `feedback_api_tester_sync`: every `/api/v1/*` add must update this seeder in the same change. Mirror the loans entries (search `api/v1/loans`).

- [ ] **Step 1: Append three entries** (GET polls, GET polls/{poll}, POST polls/{poll}/vote) with descriptions + a success fixture each, following the existing entry shape.

- [ ] **Step 2: Verify the seeder runs:**

Run: `php artisan db:seed --class=ApiEndpointDescriptionsSeeder`
Expected: no errors; descriptions present for the three URIs.

- [ ] **Step 3: Commit.**

```bash
git add database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "docs(voting): API tester descriptions for polls endpoints"
```

---

### Task B5: Surface `voting` in `meta/config` ModuleFlags

**Files:**
- Modify: the meta/config builder that emits module flags (find it: `grep -rn "announcement_banner\|announcementBanner\|gps_tracking" app/Http app/Services` — it's where the `/api/v1/meta/config` modules object is assembled)
- Test: the existing meta/config test (add a `voting` assertion) or a new one.

- [ ] **Step 1: Add `voting` to the emitted modules map** keyed to `Settings::isModuleEnabled('voting')` (match how siblings like `chats`/`announcement_banner` are emitted — same casing the app expects; the mobile `ModuleFlags` parser in Task D1 must read the same key).

- [ ] **Step 2: Add/extend a test** asserting `meta/config` returns `voting => true` when `modules.voting` is enabled.

Run: `php artisan test --filter=MetaConfig` (or the real test name)
Expected: PASS.

- [ ] **Step 3: Commit.**

```bash
git add <meta config builder file> <meta config test>
git commit -m "feat(voting): expose voting flag in meta/config for client gating"
```

---

## PHASE C — Web admin + notifications (parallel with B, after A)

> All admin UI uses theme tokens only (`text-text`, `text-text-muted`, `border-border`, `bg-brand-primary`), sharp edges, no `dark:` (`feedback_tenant_admin_design_tokens`). Mirror `app/Livewire/Admin/Loans/*` + `resources/views/livewire/admin/loans/*` for structure, layout, pagination, and Blade idioms. Routes mirror the loans block in `routes/tenant-web.php`.

### Task C1: `PollList` Livewire + view + route

**Files:**
- Create: `app/Livewire/Admin/Voting/PollList.php`
- Create: `resources/views/livewire/admin/voting/poll-list.blade.php`
- Modify: `routes/tenant-web.php` (add `module:voting` admin group + `admin/voting` route → PollList)
- Test: `tests/Feature/Voting/PollListTest.php`

- [ ] **Step 1: Failing test** — asserts the page renders for an admin with `voting.view` and lists a poll's title + status; mirror a loans Livewire feature test (`Livewire::test(PollList::class)->assertSee($poll->title)`).
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement `PollList`** (extends `Livewire\Component`, `WithPagination`; properties `$search`, `$status` with `$queryString`; `render()` returns `view(...)->layout('layouts.dashboard')` querying `Poll::query()` with search/status filters, paginated; expose `audienceCount(Poll)` via injected `AudienceResolver` for the table column).
- [ ] **Step 4: Implement the Blade** — header bar (title + "New poll" button → `admin/voting/create`), filter row, table (title, status badge, audience size, total votes, opens/closes, action links: edit / results / publish / close / delete). Theme tokens, sharp edges.
- [ ] **Step 5: Add route** under the `module:voting` admin group with permission middleware (`admin.permission:voting.view`).
- [ ] **Step 6: Run → PASS. Commit.**

```bash
git add app/Livewire/Admin/Voting/PollList.php resources/views/livewire/admin/voting/poll-list.blade.php routes/tenant-web.php tests/Feature/Voting/PollListTest.php
git commit -m "feat(voting): admin poll list page"
```

---

### Task C2: `PollForm` (create/edit) with options repeater + audience picker

**Files:**
- Create: `app/Livewire/Admin/Voting/PollForm.php`
- Create: `resources/views/livewire/admin/voting/poll-form.blade.php`
- Modify: `routes/tenant-web.php` (create + edit routes)
- Test: `tests/Feature/Voting/PollFormTest.php`

- [ ] **Step 1: Failing tests** — (a) saving a draft persists title + options; (b) publishing sets `status=published`, `published_at`, and dispatches the open-poll notification (assert via `Notification`/dispatcher fake or by asserting a `Notification` row / a `NotificationDispatcher` spy — match how loans/notice tests assert dispatch).
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement `PollForm`** with properties:
  - `?int $pollId`, `string $title`, `?string $description`, `int $maxSelections = 1`, `bool $allowRevote = false`, `?string $opensAt`, `?string $closesAt`.
  - `array $options = [['label' => '']]` repeater with `addOption()`, `removeOption($i)`, `moveOption($i,$dir)`.
  - Audience (subset of the notice vocabulary): `bool $broadcastAll = true`, `array $audienceMembershipStatuses = []`, `array $audienceMembershipTypeIds = []`, `array $audienceUserIds = []` (+ user search like NoticeForm's `performUserSearch()`), and a computed `eligibleCount` via `AudienceResolver::count(buildAudienceFilters())`.
  - `buildAudienceFilters(): array` → returns `['broadcast'=>true]` when broadcastAll, else assembles the chosen keys (`membership_status`, `membership_type_ids`, `user_ids`).
  - `saveDraft()` and `publish()`; both upsert poll + sync options (delete-and-recreate or diff). `publish()` sets `status=published`, `published_at=now()`, then calls the notifier from Task C5.
  - **datetime handling:** parse `opensAt`/`closesAt` from the admin's local (Asia/Kathmandu) before storing UTC (`feedback_datetime_local_kathmandu`).
- [ ] **Step 4: Implement Blade** — title, description textarea, options repeater (add/remove/reorder), `max_selections` number, `allow_revote` toggle, schedule inputs, audience picker section with live "~N eligible members", Save-draft + Publish buttons. Theme tokens, sharp edges, no Alpine assumptions beyond what Livewire ships in admin.
- [ ] **Step 5: Add create + edit routes** under the `module:voting` group with `admin.permission:voting.create`/`voting.update`.
- [ ] **Step 6: Run → PASS. Commit.**

```bash
git add app/Livewire/Admin/Voting/PollForm.php resources/views/livewire/admin/voting/poll-form.blade.php routes/tenant-web.php tests/Feature/Voting/PollFormTest.php
git commit -m "feat(voting): admin poll create/edit with options + audience picker"
```

---

### Task C3: `PollResults` (anonymous dashboard)

**Files:**
- Create: `app/Livewire/Admin/Voting/PollResults.php`
- Create: `resources/views/livewire/admin/voting/poll-results.blade.php`
- Modify: `routes/tenant-web.php` (results route)
- Test: `tests/Feature/Voting/PollResultsTest.php`

- [ ] **Step 1: Failing test** — given a poll with votes, the page shows each option's count and the total, and (critical) does NOT expose any member identity; assert percentages computed correctly and that no member name/email appears.
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement `PollResults`** — loads poll + `tally()` + `totalVotes()` + `AudienceResolver::count()` for turnout; passes only aggregate numbers to the view.
- [ ] **Step 4: Implement Blade** — bar per option (count + %), total votes, turnout = total/eligible. Theme tokens. No per-member table.
- [ ] **Step 5: Route** with `admin.permission:voting.view_results`.
- [ ] **Step 6: Run → PASS. Commit.**

```bash
git add app/Livewire/Admin/Voting/PollResults.php resources/views/livewire/admin/voting/poll-results.blade.php routes/tenant-web.php tests/Feature/Voting/PollResultsTest.php
git commit -m "feat(voting): anonymous poll results dashboard"
```

---

### Task C4: Admin nav + publish/close actions

**Files:**
- Modify: the admin sidebar/menu source (find how loans appears in the admin nav — `grep -rn "admin/loans\|loans" resources/views/.../nav* app/...`) to add a `voting` entry gated by `module:voting` + `voting.view`.
- Add `publish(Poll)` / `close(Poll)` actions (in `PollList` or dedicated methods) wired to the table action links from C1.

- [ ] **Step 1:** Add the nav entry mirroring loans (icon + label + route + module/permission gate).
- [ ] **Step 2:** Implement `close()` (status→closed, `closed_at=now()`) and ensure `publish()` path (C2) is reachable from the list too. Add a small Livewire test asserting close flips status.
- [ ] **Step 3: Run → PASS. Commit.**

```bash
git add <nav file> app/Livewire/Admin/Voting/PollList.php tests/Feature/Voting/PollListTest.php
git commit -m "feat(voting): admin nav entry + publish/close actions"
```

---

### Task C5: Open-poll notification

**Files:**
- Create: `app/Services/Voting/PollNotifier.php` (thin wrapper over `NotificationDispatcher`)
- Test: `tests/Feature/Voting/PollNotificationTest.php`

- [ ] **Step 1: Failing test** — publishing a poll with `broadcast` audience dispatches a `poll.opened` notification (IN_APP|PUSH) to eligible users with the poll link. Assert via the same mechanism loans/notice tests use.
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement `PollNotifier::notifyOpened(Poll $poll)`** calling `NotificationDispatcher::dispatch([...])` with `type=poll.opened`, `topic=voting`, bilingual title/body, `link` to the poll, `channel_mask=IN_APP|PUSH`, audience = `$poll->audience_filters`. Call it from `PollForm::publish()` (and from list `publish()`).
- [ ] **Step 4: Run → PASS. Commit.**

```bash
git add app/Services/Voting/PollNotifier.php app/Livewire/Admin/Voting/PollForm.php tests/Feature/Voting/PollNotificationTest.php
git commit -m "feat(voting): notify eligible members when a poll opens"
```

---

### Task C6: Auto-close console command

**Files:**
- Create: `app/Console/Commands/Voting/CloseDuePollsCommand.php`
- Modify: the scheduler (`routes/console.php` or `app/Console/Kernel.php` — match where loans commands are scheduled)
- Test: `tests/Feature/Voting/CloseDuePollsCommandTest.php`

- [ ] **Step 1: Failing test** — a published poll with `closes_at` in the past becomes `closed` (with `closed_at`) after the command runs; one with a future `closes_at` stays published.
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement the command** (`signature = voting:close-due`) iterating tenants (mirror how `loans` commands iterate tenants/`$tenant->run()` per `reference_prod_tenant_db_naming`), closing due polls. Register on the scheduler (e.g. hourly).
- [ ] **Step 4: Run → PASS. Commit.**

```bash
git add app/Console/Commands/Voting/CloseDuePollsCommand.php <scheduler file> tests/Feature/Voting/CloseDuePollsCommandTest.php
git commit -m "feat(voting): auto-close polls past their close time"
```

---

## PHASE D — NCDA mobile (parallel; ncda worktree)

> Working dir: the ncda worktree. Mirror `lib/features/recall/` for feature structure, repository/BLoC patterns, and page idioms. Run `flutter pub get` first; baseline `flutter analyze` + `flutter test` must be clean before changes.

### Task D0: Mobile baseline

- [ ] **Step 1:** `flutter pub get` in the ncda worktree.
- [ ] **Step 2:** `flutter analyze` and `flutter test` → record clean baseline. If pre-existing failures, report before continuing.

### Task D1: `ModuleFlags.voting`

**Files:**
- Modify: `lib/core/meta/models/meta_config.dart` (add `voting` field + parse + copyWith/equality if present)
- Test: `test/core/meta/meta_config_test.dart` (or create) asserting `voting` parses from the modules JSON key emitted by Task B5.

- [ ] **Step 1: Failing test** — `ModuleFlags.fromJson({'voting': true}).voting == true`, default false when absent. (Match the exact JSON key B5 emits.)
- [ ] **Step 2: Run → FAIL.** `flutter test test/core/meta/meta_config_test.dart`
- [ ] **Step 3: Add `final bool voting;`** to `ModuleFlags`, parse in `fromJson` (`json['voting'] == true`), default false, include in any `copyWith`/`props`.
- [ ] **Step 4: Run → PASS. Commit.**

```bash
git add lib/core/meta/models/meta_config.dart test/core/meta/meta_config_test.dart
git commit -m "feat(voting): parse voting module flag from meta config"
```

### Task D2: Models (poll, poll_option, poll_results)

**Files:**
- Create: `lib/features/voting/data/models/poll.dart`, `poll_option.dart`
- Test: `test/features/voting/poll_model_test.dart`

> Models must match the API shapes from Tasks B2/B3 exactly: `Poll` (id, title, description, status, maxSelections, allowRevote, opensAt, closesAt, isOpen, hasVoted, resultsVisible, totalVotes, options, mySelection), `PollOption` (id, label, sortOrder, votesCount?).

- [ ] **Step 1: Failing test** parsing a sample detail payload (copy the JSON shape returned by `detailPayload`) into `Poll` with options + `mySelection` + nullable `votesCount`.
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement immutable models** with `fromJson` mirroring `recall_notice.dart` idioms (null-safety, int/bool coercion).
- [ ] **Step 4: Run → PASS. Commit.**

```bash
git add lib/features/voting/data/models/ test/features/voting/poll_model_test.dart
git commit -m "feat(voting): poll + option models"
```

### Task D3: Repository (abstract + impl)

**Files:**
- Create: `lib/features/voting/data/repositories/voting_repository.dart` (abstract), `voting_repository_impl.dart`
- Test: `test/features/voting/voting_repository_test.dart` (mock `HttpApiClient`)

- [ ] **Step 1: Failing test** — `listPolls()` parses `data.items` + `meta.cursors`; `showPoll(id)` parses `data` into `Poll`; `vote(id, ids)` posts `{option_ids: [...]}` and returns the updated `Poll`.
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement** abstract + impl mirroring `recall_repository(_impl).dart` (envelope parser usage, `ApiFailure` propagation).
- [ ] **Step 4: Run → PASS. Commit.**

```bash
git add lib/features/voting/data/repositories/ test/features/voting/voting_repository_test.dart
git commit -m "feat(voting): voting repository (list/show/vote)"
```

### Task D4: BLoCs + cast-vote cubit

**Files:**
- Create: `lib/features/voting/presentation/bloc/poll_list/{poll_list_bloc,poll_list_event,poll_list_state}.dart`
- Create: `lib/features/voting/presentation/bloc/poll_detail/{...}.dart`
- Create: `lib/features/voting/presentation/cubit/cast_vote_cubit.dart`
- Test: `test/features/voting/poll_list_bloc_test.dart`, `cast_vote_cubit_test.dart` (bloc_test)

- [ ] **Step 1: Failing bloc tests** — list bloc emits loading→loaded (with cursor paging); cast-vote cubit emits submitting→success(updatedPoll)/failure. Mirror `recall` `bloc_test` usage.
- [ ] **Step 2: Run → FAIL.**
- [ ] **Step 3: Implement** blocs/cubit over the repository.
- [ ] **Step 4: Run → PASS. Commit.**

```bash
git add lib/features/voting/presentation/bloc/ lib/features/voting/presentation/cubit/ test/features/voting/*bloc_test.dart test/features/voting/*cubit_test.dart
git commit -m "feat(voting): poll list/detail blocs + cast-vote cubit"
```

### Task D5: Pages (list + detail/vote/results)

**Files:**
- Create: `lib/features/voting/presentation/pages/poll_list_page.dart`, `poll_detail_page.dart`

- [ ] **Step 1: Implement `PollListPage`** — `BlocProvider(PollListBloc..add(Load))`, list with Open/Closed badges + "Voted" indicator, pull-to-refresh, cursor paging, tap → `context.push('/voting/$id')`. Use `AppColors` + `LayoutInsets`.
- [ ] **Step 2: Implement `PollDetailPage`** — question + options as radios (single) or checkboxes capped at `maxSelections` (multi); Vote button → `CastVoteCubit`; on success or when `resultsVisible`, show result bars (count + %); already-voted/closed → read-only results; ineligible → friendly empty state. Devanagari via theme font.
- [ ] **Step 3: Widget smoke test** (optional but preferred) — `test/features/voting/poll_detail_page_test.dart` pumping the page with a fake cubit, asserting options render and tapping Vote calls the cubit.
- [ ] **Step 4:** `flutter analyze` clean. **Commit.**

```bash
git add lib/features/voting/presentation/pages/ test/features/voting/poll_detail_page_test.dart
git commit -m "feat(voting): poll list + detail/vote/results pages"
```

### Task D6: Routes + home tile gating + l10n

**Files:**
- Modify: `lib/app/router/app_router.dart` (add `/voting` + `/voting/:id`)
- Modify: `lib/features/home/widgets/home_shortcuts_section.dart` (gated tile)
- Modify: `lib/l10n/arb/app_en.arb`, `lib/l10n/arb/app_ne.arb`

- [ ] **Step 1: Add routes** `GoRoute('/voting' → PollListPage)` and `GoRoute('/voting/:id' → PollDetailPage(id: ...))` mirroring existing route declarations.
- [ ] **Step 2: Add the gated home tile** in `home_shortcuts_section.dart`: only when `context.read<ThemeCubit>().state.config?.modules.voting ?? false`, push a `_TileData`/`_QuickLinkTile` with `Icons.how_to_vote_rounded`, `l10n.homeShortcutVoting`, a brand color, `onTap: () => context.push('/voting')`.
- [ ] **Step 3: Add l10n keys** to both ARB files (`homeShortcutVoting` = "Voting"/"मतदान", plus list/detail/vote/results/closed/voted/ineligible strings), then run `flutter gen-l10n`.
- [ ] **Step 4:** `flutter analyze` clean; `flutter test`. **Commit.**

```bash
git add lib/app/router/app_router.dart lib/features/home/widgets/home_shortcuts_section.dart lib/l10n/arb/app_en.arb lib/l10n/arb/app_ne.arb lib/l10n/gen/
git commit -m "feat(voting): route, gated home tile, and localization"
```

### Task D7: Notification deep-link routing

**Files:**
- Modify: `lib/core/notifications/notification_router.dart`
- Test: extend the notification routing test if one exists.

- [ ] **Step 1:** Handle `type == 'poll.opened'` → resolve poll id from payload (`data['poll_id']` or parse from `link`) → route `/voting/{id}`.
- [ ] **Step 2:** `flutter analyze` clean. **Commit.**

```bash
git add lib/core/notifications/notification_router.dart
git commit -m "feat(voting): deep-link poll.opened notifications to the poll"
```

---

## PHASE E — Integration, review, deploy, verify, cleanup (orchestrator)

### Task E1: Full web suite + push branch
- [ ] Run the **entire** web test suite in the worktree → all green (especially notification regression from A4).
- [ ] Push: `git push -u origin feature/voting-module` (explicit refspec; never bare `git push`).

### Task E2: Full mobile checks + push branch
- [ ] `flutter analyze` + `flutter test` clean in the ncda worktree.
- [ ] Push: `git push -u origin feature/voting-module`.

### Task E3: Adversarial review gate (REQUIRED before merge)
- [ ] Dispatch a code-review agent over each repo's diff (`git diff origin/main...feature/voting-module`). Confirm: anonymity never leaks member↔choice anywhere; eligibility uses `user_id`; `AudienceResolver` extraction preserved notification behavior; module gating correct on all routes; theme tokens; datetime tz handling; no `git add -A` artifacts. Fix findings, re-test.

### Task E4: Merge/deploy gate (CONFIRM WITH USER — hits production)
- [ ] Open PRs (web + ncda). Confirm CI `mergeable: MERGEABLE` (UNSTABLE is non-blocking per `feedback_ci_unstable_non_blocking`).
- [ ] On approval: merge web → `main`; deploy (ff `production`→`main`, `build-and-deploy.sh`); run tenant migration on prod; enable `voting` for the NCDA tenant via module management; verify `meta/config` returns `voting:true` and `/api/v1/polls` responds on ncda.fewaoms.com.
- [ ] Merge ncda → `main`.

### Task E5: Emulator verification (NCDA)
- [ ] `adb devices`; reuse the booted AVD (never spawn a second — `feedback_emulator_reuse_running_avd`). Launch via `~/bin/code_4` (production flavor).
- [ ] Verify: tile hidden when module off → enable → tile visible → list → vote → results-after-vote → multi-select cap → re-vote toggle → closed read-only → ineligible state → notification tap deep-link.
- [ ] Fix any issues (new subagent), re-test.

### Task E6: Sync + cleanup (no leftovers)
- [ ] Sync local `main` to remote in both repos (ff-only).
- [ ] Remove both worktrees + delete `feature/voting-module` branches (local + remote) once merged & verified.
- [ ] Confirm `git worktree list` shows no voting worktrees and `git branch` shows no leftover voting branch in either repo.

---

## Self-Review (against spec)

- **Spec §3.1 manifest** → A1. **§3.2 tables** → A2. **§3.3 models** → A3. **§3.4 AudienceResolver** → A4; **PollVoteService** → A5. **§3.5 API (3 endpoints + seeder)** → B1–B4. **client gating flag** → B5. **§3.6 admin (List/Form/Results + nav + audience picker + eligible count)** → C1–C4. **§3.7 notifications + close cron** → C5, C6. **§4 mobile (gating, models, repo, blocs, pages, routing, l10n, notif)** → D1–D7. **§5 delivery** → E. **§6 out-of-scope** honored (no elections/motions, anonymous-only, resolver-only sharing, mobile-only voting, no region/category dims, no always-live/closing-soon).
- **Placeholder scan:** UI-heavy tasks (C1–C4, D5) intentionally use "mirror sibling + explicit deltas/signatures" rather than reproducing framework boilerplate blind — the named sibling files are the authoritative source and the deltas (properties, methods, fields) are spelled out. Core logic (models, migrations, services, controllers, resources, request, exception, command signature) has complete code.
- **Type consistency:** `audience_filters` (array cast) ↔ `AudienceResolver::*(array $filters)` ↔ `Poll->audience_filters`. `includes(filters, userId:int)` called with `$member->user_id` in both service and controllers. `detailPayload()` defined in B2, reused in B3. `ModuleFlags.voting` (D1) ↔ meta/config key (B5) must match — called out explicitly in both tasks. Mobile `Poll`/`PollOption` fields (D2) mirror the API payload (B2/B3).
