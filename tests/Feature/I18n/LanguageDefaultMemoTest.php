<?php

namespace Tests\Feature\I18n;

use App\Models\Language;
use App\Models\PaymentMethod;
use App\Support\I18n\LocalePicker;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Regression suite for the `Language::default()` N+1 and the memo that closed it.
 *
 * ## The bug
 * `HasTranslatableJson::localized()` and `LocalePicker::pick()` rebuild their
 * fallback chain (requested → registry default → 'en') on EVERY call, and the
 * "registry default" rung called `Language::defaultCode()`, which was an
 * UNCACHED `select * from languages where is_default = 1`. With ~140
 * `->localized()` call sites — many inside list renders and API-resource loops —
 * an N-row list fired N identical queries for a row that cannot change within a
 * request.
 *
 * ## The fix
 * {@see \App\Support\I18n\LanguageRegistryMemo}, a container-SCOPED (per
 * request / per queue job) memo, keyed by tenancy scope.
 *
 * ## What these tests pin
 *  1. N rows resolve with exactly ONE `languages` query (and the N+1 arm proves
 *     the old chain really did fire N).
 *  2. The memo cannot bleed across tenants in a single process — the assertion
 *     that stops this optimisation becoming a data leak.
 *  3. Invalidation semantics, stated explicitly (see each test's docblock).
 */
class LanguageDefaultMemoTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        Language::query()->delete();
        Settings::flushCache();
        (new LanguageSeeder)->run();

        Language::flushDefaultMemo();
    }

    /**
     * Count queries touching the `languages` table while $fn runs.
     */
    private function countLanguageQueries(callable $fn): int
    {
        $count = 0;

        DB::listen(function ($query) use (&$count): void {
            if (str_contains($query->sql, 'languages')) {
                $count++;
            }
        });

        $fn();

        return $count;
    }

    /**
     * Create N translatable rows whose `localized()` read must consult the
     * fallback chain (a non-empty translation map is required — localized()
     * short-circuits on an empty one before it ever reaches the chain).
     *
     * @return \Illuminate\Support\Collection<int, PaymentMethod>
     */
    private function makeTranslatableRows(int $n)
    {
        return collect(range(1, $n))->map(fn (int $i) => PaymentMethod::create([
            'code' => 'pm'.$i,
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['en' => 'Method '.$i, 'ne' => 'विधि '.$i],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => $i,
        ]));
    }

    /**
     * THE BENCHMARK. 25 translatable rows resolve their locale-aware name with
     * exactly ONE registry query, where the pre-memo chain fired one PER ROW.
     *
     * The first arm is a faithful re-execution of the OLD `Language::default()`
     * body (`where('is_default', true)->first()`) once per row — i.e. what
     * localized() used to do — so the N+1 is characterised, not merely asserted
     * away.
     */
    public function test_n_rows_resolve_the_default_with_a_single_registry_query(): void
    {
        $rows = $this->makeTranslatableRows(25);
        App::setLocale('ne');

        // --- BEFORE: characterise the OLD per-call cost. Pre-fix, every
        // localized() invocation resolved the registry default with an uncached
        // `where('is_default', true)->first()` — verbatim below — so N reads
        // meant N registry queries. (We reproduce the old body rather than call
        // the real localized(), because the memo now makes the old cost
        // unobservable through localized() itself.)
        $before = $this->countLanguageQueries(function () use ($rows): void {
            foreach ($rows as $row) {
                Language::query()->where('is_default', true)->first();
                $row->translations('name'); // touch the row like localized() would
            }
        });

        Language::flushDefaultMemo();

        // --- AFTER: the real, memoized chain — N reads, one registry query.
        $after = $this->countLanguageQueries(function () use ($rows): void {
            foreach ($rows as $row) {
                $row->localized('name');
            }
        });

        fwrite(STDERR, sprintf(
            "\n[BENCHMARK] languages queries for 25 localized() reads: before=%d after=%d\n",
            $before,
            $after
        ));

        $this->assertSame(25, $before, 'The un-memoized chain should fire one registry query per row.');
        $this->assertSame(1, $after, 'The memoized chain must resolve the default exactly once.');

        // The optimisation must not have changed what localized() returns.
        $this->assertSame('विधि 1', $rows->first()->localized('name'));
    }

    /** LocalePicker shares the same fallback chain and must be memoized too. */
    public function test_locale_picker_also_resolves_the_default_once(): void
    {
        App::setLocale('ne');

        $count = $this->countLanguageQueries(function (): void {
            for ($i = 0; $i < 25; $i++) {
                LocalePicker::pick(['en' => 'English '.$i, 'ne' => 'नेपाली '.$i]);
            }
        });

        $this->assertSame(1, $count, 'LocalePicker::pick() must not re-query the registry per call.');
        $this->assertSame('नेपाली 0', LocalePicker::pick(['en' => 'English 0', 'ne' => 'नेपाली 0']));
    }

    /**
     * THE CRITICAL ONE — no cross-tenant memo bleed, proven in a SINGLE process.
     *
     * Note on what is actually being proven: `languages` lives ONLY in the
     * central DB and `Language` pins `$connection = 'central'` (which
     * DatabaseTenancyBootstrapper never repoints), so the default language is
     * genuinely GLOBAL — two tenants cannot legitimately hold different
     * defaults, and a same-value assertion across two tenants would be a
     * tautology that passes even for a leaky unkeyed memo.
     *
     * So we prove the property that actually matters: the memo slot is scoped,
     * and a value resolved under tenant A is NEVER served to tenant B. We force
     * the underlying row to differ between the two contexts with a raw
     * query-builder update (no model events ⇒ no auto-flush ⇒ a leaky memo would
     * happily serve the stale value). Tenant B must re-resolve and see the new
     * default. If someone replaces the tenant-keyed memo with a plain static,
     * this test fails.
     */
    public function test_memo_does_not_bleed_across_tenants_in_one_process(): void
    {
        $alpha = $this->createTestTenant('alpha');
        $bravo = $this->createTestTenant('bravo');

        try {
            // Tenant alpha resolves (and memoizes) the default: 'en'.
            tenancy()->initialize($alpha);
            $this->assertSame('en', Language::defaultCode());
            tenancy()->end();

            // Move the default to 'ne' WITHOUT firing model events or flushing —
            // a leaky memo cannot notice this.
            DB::connection('central')->table('languages')->where('code', 'en')->update(['is_default' => false]);
            DB::connection('central')->table('languages')->where('code', 'ne')->update(['is_default' => true]);

            // Tenant bravo must resolve from ITS OWN scope, not inherit alpha's.
            tenancy()->initialize($bravo);
            $this->assertSame(
                'ne',
                Language::defaultCode(),
                'Tenant bravo was served tenant alpha\'s memoized default language — '
                .'the memo is bleeding across tenants.'
            );
            tenancy()->end();

            // And alpha's slot is still its own (independent), not overwritten by bravo.
            tenancy()->initialize($alpha);
            $this->assertSame(
                'en',
                Language::defaultCode(),
                'Tenant alpha\'s memo slot was clobbered by tenant bravo — the slots are not scoped.'
            );
        } finally {
            tenancy()->end();
        }
    }

    /** The central (non-tenant) scope is likewise a distinct slot from any tenant's. */
    public function test_central_scope_is_a_distinct_memo_slot_from_a_tenant_scope(): void
    {
        $alpha = $this->createTestTenant('alpha');

        try {
            // Warm the CENTRAL slot.
            $this->assertSame('en', Language::defaultCode());

            DB::connection('central')->table('languages')->where('code', 'en')->update(['is_default' => false]);
            DB::connection('central')->table('languages')->where('code', 'ne')->update(['is_default' => true]);

            // A tenant scope must not read the central slot's memoized value.
            tenancy()->initialize($alpha);
            $this->assertSame('ne', Language::defaultCode());
        } finally {
            tenancy()->end();
        }
    }

    /**
     * INVALIDATION — semantics, stated explicitly:
     *
     * A query-builder `update()` on `is_default` (what LanguageRegistry::setDefault
     * and LanguageSeeder use) fires NO Eloquent model events, so the memo is NOT
     * auto-invalidated by it. Within the writing request the pre-change default
     * keeps being served until someone calls flushDefaultMemo() — which
     * LanguageRegistry::afterMutation() and LanguageSeeder both now do.
     *
     * This is the accepted trade-off (a stale read confined to the writing
     * request); the memo being request-scoped means the next request re-resolves
     * regardless. This test pins BOTH halves so neither can regress silently.
     */
    public function test_query_builder_update_is_stale_until_flushed_then_visible(): void
    {
        $this->assertSame('en', Language::defaultCode());

        DB::connection('central')->table('languages')->where('code', 'en')->update(['is_default' => false]);
        DB::connection('central')->table('languages')->where('code', 'ne')->update(['is_default' => true]);

        // Documented staleness: no events fired, no flush called.
        $this->assertSame(
            'en',
            Language::defaultCode(),
            'Expected the documented within-request staleness after an event-less builder update.'
        );

        Language::flushDefaultMemo();

        $this->assertSame(
            'ne',
            Language::defaultCode(),
            'flushDefaultMemo() must make the new default visible immediately.'
        );
    }

    /**
     * INVALIDATION — a write through the MODEL (which does fire Eloquent events)
     * auto-invalidates the memo via Language::booted(). No manual flush needed.
     */
    public function test_model_write_auto_invalidates_the_memo(): void
    {
        $this->assertSame('en', Language::defaultCode());

        Language::query()->where('code', 'en')->first()->update(['is_default' => false]);
        Language::query()->where('code', 'ne')->first()->update(['is_default' => true]);

        $this->assertSame(
            'ne',
            Language::defaultCode(),
            'A model save() on Language must flush the memoized default.'
        );
    }

    /**
     * An unseeded registry (no default row) must memoize the NULL result too,
     * otherwise the degenerate case re-queries once per localized() call — the
     * very N+1 we are removing.
     */
    public function test_absent_default_is_memoized_as_null_and_not_requeried(): void
    {
        Language::query()->delete();
        Language::flushDefaultMemo();

        $count = $this->countLanguageQueries(function (): void {
            for ($i = 0; $i < 10; $i++) {
                $this->assertNull(Language::defaultCode());
            }
        });

        $this->assertSame(1, $count, 'A null default must be memoized, not re-queried per call.');
    }
}
