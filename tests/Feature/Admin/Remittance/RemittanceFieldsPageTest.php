<?php

namespace Tests\Feature\Admin\Remittance;

use App\Livewire\Admin\Remittance\RemittanceFieldsPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RemittanceFieldDefinition;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceFieldsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_creating_a_field_generates_a_snake_case_key_with_chosen_scope(): void
    {
        $this->makeAdmin('remittance.fields.manage');

        Livewire::test(RemittanceFieldsPage::class)
            ->set('form.scope', 'entry')
            ->set('form.label_en', 'Pickup Branch')
            ->set('form.type', 'text')
            ->call('save');

        $def = RemittanceFieldDefinition::firstWhere('label_en', 'Pickup Branch');
        $this->assertNotNull($def);
        $this->assertSame('pickup_branch', $def->key);
        $this->assertSame('entry', $def->scope);
    }

    public function test_same_label_in_different_scopes_yields_same_key_without_collision(): void
    {
        $this->makeAdmin('remittance.fields.manage');

        Livewire::test(RemittanceFieldsPage::class)
            ->set('form.scope', 'entry')
            ->set('form.label_en', 'Note')
            ->set('form.type', 'textarea')
            ->call('save')
            ->set('form.scope', 'page')
            ->set('form.label_en', 'Note')
            ->set('form.type', 'textarea')
            ->call('save');

        // Same key 'note' exists once per scope (composite unique allows it).
        $this->assertSame(2, RemittanceFieldDefinition::where('key', 'note')->count());
        $this->assertSame(1, RemittanceFieldDefinition::where('key', 'note')->where('scope', 'entry')->count());
        $this->assertSame(1, RemittanceFieldDefinition::where('key', 'note')->where('scope', 'page')->count());
    }

    public function test_can_create_image_url_and_color_fields(): void
    {
        $this->makeAdmin('remittance.fields.manage');

        foreach (['image', 'url', 'color'] as $i => $type) {
            Livewire::test(RemittanceFieldsPage::class)
                ->set('form.scope', 'entry')
                ->set('form.label_en', ucfirst($type).' Field')
                ->set('form.type', $type)
                ->call('save')
                ->assertHasNoErrors();
        }

        $this->assertSame(1, RemittanceFieldDefinition::where('type', 'image')->count());
        $this->assertSame(1, RemittanceFieldDefinition::where('type', 'url')->count());
        $this->assertSame(1, RemittanceFieldDefinition::where('type', 'color')->count());
    }

    public function test_renaming_label_does_not_change_key_or_scope(): void
    {
        $this->makeAdmin('remittance.fields.manage');
        $def = RemittanceFieldDefinition::create(['key' => 'pickup_branch', 'scope' => 'entry', 'label_en' => 'Pickup Branch', 'type' => 'text', 'sort_order' => 10]);

        Livewire::test(RemittanceFieldsPage::class)
            ->call('edit', $def->id)
            ->set('form.label_en', 'Collection Point')
            ->call('save');

        $fresh = $def->fresh();
        $this->assertSame('pickup_branch', $fresh->key);
        $this->assertSame('entry', $fresh->scope);
        $this->assertSame('Collection Point', $fresh->label_en);
    }

    private function makeAdmin(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)), 'group' => 'remittance'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
