<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberCreate;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\Permission;
use App\Models\RegistrationField;
use Illuminate\Http\Testing\File as FakeFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberCreateFileFieldTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_member_with_file_field(): void
    {
        Storage::fake('private');

        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            [
                'display_name' => 'Membership manage',
                'group' => 'membership',
            ],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '21',
            'name_en' => 'File Type',
        ]);

        $fileField = RegistrationField::create([
            'code' => 'registration_certificate',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Registration Certificate',
            'label_ne' => 'दर्ता प्रमाणपत्र',
            'order_index' => 1,
            'is_active' => true,
            'options' => [
                'accept' => ['image/jpeg', 'image/png'],
                'max_kb' => 5120,
                'multiple' => false,
            ],
        ]);

        RegistrationField::query()->each(fn ($f) => $f->update([
            'for_membership_type_ids' => array_unique([...($f->for_membership_type_ids ?? []), $membershipType->id]),
        ]));

        Livewire::test(MemberCreate::class)
            ->set('membershipTypeId', $membershipType->id)
            ->set('name', 'File Member')
            ->set('email', 'file-member@example.com')
            ->set('phone', '+977-1-5550021')
            ->set('termStart', [
                'calendar' => 'ad',
                'date' => '2026-01-15',
                'bs' => ['y' => '', 'm' => '', 'd' => ''],
            ])
            ->set('fieldFiles.'.$fileField->code, FakeFile::image('id.jpg'))
            ->set('password', 'SecurePass1!')
            ->set('password_confirmation', 'SecurePass1!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        // A files row was created in the registration_field collection.
        $file = File::query()
            ->where('collection', 'registration_field')
            ->where('scope', 'private')
            ->latest('id')
            ->firstOrFail();

        Storage::disk('private')->assertExists($file->path);

        $member = Member::query()
            ->with('latestMembershipRequest')
            ->whereHas('user', fn ($q) => $q->where('email', 'file-member@example.com'))
            ->firstOrFail();

        /** @var MembershipRequest $request */
        $request = $member->latestMembershipRequest;
        $this->assertNotNull($request);

        // Normalized field value row stores the files.id.
        $fieldValueRow = MembershipRequestFieldValue::query()
            ->where('membership_request_id', $request->id)
            ->where('registration_field_id', $fileField->id)
            ->firstOrFail();

        $this->assertSame((string) $file->id, (string) $fieldValueRow->value);

        // custom_field_values JSON mirror holds the files.id too.
        $this->assertSame($file->id, $request->custom_field_values[$fileField->code] ?? null);
    }
}
