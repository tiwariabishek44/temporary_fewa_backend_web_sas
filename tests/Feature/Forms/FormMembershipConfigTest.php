<?php

namespace Tests\Feature\Forms;

use App\Livewire\Admin\Forms\FormsTable;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\FormField;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\Permission;
use App\Models\RegistrationField;
use App\Services\Membership\FormMembershipRouter;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * FormsTable "feeds membership" config modal: persists config into forms.settings
 * (merged), gated on form_generator.update AND a membership capability (F5), with
 * the linked-member-type + identity-mapping + file-target guards (F2), and
 * admin-time provisioning of the registration fields the router reads (F5).
 */
class FormMembershipConfigTest extends TestCase
{
    use RefreshDatabase;

    /** The membership capability that, with form_generator.update, unlocks the config. */
    private const MEMBERSHIP_PERMS = ['form_generator.view', 'form_generator.update', 'membership.requests.review'];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_saves_feeds_membership_config_into_settings(): void
    {
        $admin = $this->adminWith(self::MEMBERSHIP_PERMS);
        [$memberType] = $this->seedMemberType();
        $form = $this->formWithFields(['existing' => 'kept']);

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('openMembershipConfig', $form->id)
            ->set('feedsMembership', true)
            ->set('membershipMemberTypeId', $memberType->id)
            ->set('membershipFieldMap.full_name', FormMembershipRouter::TARGET_FULL_NAME)
            ->set('membershipFieldMap.email', FormMembershipRouter::TARGET_EMAIL)
            ->set('membershipFieldMap.phone', FormMembershipRouter::TARGET_PHONE)
            ->call('saveMembershipConfig')
            ->assertHasNoErrors()
            ->assertSet('showMembershipModal', false);

        $settings = $form->fresh()->settings;
        $this->assertTrue($settings['feeds_membership']);
        $this->assertSame($memberType->id, $settings['member_type_id']);
        $this->assertSame(FormMembershipRouter::TARGET_EMAIL, $settings['field_map']['email']);
        // Merge, not overwrite: pre-existing sibling settings keys survive.
        $this->assertSame('kept', $settings['existing']);
    }

    public function test_saving_with_photo_provisions_the_photo_registration_field(): void
    {
        $admin = $this->adminWith(self::MEMBERSHIP_PERMS);
        [$memberType, $membershipType] = $this->seedMemberType();
        $form = $this->formWithFields();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('openMembershipConfig', $form->id)
            ->set('feedsMembership', true)
            ->set('membershipMemberTypeId', $memberType->id)
            ->set('membershipFieldMap.email', FormMembershipRouter::TARGET_EMAIL)
            ->set('membershipFieldMap.photo', FormMembershipRouter::TARGET_PROFILE_PHOTO)
            ->set('membershipFieldMap.dob', 'date_of_birth')
            ->call('saveMembershipConfig')
            ->assertHasNoErrors();

        // The admin-time provisioner created a maps_to=profile_photo file field
        // attached to the chosen membership type (the router only READS it).
        $photo = RegistrationField::where('code', 'profile_photo')->first();
        $this->assertNotNull($photo);
        $this->assertSame('profile_photo', $photo->options['maps_to'] ?? null);
        $this->assertSame(RegistrationField::TYPE_FILE, $photo->field_type);
        $this->assertContains($membershipType->id, array_map('intval', $photo->for_membership_type_ids ?? []));

        // The custom date target got a date field attached too.
        $dob = RegistrationField::where('code', 'date_of_birth')->first();
        $this->assertNotNull($dob);
        $this->assertSame(RegistrationField::TYPE_DATE, $dob->field_type);
    }

    public function test_file_target_only_allowed_from_file_field(): void
    {
        $admin = $this->adminWith(self::MEMBERSHIP_PERMS);
        [$memberType] = $this->seedMemberType();
        $form = $this->formWithFields();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('openMembershipConfig', $form->id)
            ->set('feedsMembership', true)
            ->set('membershipMemberTypeId', $memberType->id)
            ->set('membershipFieldMap.email', FormMembershipRouter::TARGET_EMAIL)
            // full_name is a TEXT field — mapping it to profile_photo must be rejected.
            ->set('membershipFieldMap.full_name', FormMembershipRouter::TARGET_PROFILE_PHOTO)
            ->call('saveMembershipConfig')
            ->assertHasErrors('membershipFieldMap');

        $this->assertNull($form->fresh()->settings['feeds_membership'] ?? null);
    }

    public function test_disabling_persists_false(): void
    {
        $admin = $this->adminWith(self::MEMBERSHIP_PERMS);
        $form = $this->formWithFields();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('openMembershipConfig', $form->id)
            ->set('feedsMembership', false)
            ->call('saveMembershipConfig')
            ->assertHasNoErrors();

        $this->assertFalse($form->fresh()->settings['feeds_membership']);
        $this->assertNull($form->fresh()->settings['member_type_id']);
    }

    public function test_flagged_config_requires_linked_member_type(): void
    {
        $admin = $this->adminWith(self::MEMBERSHIP_PERMS);
        $form = $this->formWithFields();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('openMembershipConfig', $form->id)
            ->set('feedsMembership', true)
            ->set('membershipMemberTypeId', null)
            ->call('saveMembershipConfig')
            ->assertHasErrors('membershipMemberTypeId');

        $this->assertNull($form->fresh()->settings['feeds_membership'] ?? null);
    }

    public function test_flagged_config_requires_email_or_phone_mapping(): void
    {
        $admin = $this->adminWith(self::MEMBERSHIP_PERMS);
        [$memberType] = $this->seedMemberType();
        $form = $this->formWithFields();

        Livewire::actingAs($admin, 'admin')
            ->test(FormsTable::class)
            ->call('openMembershipConfig', $form->id)
            ->set('feedsMembership', true)
            ->set('membershipMemberTypeId', $memberType->id)
            ->set('membershipFieldMap.full_name', FormMembershipRouter::TARGET_FULL_NAME)
            ->call('saveMembershipConfig')
            ->assertHasErrors('membershipFieldMap');

        $this->assertNull($form->fresh()->settings['feeds_membership'] ?? null);
    }

    public function test_config_requires_form_generator_update(): void
    {
        // Has the membership capability + view, but NOT form_generator.update.
        $this->adminWith(['form_generator.view', 'membership.requests.review']);
        $form = $this->formWithFields();

        $this->assertAborts403(fn () => (new FormsTable)->openMembershipConfig($form->id));
    }

    public function test_config_requires_membership_capability(): void
    {
        // A forms-only admin (view + update) must NOT be able to enable member minting.
        $this->adminWith(['form_generator.view', 'form_generator.update']);
        $form = $this->formWithFields();

        $this->assertAborts403(fn () => (new FormsTable)->openMembershipConfig($form->id));
    }

    private function assertAborts403(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a 403 HttpException.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /**
     * @return array{0: MemberType, 1: MembershipType}
     */
    private function seedMemberType(): array
    {
        $membershipType = MembershipType::factory()->create(['name_en' => 'Silver']);

        $memberType = MemberType::create([
            'slug' => 'silver-'.Str::lower(Str::random(5)),
            'name_en' => 'Silver Members',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'is_active' => true, 'public_visible' => true, 'registration_open' => true, 'order_index' => 1,
        ]);

        return [$memberType, $membershipType];
    }

    /**
     * @param  array<string, mixed>  $extraSettings
     */
    private function formWithFields(array $extraSettings = []): Form
    {
        $form = Form::factory()->create([
            'settings' => $extraSettings === [] ? null : $extraSettings,
        ]);

        $defs = [
            'full_name' => FieldType::TEXT,
            'email' => FieldType::EMAIL,
            'phone' => FieldType::PHONE,
            'dob' => FieldType::DATE,
            'photo' => FieldType::IMAGE,
            'slip' => FieldType::FILE,
        ];
        $sort = 0;
        foreach ($defs as $key => $type) {
            FormField::create([
                'form_id' => $form->id, 'key' => $key, 'type' => $type,
                'label_en' => Str::headline($key), 'sort_order' => $sort++,
            ]);
        }

        return $form;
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
                    'group' => str_contains($name, 'membership') ? 'membership' : 'form_generator',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
