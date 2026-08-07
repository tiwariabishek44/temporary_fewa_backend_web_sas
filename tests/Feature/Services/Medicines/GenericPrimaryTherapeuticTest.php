<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Generic;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\GenericService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The admin GenericForm has ONE therapeutic-class select, but a DIMS generic can
 * carry up to five classes. So the form must be incapable of silently discarding
 * the classes it cannot display — saving through it may only change which class
 * is PRIMARY.
 */
class GenericPrimaryTherapeuticTest extends TestCase
{
    use RefreshDatabase;

    private Therapeutic $a;

    private Therapeutic $b;

    private Therapeutic $c;

    protected function setUp(): void
    {
        parent::setUp();

        $sys = Systemic::query()->create(['name' => 'Sys', 'slug' => 'sys']);

        $this->a = Therapeutic::query()->create(['name' => 'Alpha', 'slug' => 'alpha', 'systemic_id' => $sys->id]);
        $this->b = Therapeutic::query()->create(['name' => 'Beta', 'slug' => 'beta', 'systemic_id' => $sys->id]);
        $this->c = Therapeutic::query()->create(['name' => 'Gamma', 'slug' => 'gamma', 'systemic_id' => $sys->id]);
    }

    public function test_create_with_a_therapeutic_id_writes_it_to_the_pivot_as_primary(): void
    {
        $generic = app(GenericService::class)->create([
            'name'           => 'Newdrug',
            'therapeutic_id' => $this->a->id,
            'is_active'      => true,
        ]);

        $generic->refresh()->load('therapeutics', 'primaryTherapeutic');

        $this->assertCount(1, $generic->therapeutics);
        $this->assertSame('Alpha', $generic->primaryTherapeutic->name);
        $this->assertTrue((bool) $generic->therapeutics->first()->pivot->is_primary);
    }

    public function test_changing_the_primary_class_does_not_detach_the_other_classes(): void
    {
        $generic = Generic::query()->create(['name' => 'Multi', 'slug' => 'multi']);
        $generic->therapeutics()->attach([
            $this->a->id => ['is_primary' => true],
            $this->b->id => ['is_primary' => false],
            $this->c->id => ['is_primary' => false],
        ]);

        // The admin form can only ever send one id. It must not cost the other two.
        app(GenericService::class)->update($generic, ['therapeutic_id' => $this->b->id]);

        $generic->refresh()->load('therapeutics', 'primaryTherapeutic');

        $this->assertCount(3, $generic->therapeutics, 'Saving the form must not drop the classes it could not show.');
        $this->assertSame('Beta', $generic->primaryTherapeutic->name, 'The chosen class becomes primary.');

        $flags = $generic->therapeutics->mapWithKeys(fn ($t) => [$t->name => (bool) $t->pivot->is_primary]);
        $this->assertSame(
            ['Alpha' => false, 'Beta' => true, 'Gamma' => false],
            $flags->only(['Alpha', 'Beta', 'Gamma'])->all(),
            'Exactly one class may be primary.',
        );
    }

    public function test_promoting_an_unlinked_class_attaches_it_without_removing_the_rest(): void
    {
        $generic = Generic::query()->create(['name' => 'Grow', 'slug' => 'grow']);
        $generic->therapeutics()->attach([$this->a->id => ['is_primary' => true]]);

        app(GenericService::class)->update($generic, ['therapeutic_id' => $this->c->id]);

        $generic->refresh()->load('therapeutics', 'primaryTherapeutic');

        $this->assertCount(2, $generic->therapeutics);
        $this->assertSame('Gamma', $generic->primaryTherapeutic->name);
    }

    public function test_clearing_the_select_clears_the_primary_flag_but_keeps_the_links(): void
    {
        $generic = Generic::query()->create(['name' => 'Clear', 'slug' => 'clear']);
        $generic->therapeutics()->attach([
            $this->a->id => ['is_primary' => true],
            $this->b->id => ['is_primary' => false],
        ]);

        app(GenericService::class)->update($generic, ['therapeutic_id' => null]);

        $generic->refresh()->load('therapeutics', 'primaryTherapeutic');

        $this->assertNull($generic->primaryTherapeutic);
        $this->assertCount(2, $generic->therapeutics, 'Clearing the primary must not detach anything.');
    }

    public function test_an_update_that_does_not_mention_therapeutic_id_leaves_the_pivot_alone(): void
    {
        $generic = Generic::query()->create(['name' => 'Untouched', 'slug' => 'untouched']);
        $generic->therapeutics()->attach([$this->a->id => ['is_primary' => true]]);

        app(GenericService::class)->update($generic, ['adult_dose' => '10mg']);

        $generic->refresh()->load('therapeutics', 'primaryTherapeutic');

        $this->assertSame('10mg', $generic->adult_dose);
        $this->assertCount(1, $generic->therapeutics);
        $this->assertSame('Alpha', $generic->primaryTherapeutic->name);
    }
}
