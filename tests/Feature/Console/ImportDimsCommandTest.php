<?php

namespace Tests\Feature\Console;

use App\Models\Generic;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The catalog tables (generics, therapeutics, pregnancy_categories, …) live ONLY in
 * the tenant schema — tenant-schema.sql — and have no central counterpart. Production
 * runs artisan with DB_DATABASE=fewaoms_central, so an invocation with no tenant
 * context targets the CENTRAL database and dies partway through:
 *
 *     $ php artisan medicines:import-dims
 *     SQLSTATE[42S02]: Base table or view not found: 1146
 *     Table 'fewaoms_central.pregnancy_categories' doesn't exist
 *
 * Exit FAILURE, catalog never populated. So --tenant is required, and the refusal is
 * what these tests pin.
 */
class ImportDimsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // No listeners are registered for it, but faking keeps this test from ever
        // depending on that staying true (a real listener would try to CREATE DATABASE).
        Event::fake([TenantCreated::class]);
    }

    private function tenant(string $slug = 'medref'): Tenant
    {
        return Tenant::create([
            'id'          => 'aaaaaaaa-0000-4000-8000-00000000dim5',
            'name'        => 'Medref Test',
            'slug'        => $slug,
            'admin_email' => 'admin@medref.test',
            'admin_name'  => 'Medref Admin',
        ]);
    }

    /** @param array<string,mixed> $options */
    private function importCommand(array $options = [])
    {
        return $this->artisan('medicines:import-dims', $options + [
            '--path' => base_path('tests/Fixtures/dims'),
        ]);
    }

    public function test_it_refuses_to_run_without_a_tenant(): void
    {
        $this->importCommand()
            ->expectsOutputToContain('--tenant is required')
            ->assertFailed();

        $this->assertSame(0, Generic::count(), 'Nothing may be written without tenant context.');
    }

    /**
     * The refusal has to be USEFUL: an operator reading it must understand that the
     * catalog is tenant-scoped and see the invocation that works. A bare "missing
     * option" would send them looking for a broken migration instead.
     */
    public function test_the_refusal_explains_why_and_shows_the_correct_invocation(): void
    {
        $this->importCommand()
            ->expectsOutputToContain('TENANT schema')
            ->expectsOutputToContain('fewaoms_central')
            ->expectsOutputToContain('php artisan medicines:import-dims --tenant=<slug>')
            ->assertFailed();
    }

    public function test_it_refuses_a_tenant_that_does_not_exist(): void
    {
        $this->importCommand(['--tenant' => 'no-such-tenant'])
            ->expectsOutputToContain("No tenant matched 'no-such-tenant'")
            ->assertFailed();

        $this->assertSame(0, Generic::count());
    }

    public function test_it_imports_into_the_named_tenant(): void
    {
        $this->tenant();

        $this->importCommand(['--tenant' => 'medref'])
            ->expectsOutputToContain('medref')
            ->assertSuccessful();

        $this->assertSame(4, Generic::count());
        $this->assertNotNull(Generic::where('name', 'Furosemide')->first());
    }

    public function test_a_tenant_can_also_be_named_by_id(): void
    {
        $tenant = $this->tenant();

        $this->importCommand(['--tenant' => $tenant->id])->assertSuccessful();

        $this->assertSame(4, Generic::count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->tenant();

        $this->importCommand(['--tenant' => 'medref', '--dry-run' => true])
            ->expectsOutputToContain('DRY RUN')
            ->assertSuccessful();

        $this->assertSame(0, Generic::count());
    }

    /**
     * The report must NAME the curation it declined to overwrite. "updated 1" told the
     * operator nothing about which pharmacist's dose correction had just been reverted.
     */
    public function test_it_names_the_admin_edited_columns_it_preserved(): void
    {
        $this->tenant();

        $this->importCommand(['--tenant' => 'medref'])->assertSuccessful();

        Generic::where('name', 'Furosemide')->firstOrFail()
            ->forceFill(['adult_dose' => 'ADMIN-EDITED DOSE'])->save();

        // NB: each expectsOutputToContain() consumes a distinct write, so two substrings
        // that share one output line can never both match. One per line.
        $this->importCommand(['--tenant' => 'medref'])
            ->expectsOutputToContain("generic 'Furosemide': kept the existing adult_dose")
            ->expectsOutputToContain('Kept = 1 admin-edited clinical column')
            ->assertSuccessful();

        $this->assertSame(
            'ADMIN-EDITED DOSE',
            Generic::where('name', 'Furosemide')->firstOrFail()->adult_dose,
        );
    }

    public function test_force_clinical_overwrites_and_says_so(): void
    {
        $this->tenant();

        $this->importCommand(['--tenant' => 'medref'])->assertSuccessful();

        Generic::where('name', 'Furosemide')->firstOrFail()
            ->forceFill(['adult_dose' => 'ADMIN-EDITED DOSE'])->save();

        $this->importCommand(['--tenant' => 'medref', '--force-clinical' => true])
            ->expectsOutputToContain('will OVERWRITE admin-edited clinical columns')
            ->expectsOutputToContain('OVERWROTE')
            ->assertSuccessful();

        $this->assertSame(
            '40 mg od',
            Generic::where('name', 'Furosemide')->firstOrFail()->adult_dose,
        );
    }
}
