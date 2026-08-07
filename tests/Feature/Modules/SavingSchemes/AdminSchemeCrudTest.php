<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Livewire\Admin\SavingSchemes\SavingSchemeForm;
use App\Livewire\Admin\SavingSchemes\SavingSchemeTable;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminSchemeCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_persists_scheme(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']);
        $cat = SavingSchemeCategory::factory()->create();

        Livewire::test(SavingSchemeForm::class)
            ->set('saving_scheme_category_id', $cat->id)
            ->set('name_en', 'Daily Saving')
            ->set('name_ne', 'दैनिक बचत')
            ->set('interest_rate', '8.5')
            ->set('deposit_terms_en', '5 years')
            ->set('deposit_terms_ne', '५ वर्ष')
            ->set('status', 'active')
            ->set('is_published', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('saving_schemes', [
            'name_en' => 'Daily Saving', 'name_ne' => 'दैनिक बचत', 'is_published' => true,
        ]);
        $scheme = SavingScheme::first();
        $this->assertNotNull($scheme->published_at);
    }

    public function test_validation_requires_name_and_category(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']);

        Livewire::test(SavingSchemeForm::class)
            ->set('name_en', '')
            ->call('save')
            ->assertHasErrors(['name_en', 'saving_scheme_category_id']);
    }

    public function test_edit_updates_scheme(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.update']);
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create(['name_en' => 'Old']);

        Livewire::test(SavingSchemeForm::class, ['schemeId' => $scheme->id])
            ->assertSet('name_en', 'Old')
            ->set('name_en', 'New')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('saving_schemes', ['id' => $scheme->id, 'name_en' => 'New']);
    }

    public function test_table_filters_by_status_and_search(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']);
        $cat = SavingSchemeCategory::factory()->create();
        SavingScheme::factory()->for($cat, 'category')->create(['name_en' => 'Findable', 'status' => 'active']);
        SavingScheme::factory()->for($cat, 'category')->create(['name_en' => 'Hidden', 'status' => 'closed']);

        Livewire::test(SavingSchemeTable::class)
            ->set('search', 'Findable')
            ->assertSee('Findable')
            ->assertDontSee('Hidden');
    }

    public function test_delete_removes_scheme(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create();

        Livewire::test(SavingSchemeTable::class)
            ->call('delete', $scheme->id);

        $this->assertSoftDeleted('saving_schemes', ['id' => $scheme->id]);
    }

    public function test_create_form_denies_admin_without_create_permission(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view']); // view but not create
        try {
            (new \App\Livewire\Admin\SavingSchemes\SavingSchemeForm)->mount(null);
            $this->fail('Expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_save_denies_update_for_create_only_admin(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']); // no update
        $scheme = \App\Models\SavingScheme::factory()->for(\App\Models\SavingSchemeCategory::factory(), 'category')->create();

        $component = new \App\Livewire\Admin\SavingSchemes\SavingSchemeForm;
        $component->schemeId = $scheme->id; // simulate tampered payload

        try {
            $component->save();
            $this->fail('Expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'saving_schemes'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
