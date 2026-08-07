<?php

namespace Tests\Feature\Services\Medicines;

use App\Livewire\Admin\Medicines\GenericForm;
use App\Models\AdminUser;
use App\Models\Generic;
use App\Models\Permission;
use App\Services\Medicines\GenericService;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression cover for the production 500 of 2026-07-20 (tenant `tenantncda`,
 * 10:34:09 and 10:34:53):
 *
 *   SQLSTATE[23000]: Integrity constraint violation: 1062
 *   Duplicate entry 'test' for key 'generics.generics_name_unique'
 *   #16 app/Livewire/Admin/Medicines/GenericForm.php(135):
 *        App\Services\Medicines\GenericService->create(Array, Array)
 *
 * `generics.name` is UNIQUE but GenericForm validated only
 * `required|string|max:255`, so a duplicate fell through to MySQL and the raw
 * QueryException became an HTTP 500. With 1,853 DIMS generics loaded, typing an
 * existing name is the ordinary case.
 *
 * The second half of the bug is that the row blocking the name was SOFT-DELETED
 * (`id=1 name='test' deleted_at=2026-07-13`). MySQL's unique index ignores
 * `deleted_at`, and GenericTable applies the soft-delete scope, so the admin
 * could not see what was in their way. A bare `unique:generics,name` would only
 * have converted the 500 into "already taken" pointing at an invisible record —
 * hence the guard and the revive-the-trashed-row behaviour ship together, and
 * are asserted together here.
 */
class GenericDuplicateNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /** LAYER 1 — a live duplicate is a field error, never an exception. */
    public function test_creating_a_generic_with_a_live_duplicate_name_is_a_validation_error(): void
    {
        $this->actingAsMedicinesAdmin();

        Generic::factory()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);

        Livewire::test(GenericForm::class)
            ->set('name', 'Paracetamol')
            ->call('save')
            ->assertHasErrors(['name' => 'unique'])
            ->assertNoRedirect();

        $this->assertSame(1, Generic::query()->where('name', 'Paracetamol')->count());
    }

    /** LAYER 1 — the rename path had the same hole. */
    public function test_renaming_a_generic_onto_another_live_name_is_a_validation_error(): void
    {
        $this->actingAsMedicinesAdmin();

        Generic::factory()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);
        $other = Generic::factory()->create(['name' => 'Ibuprofen', 'slug' => 'ibuprofen']);

        Livewire::test(GenericForm::class, ['id' => $other->id])
            ->set('name', 'Paracetamol')
            ->call('save')
            ->assertHasErrors(['name' => 'unique'])
            ->assertNoRedirect();

        $this->assertSame('Ibuprofen', $other->fresh()->name);
    }

    /**
     * LAYER 1 — ->ignore($this->genericId) must be dynamic, or every edit that
     * leaves the name alone would fail its own uniqueness check.
     */
    public function test_saving_a_generic_under_its_own_unchanged_name_is_allowed(): void
    {
        $this->actingAsMedicinesAdmin();

        $generic = Generic::factory()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);

        Livewire::test(GenericForm::class, ['id' => $generic->id])
            ->set('adult_dose', '500mg')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']));

        $this->assertSame('500mg', $generic->fresh()->adult_dose);
    }

    /**
     * LAYER 2 — the exact production shape: the name is held by a row the admin
     * cannot see. Refusing would be a dead end, so the trashed row is revived and
     * overwritten with what was typed.
     */
    public function test_creating_a_generic_whose_name_is_held_by_a_trashed_row_revives_it(): void
    {
        $this->actingAsMedicinesAdmin();

        $trashed = Generic::factory()->create(['name' => 'test', 'slug' => 'test']);
        $trashed->delete();

        $this->assertNotNull($trashed->fresh()->deleted_at);
        $this->assertSame(0, Generic::query()->count(), 'the blocker must be invisible to the admin');

        Livewire::test(GenericForm::class)
            ->set('name', 'test')
            ->set('adult_dose', '500mg')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']));

        $revived = Generic::query()->where('name', 'test')->first();

        $this->assertNotNull($revived, 'the generic must exist and be visible');
        $this->assertSame($trashed->id, $revived->id, 'the stranded row is reused, not duplicated');
        $this->assertNull($revived->deleted_at);
        $this->assertSame('500mg', $revived->adult_dose);
        $this->assertSame(1, Generic::withTrashed()->where('name', 'test')->count());
    }

    /**
     * LAYER 2 — the unique rule is TOCTOU and the service is callable with no
     * form at all, so the DB error itself must degrade to validation. Calling the
     * service directly is exactly the race window: no rule has run.
     */
    public function test_service_create_turns_a_duplicate_name_into_validation_not_a_query_exception(): void
    {
        Generic::factory()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);

        try {
            app(GenericService::class)->create(['name' => 'Paracetamol']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
            $this->assertStringContainsString('already taken', $e->errors()['name'][0]);
        }

        $this->assertSame(1, Generic::withTrashed()->where('name', 'Paracetamol')->count());
    }

    /** LAYER 2 — same for the rename path. */
    public function test_service_update_turns_a_duplicate_rename_into_validation_not_a_query_exception(): void
    {
        Generic::factory()->create(['name' => 'Paracetamol', 'slug' => 'paracetamol']);
        $other = Generic::factory()->create(['name' => 'Ibuprofen', 'slug' => 'ibuprofen']);

        try {
            app(GenericService::class)->update($other, ['name' => 'Paracetamol']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors());
        }

        $this->assertSame('Ibuprofen', $other->fresh()->name);
    }

    /**
     * LAYER 2 — renaming ONTO a trashed name cannot be merged into one record, so
     * it must refuse; the message has to name the invisible blocker or the admin
     * is stuck staring at a list that does not contain it.
     */
    public function test_renaming_onto_a_trashed_name_refuses_and_says_the_row_is_deleted(): void
    {
        $trashed = Generic::factory()->create(['name' => 'test', 'slug' => 'test']);
        $trashed->delete();

        $other = Generic::factory()->create(['name' => 'Ibuprofen', 'slug' => 'ibuprofen']);

        try {
            app(GenericService::class)->update($other, ['name' => 'test']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('deleted generic', $e->errors()['name'][0]);
        }

        $this->assertSame('Ibuprofen', $other->fresh()->name);
    }

    private function actingAsMedicinesAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'medicines.manage'],
            ['display_name' => 'Medicines manage', 'group' => 'medicines'],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
