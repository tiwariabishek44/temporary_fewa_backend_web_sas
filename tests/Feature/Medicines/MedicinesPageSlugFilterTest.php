<?php

namespace Tests\Feature\Medicines;

use App\Http\Controllers\Frontend\MedicinesPageController;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Systemic;
use App\Models\Therapeutic;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The public medicines page filters on SLUGS (`?therapeutic=`, `?systemic=`), never
 * on database ids — a sequential PK in a shareable, bookmarkable, indexable public
 * URL is both an enumeration surface and meaningless once the row moves environments.
 *
 * `?therapeutic_id=` / `?systemic_id=` stay accepted so bookmarked and
 * already-crawled URLs keep resolving; the page itself no longer emits them.
 *
 * ## REWRITTEN FOR THE WAVE-3 GENERIC-FIRST FLIP (spec §9)
 * `/medicines` used to list BRANDS; it now lists GENERICS. Two consequences this
 * file records, because both look like deletions:
 *
 *   1. **`?unit=` is gone from this page.** A unit (Tablet/Strip/Box) is a fact
 *      about a BRAND's price row (§5.1 — a dispensing unit), so it cannot filter a
 *      library of molecules. The dimension retired WITH the brand list it belonged
 *      to; it still exists on the API's brand list, where it means something, and
 *      its slug-vs-id contract is pinned there rather than here.
 *   2. **`?systemic=` is new**, and `?therapeutic=` survives the flip unchanged —
 *      both are generic-level facts, and the DIMS tree is the natural axis of a
 *      generic library.
 *
 * The slug-canonical / id-alias / slug-wins contract itself is UNCHANGED and is
 * still pinned below, on the two filters that survived. That contract is the point
 * of this file — the flip must not be an excuse to lose it.
 *
 * Tenant routes 404 without tenant context locally, so — as in DraftExclusionTest —
 * the controller action is exercised directly.
 */
class MedicinesPageSlugFilterTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<int, string> */
    private function names(string $uri): array
    {
        $view = app(MedicinesPageController::class)->index(Request::create($uri, 'GET'));

        return $view->getData()['generics']->pluck('name')->all();
    }

    private function classedGeneric(Therapeutic $therapeutic, string $name): Generic
    {
        // Must go through the pivot: a class-less generic makes the whereHas a no-op
        // that filters nothing while still looking correct.
        return Generic::factory()->withTherapeutics($therapeutic)->create(['name' => $name]);
    }

    public function test_filter_by_therapeutic_slug(): void
    {
        $sys = Systemic::factory()->create();
        $wanted = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'loop-diuretics']);
        $other = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'antihistamines']);

        $this->classedGeneric($wanted, 'Furosemide');
        $this->classedGeneric($other, 'Cetirizine');

        $this->assertSame(['Furosemide'], $this->names('/medicines?therapeutic=loop-diuretics'));
    }

    public function test_filter_by_systemic_slug(): void
    {
        $wanted = Systemic::factory()->create(['slug' => 'cardiovascular']);
        $other = Systemic::factory()->create(['slug' => 'respiratory']);

        $this->classedGeneric(Therapeutic::factory()->create(['systemic_id' => $wanted->id]), 'Furosemide');
        $this->classedGeneric(Therapeutic::factory()->create(['systemic_id' => $other->id]), 'Salbutamol');

        $this->assertSame(['Furosemide'], $this->names('/medicines?systemic=cardiovascular'));
    }

    /**
     * §4.1.2: filters match ANY of a generic's classes, not only its primary one —
     * otherwise a drug whose SECOND class is "Antacids" vanishes from the Antacids
     * filter. 291 of the 1,853 DIMS generics carry 2–5 classes, so this is the
     * common case, not an edge one.
     */
    public function test_a_filter_matches_a_non_primary_therapeutic_class(): void
    {
        $sys = Systemic::factory()->create();
        $primary = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'primary-class']);
        $secondary = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'antacids']);

        $generic = Generic::factory()->create(['name' => 'Multi Class']);
        $generic->therapeutics()->attach([
            $primary->id => ['is_primary' => true],
            $secondary->id => ['is_primary' => false],
        ]);

        $this->assertSame(['Multi Class'], $this->names('/medicines?therapeutic=antacids'));
    }

    public function test_an_unknown_slug_returns_no_rows_rather_than_every_row(): void
    {
        $sys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'real-class']);

        $this->classedGeneric($th, 'Only Row');

        // The dangerous failure is degrading to "everything" — the visitor then gets
        // an UNFILTERED list they believe is filtered.
        $this->assertSame([], $this->names('/medicines?therapeutic=no-such-class'));
        $this->assertSame([], $this->names('/medicines?systemic=no-such-system'));
    }

    /**
     * PIN — DO NOT DELETE. Bookmarked/indexed `?therapeutic_id=`/`?systemic_id=` URLs
     * predate the slug switch and must keep resolving.
     */
    public function test_the_deprecated_id_aliases_still_filter(): void
    {
        $sys = Systemic::factory()->create();
        $otherSys = Systemic::factory()->create();
        $th = Therapeutic::factory()->create(['systemic_id' => $sys->id]);
        $otherTh = Therapeutic::factory()->create(['systemic_id' => $otherSys->id]);

        $this->classedGeneric($th, 'In');
        $this->classedGeneric($otherTh, 'Out');

        $this->assertSame(['In'], $this->names('/medicines?therapeutic_id='.$th->id));
        $this->assertSame(['In'], $this->names('/medicines?systemic_id='.$sys->id));
    }

    public function test_the_slug_wins_when_both_the_slug_and_the_deprecated_id_are_sent(): void
    {
        $sys = Systemic::factory()->create();
        $wanted = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'wanted-class']);
        $ignored = Therapeutic::factory()->create(['systemic_id' => $sys->id, 'slug' => 'ignored-class']);

        $this->classedGeneric($wanted, 'Wanted');
        $this->classedGeneric($ignored, 'Ignored');

        $this->assertSame(
            ['Wanted'],
            $this->names('/medicines?therapeutic=wanted-class&therapeutic_id='.$ignored->id),
        );
    }

    /**
     * The <select>s submit slugs, so the selected-option markers the view compares
     * against must be slugs too — including when the request arrived on a legacy
     * `?therapeutic_id=` URL, which must still come back with its option highlighted.
     */
    public function test_the_selected_option_is_a_slug_even_when_the_request_used_a_deprecated_id(): void
    {
        $systemic = Systemic::factory()->create(['slug' => 'cardiovascular']);
        $therapeutic = Therapeutic::factory()->create(['systemic_id' => $systemic->id, 'slug' => 'loop-diuretics']);

        $bySlug = app(MedicinesPageController::class)
            ->index(Request::create('/medicines?systemic=cardiovascular&therapeutic=loop-diuretics', 'GET'))
            ->getData();

        $this->assertSame('cardiovascular', $bySlug['selectedSys']);
        $this->assertSame('loop-diuretics', $bySlug['selectedTher']);

        $byId = app(MedicinesPageController::class)
            ->index(Request::create(
                '/medicines?systemic_id='.$systemic->id.'&therapeutic_id='.$therapeutic->id,
                'GET',
            ))
            ->getData();

        $this->assertSame('cardiovascular', $byId['selectedSys']);
        $this->assertSame('loop-diuretics', $byId['selectedTher']);

        // ...and the option lists must carry the slug the <select> is about to emit.
        $this->assertSame('cardiovascular', $byId['systemics']->firstWhere('id', $systemic->id)->slug);
        $this->assertSame('loop-diuretics', $byId['therapeutics']->firstWhere('id', $therapeutic->id)->slug);
    }

    public function test_no_filter_returns_everything(): void
    {
        Generic::factory()->create(['name' => 'A']);
        Generic::factory()->create(['name' => 'B']);

        $this->assertSame(['A', 'B'], $this->names('/medicines'));
    }

    /**
     * THE FLIP ITSELF. `/medicines` listed brands and now lists generics — so assert
     * the page is ABOUT generics and ships no brand list. Without this, a revert to
     * brand-first would leave every test above green: they would simply filter an
     * empty brand list down to an empty result and assert nothing at all.
     */
    public function test_the_library_lists_generics_not_brands(): void
    {
        $generic = Generic::factory()->create(['name' => 'Montelukast']);
        Medicine::factory()->create([
            'name' => 'Lukast 4mg',
            'generic_id' => $generic->id,
            'status' => Medicine::STATUS_PUBLISHED,
            'is_active' => true,
        ]);

        $data = app(MedicinesPageController::class)->index(Request::create('/medicines', 'GET'))->getData();

        $this->assertArrayHasKey('generics', $data);
        $this->assertArrayNotHasKey('medicines', $data, 'The library is generic-first; it must not ship a brand list.');
        $this->assertSame(['Montelukast'], $data['generics']->pluck('name')->all());
    }
}
