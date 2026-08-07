<?php

namespace Tests\Feature\Modules\Professionals;

use App\Livewire\Admin\Professionals\ProfessionalCreate;
use App\Livewire\Admin\Professionals\ProfessionalEdit;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\File;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use App\Models\User;
use App\Services\Professionals\ProfessionalRegistrationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Professionals directory images — 1:1 profile picture + 16:9 cover, stored
 * PUBLIC, settable in admin and via apply/patchMe, with apply-time auto-fill
 * (copy-the-bytes) from the user's own member/user profile photo + banner.
 */
class ProfessionalImagesTest extends TestCase
{
    use RefreshDatabase;

    // ---------------------------------------------------------------------
    // Migration / schema
    // ---------------------------------------------------------------------

    public function test_professionals_table_has_image_file_id_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('professionals', 'photo_file_id'));
        $this->assertTrue(Schema::hasColumn('professionals', 'cover_file_id'));
        // Legacy fallback column intentionally kept.
        $this->assertTrue(Schema::hasColumn('professionals', 'photo_path'));

        $pro = Professional::factory()->create();
        $fresh = $pro->fresh();
        $this->assertArrayHasKey('photo_file_id', $fresh->getAttributes());
        $this->assertArrayHasKey('cover_file_id', $fresh->getAttributes());
        $this->assertNull($fresh->photo_file_id);
        $this->assertNull($fresh->cover_file_id);
    }

    public function test_image_file_id_migration_is_reversible(): void
    {
        $migration = require base_path('database/migrations/tenant/2026_06_03_120000_add_image_file_ids_to_professionals.php');

        // down() drops both FK columns...
        $migration->down();
        $this->assertFalse(Schema::hasColumn('professionals', 'photo_file_id'));
        $this->assertFalse(Schema::hasColumn('professionals', 'cover_file_id'));

        // ...and up() restores them (idempotent re-apply for the rest of the suite).
        $migration->up();
        $this->assertTrue(Schema::hasColumn('professionals', 'photo_file_id'));
        $this->assertTrue(Schema::hasColumn('professionals', 'cover_file_id'));
    }

    public function test_image_file_relations_and_urls_resolve_public(): void
    {
        Storage::fake('public');

        $photo = File::factory()->create(['scope' => 'public', 'collection' => 'professional_photo', 'path' => 'uploads/professional_photo/p.jpg']);
        $cover = File::factory()->create(['scope' => 'public', 'collection' => 'professional_cover', 'path' => 'uploads/professional_cover/c.jpg']);

        $pro = Professional::factory()->create([
            'photo_file_id' => $photo->id,
            'cover_file_id' => $cover->id,
        ]);

        $this->assertInstanceOf(File::class, $pro->photoFile);
        $this->assertInstanceOf(File::class, $pro->coverFile);
        $this->assertSame(Storage::disk('public')->url($photo->path), $pro->photoUrl());
        $this->assertSame(Storage::disk('public')->url($cover->path), $pro->coverUrl());
    }

    public function test_photo_url_falls_back_to_legacy_path_and_cover_is_null(): void
    {
        $pro = Professional::factory()->create(['photo_path' => 'legacy/old-photo.jpg']);

        $this->assertSame(url('storage/legacy/old-photo.jpg'), $pro->photoUrl());
        $this->assertNull($pro->coverUrl());
    }

    // ---------------------------------------------------------------------
    // apply() — auto-fill (copy the bytes into a NEW public File)
    // ---------------------------------------------------------------------

    public function test_apply_autofills_photo_and_cover_by_copying_user_profile_bytes(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        // Member profile photo (private) + user banner (private) are the sources.
        Storage::disk('private')->put('profile/photos/src-photo.jpg', 'PHOTO-BYTES');
        Storage::disk('private')->put('profile/banners/src-banner.jpg', 'BANNER-BYTES');

        $sourcePhoto = File::factory()->create(['disk' => 'private', 'scope' => 'private', 'collection' => 'profile_photo', 'path' => 'profile/photos/src-photo.jpg']);
        $sourceBanner = File::factory()->create(['disk' => 'private', 'scope' => 'private', 'collection' => 'profile_banner', 'path' => 'profile/banners/src-banner.jpg']);

        $user = User::factory()->create(['profile_banner_file_id' => $sourceBanner->id]);
        Member::factory()->create(['user_id' => $user->id, 'profile_photo_file_id' => $sourcePhoto->id]);
        $user->refresh();

        [$province, $district] = $this->location();
        $cat = ProfessionalCategory::factory()->create();

        $pro = app(ProfessionalRegistrationService::class)->apply($user, [
            'professional_category_id' => $cat->id,
            'full_name' => 'Asha Sharma',
            'email' => 'asha@example.com',
            'license_number' => 'LIC-AF-1',
            'province_id' => $province->id,
            'district_id' => $district->id,
        ]);

        // New, distinct, PUBLIC File rows were created — not the private sources.
        $this->assertNotNull($pro->photo_file_id);
        $this->assertNotNull($pro->cover_file_id);
        $this->assertNotSame($sourcePhoto->id, $pro->photo_file_id);
        $this->assertNotSame($sourceBanner->id, $pro->cover_file_id);

        $newPhoto = File::findOrFail($pro->photo_file_id);
        $newCover = File::findOrFail($pro->cover_file_id);
        $this->assertSame('public', $newPhoto->scope);
        $this->assertSame('public', $newCover->scope);
        $this->assertSame('professional_photo', $newPhoto->collection);
        $this->assertSame('professional_cover', $newCover->collection);

        // Bytes were copied into the public disk (independent of the source).
        Storage::disk('public')->assertExists($newPhoto->path);
        Storage::disk('public')->assertExists($newCover->path);
        $this->assertSame('PHOTO-BYTES', Storage::disk('public')->get($newPhoto->path));
        $this->assertSame('BANNER-BYTES', Storage::disk('public')->get($newCover->path));
    }

    public function test_apply_uses_supplied_public_file_ids_over_autofill(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        // A source profile photo exists, but the applicant supplies their own.
        $sourcePhoto = File::factory()->create(['disk' => 'private', 'scope' => 'private', 'collection' => 'profile_photo', 'path' => 'profile/photos/src.jpg']);
        $user = User::factory()->create(['profile_photo_file_id' => $sourcePhoto->id]);

        $suppliedPhoto = File::factory()->create(['scope' => 'public', 'collection' => 'professional_photo', 'path' => 'uploads/professional_photo/supplied.jpg']);
        $suppliedCover = File::factory()->create(['scope' => 'public', 'collection' => 'professional_cover', 'path' => 'uploads/professional_cover/supplied.jpg']);

        [$province, $district] = $this->location();
        $cat = ProfessionalCategory::factory()->create();

        $pro = app(ProfessionalRegistrationService::class)->apply($user, [
            'professional_category_id' => $cat->id,
            'full_name' => 'Bibek',
            'email' => 'bibek@example.com',
            'license_number' => 'LIC-SUP-1',
            'province_id' => $province->id,
            'district_id' => $district->id,
            'photo_file_id' => $suppliedPhoto->id,
            'cover_file_id' => $suppliedCover->id,
        ]);

        $this->assertSame($suppliedPhoto->id, $pro->photo_file_id);
        $this->assertSame($suppliedCover->id, $pro->cover_file_id);
        // No copy happened — still exactly the two supplied + one source File.
        $this->assertSame(3, File::query()->count());
    }

    public function test_apply_without_profile_images_leaves_image_columns_null(): void
    {
        $user = User::factory()->create();
        [$province, $district] = $this->location();
        $cat = ProfessionalCategory::factory()->create();

        $pro = app(ProfessionalRegistrationService::class)->apply($user, [
            'professional_category_id' => $cat->id,
            'full_name' => 'No Image',
            'email' => 'noimage@example.com',
            'license_number' => 'LIC-NONE-1',
            'province_id' => $province->id,
            'district_id' => $district->id,
        ]);

        $this->assertNull($pro->photo_file_id);
        $this->assertNull($pro->cover_file_id);
    }

    public function test_apply_rejects_supplied_file_of_wrong_collection(): void
    {
        $user = User::factory()->create();
        [$province, $district] = $this->location();
        $cat = ProfessionalCategory::factory()->create();

        // A private profile_photo File cannot be used as a professional_photo.
        $wrong = File::factory()->create(['scope' => 'private', 'collection' => 'profile_photo']);

        $this->expectException(ValidationException::class);
        app(ProfessionalRegistrationService::class)->apply($user, [
            'professional_category_id' => $cat->id,
            'full_name' => 'Wrong File',
            'email' => 'wrong@example.com',
            'license_number' => 'LIC-WRONG-1',
            'province_id' => $province->id,
            'district_id' => $district->id,
            'photo_file_id' => $wrong->id,
        ]);
    }

    // ---------------------------------------------------------------------
    // patchMe (updateOwn) — supplied ids, no auto-fill
    // ---------------------------------------------------------------------

    public function test_update_own_sets_supplied_image_and_leaves_omitted_untouched(): void
    {
        $existingCover = File::factory()->create(['scope' => 'public', 'collection' => 'professional_cover']);
        $pro = Professional::factory()->create(['cover_file_id' => $existingCover->id]);

        $newPhoto = File::factory()->create(['scope' => 'public', 'collection' => 'professional_photo']);

        $updated = app(ProfessionalRegistrationService::class)->updateOwn($pro, [
            'photo_file_id' => $newPhoto->id,
        ]);

        $this->assertSame($newPhoto->id, $updated->photo_file_id);
        // Omitted cover_file_id left untouched (no auto-fill on patch).
        $this->assertSame($existingCover->id, $updated->cover_file_id);
    }

    // ---------------------------------------------------------------------
    // Admin Livewire form — upload + aspect-ratio rejection
    // ---------------------------------------------------------------------

    public function test_admin_create_stores_public_photo_and_cover_files(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $cat = ProfessionalCategory::factory()->create();
        [$province, $district] = $this->location();

        Livewire::test(ProfessionalCreate::class)
            ->set('professional_category_id', $cat->id)
            ->set('full_name', 'Admin Made')
            ->set('email', 'adminmade@example.com')
            ->set('license_number', 'LIC-ADM-1')
            ->set('provinceId', $province->id)
            ->set('districtId', $district->id)
            ->set('photoUpload', UploadedFile::fake()->image('photo.jpg', 400, 400))
            ->set('coverUpload', UploadedFile::fake()->image('cover.jpg', 1600, 900))
            ->call('save')
            ->assertHasNoErrors();

        $pro = Professional::query()->where('license_number', 'LIC-ADM-1')->firstOrFail();
        $this->assertNotNull($pro->photo_file_id);
        $this->assertNotNull($pro->cover_file_id);

        $photo = File::findOrFail($pro->photo_file_id);
        $cover = File::findOrFail($pro->cover_file_id);
        $this->assertSame('public', $photo->scope);
        $this->assertSame('professional_photo', $photo->collection);
        $this->assertSame('public', $cover->scope);
        $this->assertSame('professional_cover', $cover->collection);
        Storage::disk('public')->assertExists($photo->path);
        Storage::disk('public')->assertExists($cover->path);
    }

    public function test_admin_create_rejects_wrong_aspect_ratio_photo(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $cat = ProfessionalCategory::factory()->create();
        [$province, $district] = $this->location();

        // 16:9 image where a 1:1 is required → 422 / validation error.
        Livewire::test(ProfessionalCreate::class)
            ->set('professional_category_id', $cat->id)
            ->set('full_name', 'Bad Ratio')
            ->set('email', 'bad@example.com')
            ->set('license_number', 'LIC-BAD-1')
            ->set('provinceId', $province->id)
            ->set('districtId', $district->id)
            ->set('photoUpload', UploadedFile::fake()->image('photo.jpg', 1600, 900))
            ->call('save')
            ->assertHasErrors('photoUpload');

        $this->assertDatabaseMissing('professionals', ['license_number' => 'LIC-BAD-1']);
    }

    public function test_admin_edit_replaces_cover_image(): void
    {
        Storage::fake('public');
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        [$province, $district] = $this->location();
        $pro = Professional::factory()->create([
            'province_id' => $province->id,
            'district_id' => $district->id,
        ]);

        Livewire::test(ProfessionalEdit::class, ['id' => $pro->id])
            ->set('coverUpload', UploadedFile::fake()->image('cover.jpg', 1600, 900))
            ->call('save')
            ->assertHasNoErrors();

        $pro->refresh();
        $this->assertNotNull($pro->cover_file_id);
        $cover = File::findOrFail($pro->cover_file_id);
        $this->assertSame('professional_cover', $cover->collection);
        Storage::disk('public')->assertExists($cover->path);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /** @return array{0: Province, 1: District} */
    private function location(): array
    {
        $province = Province::query()->where('is_active', true)->first()
            ?? Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $district = District::query()->where('province_id', $province->id)->where('is_active', true)->first()
            ?? District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);

        return [$province, $district];
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)), 'group' => 'professionals'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
