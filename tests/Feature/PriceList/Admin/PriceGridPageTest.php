<?php

namespace Tests\Feature\PriceList\Admin;

use App\Livewire\Admin\PriceList\PriceGridPage;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Permission;
use App\Models\PriceCategory;
use App\Models\PriceItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PriceGridPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_admin_with_view_permission_sees_items(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view']);

        $item = PriceItem::create([
            'name_en'    => 'Old Durbar',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->assertOk()
            ->assertSee('Old Durbar');
    }

    public function test_admin_without_view_permission_gets_403(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new PriceGridPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_start_editing_then_save_row_updates_prices(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $item = PriceItem::create([
            'name_en'        => 'Old Durbar',
            'price_stockist' => 1100.00,
            'is_active'      => true,
            'sort_order'     => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->call('startEditing', $item->id)
            ->set("editing.{$item->id}.price_stockist", 1200.00)
            ->call('saveRow', $item->id);

        $this->assertDatabaseHas('price_items', [
            'id'             => $item->id,
            'price_stockist' => 1200.00,
        ]);
    }

    public function test_save_row_requires_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view']); // no manage

        $item = PriceItem::create([
            'name_en'    => 'Item A',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        try {
            $component = new PriceGridPage;
            $component->mount();
            $component->saveRow($item->id);
            $this->fail('Expected saveRow() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_category_filter_shows_only_matching_items(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view']);

        $catA = PriceCategory::create(['name_en' => 'Whisky', 'is_active' => true, 'sort_order' => 1]);
        $catB = PriceCategory::create(['name_en' => 'Rum', 'is_active' => true, 'sort_order' => 2]);

        PriceItem::create(['price_category_id' => $catA->id, 'name_en' => 'Old Durbar', 'is_active' => true, 'sort_order' => 0]);
        PriceItem::create(['price_category_id' => $catB->id, 'name_en' => 'Old Monk', 'is_active' => true, 'sort_order' => 0]);

        Livewire::test(PriceGridPage::class)
            ->set('categoryFilter', $catA->id)
            ->assertSee('Old Durbar')
            ->assertDontSee('Old Monk');
    }

    public function test_toggle_active_requires_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view']); // no manage

        $item = PriceItem::create([
            'name_en'    => 'Item B',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        try {
            $component = new PriceGridPage;
            $component->mount();
            $component->toggleActive($item->id);
            $this->fail('Expected toggleActive() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_toggle_active_flips_is_active(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $item = PriceItem::create([
            'name_en'    => 'Item C',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->call('toggleActive', $item->id);

        $this->assertFalse((bool) $item->fresh()->is_active);
    }

    public function test_null_prices_stay_null_after_save(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $item = PriceItem::create([
            'name_en'    => 'No Prices',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->call('startEditing', $item->id)
            ->set("editing.{$item->id}.price_stockist", '')
            ->call('saveRow', $item->id);

        $this->assertNull($item->fresh()->price_stockist);
    }

    public function test_cancel_editing_clears_editing_state(): void
    {
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $item = PriceItem::create([
            'name_en'    => 'Item D',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->call('startEditing', $item->id)
            ->call('cancelEditing', $item->id)
            ->assertSet("editing.{$item->id}", null);
    }

    // -----------------------------------------------------------------------
    // A2 — per-item product image upload
    // -----------------------------------------------------------------------

    public function test_upload_image_attaches_file_to_item(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $item = PriceItem::create([
            'name_en'    => 'Item With Image',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->set("imageUploads.{$item->id}", UploadedFile::fake()->image('beer.jpg', 600, 600))
            ->call('uploadImage', $item->id)
            ->assertHasNoErrors();

        $item->refresh();
        $this->assertNotNull($item->image_file_id);
        $this->assertDatabaseHas('files', [
            'id'         => $item->image_file_id,
            'collection' => 'price-list',
            'disk'       => 'public',
        ]);
    }

    public function test_upload_image_requires_manage_permission(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['price_list.view']); // no manage

        $item = PriceItem::create([
            'name_en'    => 'No Manage',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        try {
            $component = new PriceGridPage;
            $component->mount();
            $component->imageUploads = [$item->id => UploadedFile::fake()->image('x.jpg', 600, 600)];
            $component->uploadImage($item->id);
            $this->fail('Expected uploadImage() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_upload_image_rejects_non_image(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $item = PriceItem::create([
            'name_en'    => 'Bad Upload',
            'is_active'  => true,
            'sort_order' => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->set("imageUploads.{$item->id}", UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'))
            ->call('uploadImage', $item->id)
            ->assertHasErrors("imageUploads.{$item->id}");

        $this->assertNull($item->fresh()->image_file_id);
    }

    public function test_remove_image_detaches_file(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['price_list.view', 'price_list.manage']);

        $file = File::query()->create([
            'disk' => 'public', 'path' => 'price-list/old.jpg', 'original_name' => 'old.jpg',
            'mime_type' => 'image/jpeg', 'size' => 10, 'scope' => 'public', 'collection' => 'price-list',
        ]);
        Storage::disk('public')->put('price-list/old.jpg', 'x');

        $item = PriceItem::create([
            'name_en'       => 'Remove Image',
            'image_file_id' => $file->id,
            'is_active'     => true,
            'sort_order'    => 0,
        ]);

        Livewire::test(PriceGridPage::class)
            ->call('removeImage', $item->id);

        $this->assertNull($item->fresh()->image_file_id);
        $this->assertDatabaseMissing('files', ['id' => $file->id]);
    }

    private function actingAsAdminWithPermissions(array $permissionNames): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissionNames as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group'        => 'price_list',
                ],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
