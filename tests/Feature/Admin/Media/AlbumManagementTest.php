<?php

namespace Tests\Feature\Admin\Media;

use App\Livewire\Admin\Media\AlbumForm;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Models\Permission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AlbumManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_publish_requires_active_items(): void
    {
        $this->actingAsAdminWithPermissions(['media.manage', 'media.publish']);

        Livewire::test(AlbumForm::class)
            ->set('titleEn', 'Launch Highlights')
            ->set('publishStatus', 'published')
            ->set('orderIndex', 10)
            ->call('save')
            ->assertHasErrors(['publishStatus']);
    }

    public function test_album_can_be_saved_as_draft(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['media.manage']);

        $component = Livewire::test(AlbumForm::class)
            ->set('titleEn', 'Community Meetup')
            ->set('descriptionEn', 'Local meetup coverage')
            ->set('publishStatus', 'draft')
            ->set('orderIndex', 20)
            ->call('save')
            ->assertHasNoErrors();

        $album = MediaAlbum::query()->first();
        $component->assertRedirect(route('admin.media.albums.edit', $album));

        $this->assertDatabaseHas('media_albums', [
            'title_en' => 'Community Meetup',
            'publish_status' => 'draft',
        ]);
    }

    public function test_item_image_is_required_when_adding_new_item(): void
    {
        Storage::fake('public');

        $this->actingAsAdminWithPermissions(['media.manage']);

        $album = MediaAlbum::factory()->create([
            'publish_status' => 'draft',
            'title_en' => 'Training Album',
        ]);

        // The add path now accepts a batch of images (Task 16), so the required
        // rule lives on the `itemUploads` array rather than the single `itemUpload`.
        Livewire::test(AlbumForm::class, ['mediaAlbum' => $album])
            ->call('startAddItem')
            ->set('itemForm.title_en', 'Opening Session')
            ->set('itemForm.order_index', 10)
            ->call('saveItem')
            ->assertHasErrors(['itemUploads']);
    }

    public function test_media_item_can_be_added_with_image(): void
    {
        Storage::fake('public');

        $this->actingAsAdminWithPermissions(['media.manage', 'media.upload']);

        $album = MediaAlbum::factory()->create([
            'publish_status' => 'draft',
            'title_en' => 'Sample Album',
        ]);

        // Single-image add goes through the batch `itemUploads` array now.
        Livewire::test(AlbumForm::class, ['mediaAlbum' => $album])
            ->call('startAddItem')
            ->set('itemForm.title_en', 'Banner Photo')
            ->set('itemForm.order_index', 15)
            ->set('itemUploads', [UploadedFile::fake()->image('banner.jpg', 800, 800)])
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('media_items', [
            'media_album_id' => $album->id,
            'title_en' => 'Banner Photo',
        ]);
    }

    public function test_multiple_media_items_added_in_one_batch_share_the_title(): void
    {
        Storage::fake('public');

        $this->actingAsAdminWithPermissions(['media.manage', 'media.upload']);

        $album = MediaAlbum::factory()->create([
            'publish_status' => 'draft',
            'title_en' => 'Batch Album',
        ]);

        Livewire::test(AlbumForm::class, ['mediaAlbum' => $album])
            ->call('startAddItem')
            ->set('itemForm.title_en', 'Shared Title')
            ->set('itemForm.caption_en', 'Shared Caption')
            ->set('itemUploads', [
                UploadedFile::fake()->image('one.jpg', 800, 800),
                UploadedFile::fake()->image('two.jpg', 800, 800),
                UploadedFile::fake()->image('three.jpg', 800, 800),
            ])
            ->call('saveItem')
            ->assertHasNoErrors()
            ->assertSet('showItemModal', false);

        $items = MediaItem::query()->where('media_album_id', $album->id)->get();

        // Every selected image became its own item, all bound to the album.
        $this->assertCount(3, $items);

        // The one title/caption entered applies to the whole batch (Task 16).
        $this->assertTrue($items->every(fn (MediaItem $item): bool => $item->title_en === 'Shared Title'));
        $this->assertTrue($items->every(fn (MediaItem $item): bool => $item->caption_en === 'Shared Caption'));

        // Each item has its own distinct file and its own order_index.
        $this->assertCount(3, $items->pluck('file_id')->filter()->unique());
        $this->assertCount(3, $items->pluck('order_index')->unique());
    }

    public function test_batch_upload_rejects_a_non_image_file(): void
    {
        Storage::fake('public');

        $this->actingAsAdminWithPermissions(['media.manage', 'media.upload']);

        $album = MediaAlbum::factory()->create([
            'publish_status' => 'draft',
            'title_en' => 'Reject Album',
        ]);

        Livewire::test(AlbumForm::class, ['mediaAlbum' => $album])
            ->call('startAddItem')
            ->set('itemForm.title_en', 'Bad batch')
            ->set('itemUploads', [
                UploadedFile::fake()->image('ok.jpg', 800, 800),
                UploadedFile::fake()->create('notes.pdf', 200, 'application/pdf'),
            ])
            ->call('saveItem')
            ->assertHasErrors(['itemUploads.1']);

        // Nothing is persisted when any file in the batch is invalid.
        $this->assertSame(0, MediaItem::query()->where('media_album_id', $album->id)->count());
    }

    public function test_adding_a_single_image_still_works_via_batch_path(): void
    {
        Storage::fake('public');

        $this->actingAsAdminWithPermissions(['media.manage', 'media.upload']);

        $album = MediaAlbum::factory()->create([
            'publish_status' => 'draft',
            'title_en' => 'Single Batch Album',
        ]);

        Livewire::test(AlbumForm::class, ['mediaAlbum' => $album])
            ->call('startAddItem')
            ->set('itemForm.title_en', 'Just One')
            ->set('itemUploads', [
                UploadedFile::fake()->image('solo.jpg', 800, 800),
            ])
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('media_items', [
            'media_album_id' => $album->id,
            'title_en' => 'Just One',
        ]);
        $this->assertSame(1, MediaItem::query()->where('media_album_id', $album->id)->count());
    }

    public function test_published_album_cannot_hide_last_active_item(): void
    {
        Storage::fake('public');

        $this->actingAsAdminWithPermissions(['media.manage', 'media.publish']);

        $cover = $this->createFile('media/admin-cover.jpg');
        $album = MediaAlbum::factory()->published()->create([
            'cover_file_id' => $cover->id,
            'title_en' => 'Summit',
        ]);

        $itemFile = $this->createFile('media/admin-item.jpg');
        $item = MediaItem::factory()->create([
            'media_album_id' => $album->id,
            'file_id' => $itemFile->id,
            'is_active' => true,
        ]);

        Livewire::test(AlbumForm::class, ['mediaAlbum' => $album])
            ->call('toggleItem', $item->id)
            ->assertHasNoErrors();

        $this->assertTrue($item->fresh()->is_active);
    }

    private function createFile(string $path): File
    {
        Storage::disk('public')->put($path, 'pixel');

        return File::factory()->create([
            'disk' => 'public',
            'path' => $path,
            'meta_json' => [
                'thumbnails' => ['square' => $path],
            ],
        ]);
    }

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'content',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
