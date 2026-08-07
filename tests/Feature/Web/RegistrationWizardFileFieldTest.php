<?php

namespace Tests\Feature\Web;

use App\Livewire\Public\RegistrationWizard;
use App\Models\File as FileModel;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationWizardFileFieldTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create a membership type carrying a single `file` registration field and
     * return both. The field accepts images up to 2 MB and is single-upload.
     */
    private function typeWithFileField(array $options = []): array
    {
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
        ]);

        $field = RegistrationField::create([
            'code' => 'profile_photo',
            'field_type' => RegistrationField::TYPE_FILE,
            'label_en' => 'Profile Photo',
            'label_ne' => 'प्रोफाइल तस्बिर',
            'options' => array_merge([
                'accept' => ['image/jpeg', 'image/png'],
                'max_kb' => 2048,
                'multiple' => false,
            ], $options),
            'order_index' => 1,
            'is_active' => true,
            'for_membership_type_ids' => [$type->id],
        ]);

        return [$type, $field];
    }

    public function test_uploading_a_file_field_stores_a_file_and_sets_the_field_value_to_its_id(): void
    {
        Storage::fake('private');
        [$type, $field] = $this->typeWithFileField();

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.file@example.com')->set('phone', '9800000111')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->assertSee('Profile Photo')
            ->set('fieldFiles.profile_photo', File::image('photo.jpg'))
            ->assertHasNoErrors();

        // The field value is now a positive int (a files.id).
        $fileId = $component->get('fieldValues.profile_photo');
        $this->assertIsInt($fileId);
        $this->assertGreaterThan(0, $fileId);

        // A files row exists for the registration_field collection.
        $file = FileModel::find($fileId);
        $this->assertNotNull($file);
        $this->assertSame('registration_field', $file->collection);
        $this->assertSame('private', $file->scope);
    }

    public function test_completing_the_wizard_persists_the_file_id_into_field_values_and_json(): void
    {
        Storage::fake('private');
        [$type, $field] = $this->typeWithFileField();

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.filepersist@example.com')->set('phone', '9800000222')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('fieldFiles.profile_photo', File::image('photo.jpg'))
            ->assertHasNoErrors()
            ->call('saveFields')
            ->assertHasNoErrors()
            ->assertSet('currentStep', 5)
            ->set('acceptTerms', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('register.submitted'));

        $fileId = (int) $component->get('fieldValues.profile_photo');
        $this->assertGreaterThan(0, $fileId);

        $request = MembershipRequest::where('email', 'jane.filepersist@example.com')->firstOrFail();

        // Normalized field-value row carries the files.id (stored as a string).
        $this->assertDatabaseHas('membership_request_field_values', [
            'membership_request_id' => $request->id,
            'registration_field_id' => $field->id,
            'value' => (string) $fileId,
        ]);

        // custom_field_values JSON carries the same id under the field code.
        $custom = $request->custom_field_values ?? [];
        $this->assertArrayHasKey('profile_photo', $custom);
        $this->assertEquals($fileId, (int) $custom['profile_photo']);
    }

    public function test_multiple_file_field_appends_ids_into_an_array(): void
    {
        Storage::fake('private');
        [$type, $field] = $this->typeWithFileField(['multiple' => true]);

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.multifile@example.com')->set('phone', '9800000333')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('fieldFiles.profile_photo', File::image('one.jpg'))
            ->assertHasNoErrors()
            ->set('fieldFiles.profile_photo', File::image('two.jpg'))
            ->assertHasNoErrors();

        $ids = $component->get('fieldValues.profile_photo');
        $this->assertIsArray($ids);
        $this->assertCount(2, $ids);
        foreach ($ids as $id) {
            $this->assertNotNull(FileModel::find($id));
        }
    }

    public function test_disallowed_mime_is_rejected_and_field_value_stays_empty(): void
    {
        Storage::fake('private');
        // Accept only PDF; uploading an image must fail the accept check.
        [$type, $field] = $this->typeWithFileField(['accept' => ['application/pdf']]);

        $component = Livewire::test(RegistrationWizard::class)
            ->set('membershipTypeId', $type->id)->call('selectType')
            ->set('name', 'Jane Doe')->set('email', 'jane.badmime@example.com')->set('phone', '9800000444')
            ->set('password', 'secret123')->call('saveAccount')
            ->assertSet('currentStep', 3)
            ->set('fieldFiles.profile_photo', File::image('photo.jpg'))
            ->assertHasErrors('fieldFiles.profile_photo');

        $this->assertNull($component->get('fieldValues.profile_photo'));
        $this->assertSame(0, FileModel::query()->where('collection', 'registration_field')->count());
    }
}
