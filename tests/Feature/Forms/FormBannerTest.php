<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Web\PublicFormController;
use App\Livewire\Admin\Forms\FormBuilder;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Form;
use App\Models\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Optional 3:2 cover banner on a form (first slice of the form-asset feature
 * set). Mirrors the ad-banner cropper→FileUploader(public disk)→Storage::url()
 * flow. Covers: the model accessor, the FormBuilder upload + persistence, the
 * remove path, and the public hero render.
 */
class FormBannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    // ── Model accessor ────────────────────────────────────────────────────

    public function test_banner_url_is_null_when_no_banner_is_set(): void
    {
        $form = Form::factory()->create();

        $this->assertNull($form->bannerUrl());
    }

    public function test_banner_url_returns_the_public_disk_url_when_set(): void
    {
        Storage::fake('public');
        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/cover.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        $form = Form::factory()->create(['banner_file_id' => $file->id]);

        $this->assertSame(
            Storage::disk('public')->url('form-banners/cover.jpg'),
            $form->fresh()->bannerUrl(),
        );
    }

    public function test_banner_relation_points_at_the_file(): void
    {
        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/cover.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        $form = Form::factory()->create(['banner_file_id' => $file->id]);

        $this->assertTrue($form->banner->is($file));
    }

    // ── FormBuilder upload + persistence ──────────────────────────────────

    public function test_save_stores_the_cropped_banner_on_the_public_disk_and_persists_the_reference(): void
    {
        Storage::fake('public');
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('bannerUpload', UploadedFile::fake()->image('banner.jpg', 1200, 800))
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();
        $this->assertNotNull($fresh->banner_file_id, 'A banner file reference should be persisted.');

        $file = File::query()->findOrFail($fresh->banner_file_id);
        $this->assertSame('public', $file->disk);
        $this->assertSame('form-banners', $file->collection);
        Storage::disk('public')->assertExists($file->path);
    }

    public function test_existing_banner_is_kept_when_no_new_upload_is_provided(): void
    {
        Storage::fake('public');
        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/cover.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['banner_file_id' => $file->id]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.title_en', 'Edited Title')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($file->id, $form->fresh()->banner_file_id);
    }

    public function test_remove_banner_clears_the_reference_and_deletes_the_file(): void
    {
        Storage::fake('public');
        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/cover.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        Storage::disk('public')->put('form-banners/cover.jpg', 'x');
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['banner_file_id' => $file->id]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('removeBanner');

        $this->assertNull($form->fresh()->banner_file_id);
        // The reference is cleared AND the bytes + File row are reaped.
        Storage::disk('public')->assertMissing('form-banners/cover.jpg');
        $this->assertNull(File::query()->find($file->id));
    }

    public function test_replacing_a_banner_deletes_the_old_file_and_points_at_the_new_one(): void
    {
        Storage::fake('public');
        $old = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/old.jpg',
            'original_name' => 'old.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        Storage::disk('public')->put('form-banners/old.jpg', 'x');
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['banner_file_id' => $old->id]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('bannerUpload', UploadedFile::fake()->image('new.jpg', 1200, 800))
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();
        $this->assertNotNull($fresh->banner_file_id);
        $this->assertNotSame($old->id, $fresh->banner_file_id, 'Banner should point at the new file.');

        // Old file (bytes + row) is reaped.
        Storage::disk('public')->assertMissing('form-banners/old.jpg');
        $this->assertNull(File::query()->find($old->id));

        // New file exists on the public disk.
        $new = File::query()->findOrFail($fresh->banner_file_id);
        Storage::disk('public')->assertExists($new->path);
    }

    public function test_save_ordering_keeps_the_old_banner_intact_when_the_save_fails(): void
    {
        // The crux of persist-before-delete: if $form->save() throws AFTER the new
        // banner is stored, the OLD banner reference + bytes must survive (nothing
        // deleted, the new id not persisted). The buggy store→delete→save order
        // would have already nuked the old file by this point — this test fails
        // against that order and passes against persist-then-cleanup.
        Storage::fake('public');
        $old = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/old.jpg',
            'original_name' => 'old.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        Storage::disk('public')->put('form-banners/old.jpg', 'x');
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['banner_file_id' => $old->id]);

        // Force the persistence step to fail right at $form->save().
        Form::saving(function (): void {
            throw new \RuntimeException('save blew up');
        });

        try {
            Livewire::test(FormBuilder::class, ['form' => $form->slug])
                ->set('bannerUpload', UploadedFile::fake()->image('new.jpg', 1200, 800))
                ->call('save');
            $this->fail('Expected save() to surface the save failure.');
        } catch (\RuntimeException $e) {
            $this->assertSame('save blew up', $e->getMessage());
        } finally {
            // Detach the listener so it can't poison later assertions/tests.
            Form::flushEventListeners();
        }

        // The old banner reference is unchanged and its bytes + row still exist.
        $this->assertSame($old->id, $form->fresh()->banner_file_id);
        Storage::disk('public')->assertExists('form-banners/old.jpg');
        $this->assertNotNull(File::query()->find($old->id));
    }

    public function test_remove_banner_requires_the_update_permission(): void
    {
        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/cover.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['banner_file_id' => $file->id]);

        // Build the component while authorized, then strip the permission and call
        // removeBanner() directly (mount()'s gate is not re-run on the action).
        $component = new FormBuilder;
        $component->mount($form->slug);

        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            $component->removeBanner();
            $this->fail('Expected removeBanner() to abort 403 without form_generator.update.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Reference untouched.
        $this->assertSame($file->id, $form->fresh()->banner_file_id);
    }

    public function test_saving_a_banner_requires_the_update_permission(): void
    {
        // save() is the only path that persists a banner; its first line is the
        // form_generator.update gate (authorizeAbility), so an unauthorized admin
        // is aborted before any banner is stored. The bannerUpload property is a
        // ?TemporaryUploadedFile and can't hold a plain fake here, but the gate
        // runs unconditionally regardless of upload state — that's what we assert.
        Storage::fake('public');
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        $component = new FormBuilder;
        $component->mount($form->slug);

        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        try {
            $component->save();
            $this->fail('Expected save() to abort 403 without form_generator.update.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertNull($form->fresh()->banner_file_id);
    }

    public function test_oversized_aspect_ratio_image_is_rejected(): void
    {
        Storage::fake('public');
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            // 1:1 is well outside the 3:2 tolerance.
            ->set('bannerUpload', UploadedFile::fake()->image('square.jpg', 800, 800))
            ->call('save')
            ->assertHasErrors(['bannerUpload']);

        $this->assertNull($form->fresh()->banner_file_id);
    }

    // ── Public render ─────────────────────────────────────────────────────

    public function test_public_show_renders_the_banner_image_when_set(): void
    {
        Storage::fake('public');
        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'form-banners/cover.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'scope' => 'public',
            'collection' => 'form-banners',
            'meta_json' => [],
        ]);
        $form = Form::factory()->published()->create(['banner_file_id' => $file->id]);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = app(PublicFormController::class)->show($form->fresh())->render();

        $this->assertStringContainsString($form->fresh()->bannerUrl(), $html);
        $this->assertStringContainsString('aspect-[3/2]', $html);
    }

    public function test_public_show_omits_the_banner_frame_when_unset(): void
    {
        $form = Form::factory()->published()->create();

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = app(PublicFormController::class)->show($form->fresh())->render();

        $this->assertStringNotContainsString('aspect-[3/2]', $html);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)),
                    'group' => 'form_generator',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
