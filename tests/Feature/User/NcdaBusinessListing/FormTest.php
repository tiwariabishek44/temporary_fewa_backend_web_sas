<?php

namespace Tests\Feature\User\NcdaBusinessListing;

use App\Livewire\User\NcdaBusinessListing\Form;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessDirectoryAuditLog;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\Province;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Fork of Tests\Feature\User\BusinessListing\FormTest — member-facing
 * self-service form for the NCDA business directory. Each test drives one
 * state transition through the Livewire component and asserts both the
 * listing row and the audit-log entries that the underlying ListingService
 * emits.
 */
class FormTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_empty_state_submission_creates_pending_listing_and_audit_log(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $category = NcdaBusinessCategory::factory()->create();
        $this->actingAs($user, 'web');

        Livewire::test(Form::class)
            ->set('category_id', $category->id)
            ->set('business_name', 'Acme Coffee')
            ->set('phone_primary', '+9779812345678')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->set('banner_image', UploadedFile::fake()->image('banner.jpg', 800, 200))
            ->set('profile_image', UploadedFile::fake()->image('profile.png', 200, 200))
            ->call('submit')
            ->assertHasNoErrors();

        $listing = NcdaBusinessListing::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($listing);
        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $listing->status);
        $this->assertSame('Acme Coffee', $listing->business_name);

        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'actor_user_id' => $user->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_SUBMITTED,
        ]);
    }

    public function test_submission_stores_fixed_banner_and_profile_images(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $category = NcdaBusinessCategory::factory()->create();
        $this->actingAs($user, 'web');

        Livewire::test(Form::class)
            ->set('category_id', $category->id)
            ->set('business_name', 'Image Shop')
            ->set('phone_primary', '+9779812345600')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->set('banner_image', UploadedFile::fake()->image('banner.jpg', 800, 200))
            ->set('profile_image', UploadedFile::fake()->image('profile.png', 200, 200))
            ->call('submit')
            ->assertHasNoErrors();

        $listing = NcdaBusinessListing::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($listing->banner_path);
        $this->assertNotNull($listing->profile_image_path);
        Storage::disk('public')->assertExists($listing->banner_path);
        Storage::disk('public')->assertExists($listing->profile_image_path);
    }

    public function test_edit_while_active_keeps_status_active_and_logs_member_edited(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Original Name',
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
        ]);
        $this->actingAs($user, 'web');

        Livewire::test(Form::class)
            ->set('business_name', 'Updated Name')
            ->call('submit')
            ->assertHasNoErrors();

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $fresh->status);
        $this->assertSame('Updated Name', $fresh->business_name);

        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'actor_user_id' => $user->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_EDITED,
        ]);
    }

    public function test_resubmit_after_rejection_flips_status_back_to_pending(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->rejected()->create([
            'user_id' => $user->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
        ]);
        $this->actingAs($user, 'web');

        Livewire::test(Form::class)
            ->set('business_name', 'Fixed Name')
            ->call('submit')
            ->assertHasNoErrors();

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $fresh->status);
        $this->assertNull($fresh->reject_reason);
        $this->assertNull($fresh->rejected_at);

        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'actor_user_id' => $user->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_RESUBMITTED,
        ]);
    }

    public function test_unlisted_listing_is_readonly_and_cannot_be_submitted(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'status' => NcdaBusinessListing::STATUS_UNLISTED,
            'unlisted_at' => now(),
            'unlist_reason' => 'Spam',
        ]);
        $this->actingAs($user, 'web');

        $component = Livewire::test(Form::class)
            ->assertSet('readonly', true);

        // Driving submit() on an unlisted listing must not mutate the row.
        try {
            $component
                ->set('business_name', 'Try To Edit')
                ->call('submit');
        } catch (\Throwable $e) {
            // Authorization failure is expected — the policy denies update on unlisted.
        }

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_UNLISTED, $fresh->status);
        $this->assertNotSame('Try To Edit', $fresh->business_name);
        $this->assertDatabaseMissing('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_EDITED,
        ]);
    }

    public function test_submit_rejects_when_required_eav_field_is_blank(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        NcdaBusinessListingFieldDefinition::create([
            'key' => 'tax_id',
            'label_en' => 'Tax ID',
            'label_ne' => 'कर परिचय',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => true,
            'sort_order' => 1,
        ]);

        Livewire::test(Form::class)
            ->set('business_name', 'Acme Co')
            ->set('phone_primary', '+9779800000003')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['fieldValues.*']);
    }

    public function test_submit_requires_category(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $this->actingAs($user);

        Livewire::test(Form::class)
            ->set('business_name', 'My Shop')
            ->set('phone_primary', '+9779800000030')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['category_id']);
    }

    public function test_form_is_blocked_for_non_member_under_members_only_policy(): void
    {
        AppSetting::create([
            'key' => 'ncda_business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $nonMember = User::factory()->create(['is_member' => false]);

        Livewire::actingAs($nonMember, 'web')
            ->test(Form::class)
            ->assertSet('registrationBlocked', true)
            ->assertSee(__('ncda_business_directory.member.blocked_title'));
    }

    public function test_form_is_not_blocked_for_member_under_members_only_policy(): void
    {
        AppSetting::create([
            'key' => 'ncda_business_directory',
            'value_json' => ['registration_eligibility' => 'members'],
        ]);

        $member = User::factory()->create(['is_member' => true]);

        Livewire::actingAs($member, 'web')
            ->test(Form::class)
            ->assertSet('registrationBlocked', false)
            ->assertDontSee(__('ncda_business_directory.member.blocked_title'));
    }

    public function test_form_is_not_blocked_under_default_open_policy(): void
    {
        $nonMember = User::factory()->create(['is_member' => false]);

        Livewire::actingAs($nonMember, 'web')
            ->test(Form::class)
            ->assertSet('registrationBlocked', false)
            ->assertDontSee(__('ncda_business_directory.member.blocked_title'));
    }

    public function test_owner_name_is_prefilled_from_account_name_when_empty(): void
    {
        $ownerNameDef = NcdaBusinessListingFieldDefinition::create([
            'key' => 'owner_name',
            'label_en' => 'Owner Name',
            'label_ne' => 'मालिकको नाम',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => true,
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['name' => 'Sita Sharma']);
        $this->actingAs($user, 'web');

        Livewire::test(Form::class)
            ->assertSet("fieldValues.{$ownerNameDef->id}", 'Sita Sharma');
    }

    public function test_owner_name_prefill_does_not_overwrite_existing_value(): void
    {
        $ownerNameDef = NcdaBusinessListingFieldDefinition::create([
            'key' => 'owner_name',
            'label_en' => 'Owner Name',
            'label_ne' => 'मालिकको नाम',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => true,
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['name' => 'Account Name']);
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
        ]);
        $listing->fieldValues()->create([
            'field_definition_id' => $ownerNameDef->id,
            'value_text' => 'Custom Owner',
        ]);

        $this->actingAs($user, 'web');

        Livewire::test(Form::class)
            ->assertSet("fieldValues.{$ownerNameDef->id}", 'Custom Owner');
    }

    public function test_create_requires_banner_and_profile_images(): void
    {
        $user = User::factory()->create();
        $category = NcdaBusinessCategory::factory()->create();
        $this->actingAs($user, 'web');

        // No banner / profile uploads on a fresh submission → required errors.
        Livewire::test(Form::class)
            ->set('category_id', $category->id)
            ->set('business_name', 'No Images Co')
            ->set('phone_primary', '+9779800000099')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->call('submit')
            ->assertHasErrors(['banner_image', 'profile_image']);

        $this->assertNull(NcdaBusinessListing::query()->where('user_id', $user->id)->first());
    }

    public function test_edit_does_not_require_images_when_listing_already_has_them(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Existing Shop',
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_path' => 'business/banner-existing.jpg',
            'profile_image_path' => 'business/profile-existing.png',
        ]);
        $this->actingAs($user, 'web');

        // Text-only edit on a listing that already carries both images must
        // not demand re-uploading them.
        Livewire::test(Form::class)
            ->set('business_name', 'Renamed Shop')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('Renamed Shop', $listing->fresh()->business_name);
    }

    public function test_submit_persists_category(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['is_member' => true]);
        $category = NcdaBusinessCategory::factory()->create();
        $this->actingAs($user);

        Livewire::test(Form::class)
            ->set('category_id', $category->id)
            ->set('business_name', 'My Shop')
            ->set('phone_primary', '+9779800000031')
            ->set('province_id', Province::query()->value('id'))
            ->set('district_id', District::query()->value('id'))
            ->set('local_level_id', LocalLevel::query()->value('id'))
            ->set('banner_image', UploadedFile::fake()->image('banner.jpg', 800, 200))
            ->set('profile_image', UploadedFile::fake()->image('profile.png', 200, 200))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(
            $category->id,
            NcdaBusinessListing::query()->where('user_id', $user->id)->value('category_id'),
        );
    }
}
