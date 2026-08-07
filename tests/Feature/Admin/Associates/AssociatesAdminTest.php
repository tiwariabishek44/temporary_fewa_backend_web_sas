<?php

namespace Tests\Feature\Admin\Associates;

use App\Livewire\Admin\Associates\AssociatesPage;
use App\Livewire\Admin\Associates\AssociateTable;
use App\Livewire\Admin\Associates\AssociateTypeTable;
use App\Models\AdminUser;
use App\Models\Associate;
use App\Models\AssociateType;
use App\Models\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AssociatesAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_associate_type_with_placement(): void
    {
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        Livewire::test(AssociateTypeTable::class)
            ->call('add')
            ->set('form.name_en', 'Sponsors')
            ->set('form.name_ne', 'प्रायोजक')
            ->set('form.placement', 'above_footer')
            ->set('form.is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('associate_types', [
            'name_en' => 'Sponsors',
            'name_ne' => 'प्रायोजक',
            'placement' => 'above_footer',
            'is_active' => true,
        ]);
    }

    public function test_type_placement_must_be_a_known_key(): void
    {
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        Livewire::test(AssociateTypeTable::class)
            ->call('add')
            ->set('form.name_en', 'Bad Placement Co')
            ->set('form.placement', 'not-a-real-placement')
            ->call('save')
            ->assertHasErrors(['form.placement']);

        $this->assertDatabaseMissing('associate_types', ['name_en' => 'Bad Placement Co']);
    }

    public function test_admin_can_edit_and_delete_a_type(): void
    {
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        $type = AssociateType::factory()->create(['name_en' => 'Old', 'placement' => 'home_section']);

        Livewire::test(AssociateTypeTable::class)
            ->call('edit', $type->id)
            ->set('form.name_en', 'Renamed')
            ->set('form.placement', 'in_footer')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('associate_types', [
            'id' => $type->id,
            'name_en' => 'Renamed',
            'placement' => 'in_footer',
        ]);

        Livewire::test(AssociateTypeTable::class)
            ->call('delete', $type->id);

        $this->assertDatabaseMissing('associate_types', ['id' => $type->id]);
    }

    public function test_admin_can_create_an_associate_with_a_logo_under_a_type(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        $type = AssociateType::factory()->create(['placement' => 'home_section']);

        Livewire::test(AssociateTable::class)
            ->call('add')
            ->set('form.associate_type_id', $type->id)
            ->set('form.name_en', 'Acme Corp')
            ->set('logoUpload', UploadedFile::fake()->image('logo.png', 200, 80))
            ->set('form.link_url', 'https://acme.example')
            ->call('save')
            ->assertHasNoErrors();

        $associate = Associate::query()->where('name_en', 'Acme Corp')->first();

        $this->assertNotNull($associate);
        $this->assertSame($type->id, $associate->associate_type_id);
        $this->assertNotEmpty($associate->logo_path);
        Storage::disk('public')->assertExists($associate->logo_path);
    }

    public function test_admin_can_create_an_associate_without_a_name(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        $type = AssociateType::factory()->create(['placement' => 'home_section']);

        Livewire::test(AssociateTable::class)
            ->call('add')
            ->set('form.associate_type_id', $type->id)
            ->set('form.name_en', '')
            ->set('form.name_ne', null)
            ->set('logoUpload', UploadedFile::fake()->image('logo.png', 200, 80))
            ->call('save')
            ->assertHasNoErrors(['form.name_en']);

        $associate = Associate::query()->where('associate_type_id', $type->id)->first();

        $this->assertNotNull($associate);
        $this->assertNull($associate->name_en);
        $this->assertNotEmpty($associate->logo_path);
        Storage::disk('public')->assertExists($associate->logo_path);
    }

    public function test_associate_requires_a_type(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        Livewire::test(AssociateTable::class)
            ->set('showForm', true)
            ->set('form.associate_type_id', null)
            ->set('form.name_en', 'No Type Co')
            ->set('logoUpload', UploadedFile::fake()->image('logo.png', 200, 80))
            ->call('save')
            ->assertHasErrors(['form.associate_type_id']);

        $this->assertDatabaseCount('associates', 0);
    }

    public function test_associate_requires_a_logo(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        $type = AssociateType::factory()->create();

        Livewire::test(AssociateTable::class)
            ->call('add')
            ->set('form.associate_type_id', $type->id)
            ->set('form.name_en', 'No Logo Co')
            ->call('save')
            ->assertHasErrors(['logoUpload']);

        $this->assertDatabaseCount('associates', 0);
    }

    public function test_admin_can_edit_and_delete_an_associate(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        $type = AssociateType::factory()->create();
        $associate = Associate::factory()->for($type, 'associateType')->create([
            'name_en' => 'Before',
            'logo_path' => 'associates/logos/seed.png',
        ]);

        Livewire::test(AssociateTable::class)
            ->call('edit', $associate->id)
            ->set('form.name_en', 'After')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('associates', ['id' => $associate->id, 'name_en' => 'After']);

        Livewire::test(AssociateTable::class)
            ->call('delete', $associate->id);

        $this->assertDatabaseMissing('associates', ['id' => $associate->id]);
    }

    public function test_page_requires_the_manage_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        Livewire::test(AssociatesPage::class)->assertForbidden();
        Livewire::test(AssociateTable::class)->assertForbidden();
        Livewire::test(AssociateTypeTable::class)->assertForbidden();
    }

    public function test_page_renders_with_permission(): void
    {
        $this->actingAsAdminWithPermissions(['cms.associates.manage']);

        Livewire::test(AssociatesPage::class)
            ->assertOk()
            ->assertSet('tab', 'associates')
            ->call('switchTab', 'types')
            ->assertSet('tab', 'types');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'content',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();

        return tap($admin, fn (AdminUser $user) => $this->actingAs($user, 'admin'));
    }
}
