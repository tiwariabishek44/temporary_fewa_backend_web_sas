<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Media\AlbumForm;
use App\Models\AdminUser;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminMediaAlbumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_save_redirects_to_index(): void
    {
        $superadmin = $this->makeSuperAdmin();

        Livewire::actingAs($superadmin, 'admin')
            ->test(AlbumForm::class)
            ->set('titleEn', 'Launch Highlights')
            ->set('descriptionEn', 'Recap of the launch event.')
            ->set('orderIndex', 120)
            ->set('publishStatus', 'draft')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.media.albums.index'));

        $this->assertDatabaseHas('media_albums', [
            'title_en' => 'Launch Highlights',
            'publish_status' => 'draft',
        ]);
    }

    public function test_album_auto_persists_before_adding_media_items(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Storage::fake('public');

        $component = Livewire::actingAs($superadmin, 'admin')
            ->test(AlbumForm::class)
            ->set('titleEn', 'Program Gallery')
            ->set('orderIndex', 140)
            ->set('publishStatus', 'draft');

        $component->call('startAddItem')
            ->assertSet('showItemModal', true);

        $album = MediaAlbum::query()->where('title_en', 'Program Gallery')->first();
        $this->assertNotNull($album);

        $component
            ->set('itemForm.title_en', 'Ribbon Cutting')
            ->set('itemForm.caption_en', 'Opening ceremony highlight')
            ->set('itemForm.order_index', 140)
            ->set('itemUpload', UploadedFile::fake()->image('opening.jpg', 800, 800))
            ->call('saveItem')
            ->assertHasNoErrors()
            ->assertDispatched('notify');

        $this->assertDatabaseHas('media_items', [
            'media_album_id' => $album->id,
            'title_en' => 'Ribbon Cutting',
        ]);

        $this->assertNotNull(MediaItem::query()->where('media_album_id', $album->id)->first()?->file_id);
    }

    public function test_edit_populates_existing_album_data(): void
    {
        $superadmin = $this->makeSuperAdmin();
        $album = MediaAlbum::factory()->create([
            'title_en' => 'Annual Meet',
            'description_en' => 'Snapshots from our annual meetup.',
            'order_index' => 220,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(AlbumForm::class, ['mediaAlbum' => $album])
            ->assertSet('titleEn', 'Annual Meet')
            ->assertSet('descriptionEn', 'Snapshots from our annual meetup.')
            ->assertSet('orderIndex', 220);
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
