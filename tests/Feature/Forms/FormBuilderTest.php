<?php

namespace Tests\Feature\Forms;

use App\Livewire\Admin\Forms\FormBuilder;
use App\Models\AdminUser;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Permission;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Event;
use Livewire\Attributes\Locked;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 6 — FormBuilder: meta editing + field modal CRUD + drag-drop reorder.
 *
 * Mirrors BusinessDirectory FieldsConfig (reorder/modal) and the loans admin
 * test setup (admin guard + permissions).
 */
class FormBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_mode_saves_meta_and_generates_unique_slug(): void
    {
        $this->adminWith(['form_generator.create']);

        Livewire::test(FormBuilder::class)
            ->set('meta.title_en', 'Volunteer Sign-up')
            ->set('meta.title_ne', 'स्वयंसेवक')
            ->set('meta.description_en', 'Join us')
            ->call('save')
            ->assertHasNoErrors();

        $form = Form::firstOrFail();
        $this->assertSame('Volunteer Sign-up', $form->title_en);
        $this->assertSame('स्वयंसेवक', $form->title_ne);
        $this->assertSame('volunteer-sign-up', $form->slug);
    }

    public function test_slug_is_made_unique_on_collision(): void
    {
        $this->adminWith(['form_generator.create']);
        Form::factory()->create(['slug' => 'survey', 'title_en' => 'Survey']);

        Livewire::test(FormBuilder::class)
            ->set('meta.title_en', 'Survey')
            ->call('save');

        $this->assertDatabaseHas('forms', ['slug' => 'survey-2']);
    }

    public function test_title_en_is_required(): void
    {
        $this->adminWith(['form_generator.create']);

        Livewire::test(FormBuilder::class)
            ->set('meta.title_en', '')
            ->call('save')
            ->assertHasErrors(['meta.title_en' => 'required']);

        $this->assertSame(0, Form::count());
    }

    public function test_edit_mode_loads_and_updates_existing_form(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create(['title_en' => 'Old', 'max_submissions' => null]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->assertSet('meta.title_en', 'Old')
            ->set('meta.title_en', 'New Title')
            ->set('meta.max_submissions', 50)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('New Title', $form->fresh()->title_en);
        $this->assertSame(50, $form->fresh()->max_submissions);
    }

    public function test_add_field_appends_with_sort_gap_and_auto_key(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::TEXT)
            ->set('field.label_en', 'Full Name')
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->firstOrFail();
        $this->assertSame('full_name', $field->key);
        $this->assertSame(0, $field->sort_order);

        // Second field gets the next gap-of-10 slot.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::EMAIL)
            ->set('field.label_en', 'Email Address')
            ->call('saveField');

        $second = $form->fields()->where('key', 'email_address')->firstOrFail();
        $this->assertSame(10, $second->sort_order);
    }

    public function test_duplicate_label_produces_collision_safe_key(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        FormField::factory()->for($form)->create(['key' => 'name', 'label_en' => 'Name']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::TEXT)
            ->set('field.label_en', 'Name')
            ->call('saveField')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('form_fields', ['form_id' => $form->id, 'key' => 'name_2']);
    }

    public function test_choice_type_requires_at_least_one_option(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::SELECT)
            ->set('field.label_en', 'Pick one')
            ->set('field.options_json', [])
            ->call('saveField')
            ->assertHasErrors(['field.options_json']);
    }

    public function test_editing_an_existing_field_updates_it(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $field = FormField::factory()->for($form)->create(['label_en' => 'Original', 'key' => 'original']);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('editField', $field->id)
            ->assertSet('field.label_en', 'Original')
            ->set('field.label_en', 'Updated')
            ->call('saveField')
            ->assertHasNoErrors();

        $this->assertSame('Updated', $field->fresh()->label_en);
        // Key is stable on edit (not regenerated from the new label).
        $this->assertSame('original', $field->fresh()->key);
    }

    public function test_remove_field_deletes_it(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $field = FormField::factory()->for($form)->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('removeField', $field->id);

        $this->assertDatabaseMissing('form_fields', ['id' => $field->id]);
    }

    public function test_reorder_respreads_sort_order(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $a = FormField::factory()->for($form)->create(['key' => 'a', 'sort_order' => 0]);
        $b = FormField::factory()->for($form)->create(['key' => 'b', 'sort_order' => 10]);
        $c = FormField::factory()->for($form)->create(['key' => 'c', 'sort_order' => 20]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('reorder', [$c->id, $a->id, $b->id]);

        $this->assertSame(0, $c->fresh()->sort_order);
        $this->assertSame(10, $a->fresh()->sort_order);
        $this->assertSame(20, $b->fresh()->sort_order);

        $ordered = $form->fields()->pluck('key')->all();
        $this->assertSame(['c', 'a', 'b'], $ordered);
    }

    public function test_member_match_picker_only_accepts_phone_fields(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $text = FormField::factory()->for($form)->ofType(FieldType::TEXT)->create(['key' => 'name']);
        $phone = FormField::factory()->for($form)->ofType(FieldType::PHONE)->create(['key' => 'mobile']);

        // A non-phone field id is rejected.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.member_match_field_id', $text->id)
            ->call('save')
            ->assertHasErrors(['meta.member_match_field_id']);

        $this->assertNull($form->fresh()->member_match_field_id);

        // A phone field id is accepted.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.member_match_field_id', $phone->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($phone->id, $form->fresh()->member_match_field_id);
    }

    public function test_save_field_requires_update_permission(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // Build the component while authorized, then strip the permission and
        // call saveField directly (Livewire state persists; mount()'s gate is
        // not re-run on the action).
        $component = new FormBuilder;
        $component->mount($form->slug);

        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component->field = $component->field; // current buffer
        $component->field['type'] = FieldType::TEXT;
        $component->field['label_en'] = 'Sneaky';

        try {
            $component->saveField();
            $this->fail('Expected saveField() to abort 403 without form_generator.update.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('form_fields', ['key' => 'sneaky']);
    }

    public function test_form_id_property_is_locked_against_snapshot_tampering(): void
    {
        // A tampered formId in the Livewire snapshot must not be honoured —
        // #[Locked] makes the property non-client-writable so an admin can't
        // retarget another tenant form by editing the request payload.
        $reflection = new \ReflectionProperty(FormBuilder::class, 'formId');
        $this->assertNotEmpty(
            $reflection->getAttributes(Locked::class),
            'formId must carry the #[Locked] attribute.'
        );
    }

    public function test_schedule_is_stored_in_utc_from_kathmandu_and_round_trips(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // 10:00 Kathmandu (UTC+5:45) → 04:15 UTC on the wire.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.opens_at', '2026-07-01T10:00')
            ->set('meta.closes_at', '2026-07-02T18:30')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $form->fresh();
        $this->assertSame('2026-07-01 04:15:00', $fresh->opens_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-02 12:45:00', $fresh->closes_at->utc()->format('Y-m-d H:i:s'));

        // Display round-trips back to the original Kathmandu wall-clock value.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->assertSet('meta.opens_at', '2026-07-01T10:00')
            ->assertSet('meta.closes_at', '2026-07-02T18:30');
    }

    public function test_retyping_the_member_match_field_away_from_phone_clears_the_pointer(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $phone = FormField::factory()->for($form)->ofType(FieldType::PHONE)->create(['key' => 'mobile']);
        $form->update(['member_match_field_id' => $phone->id]);

        // Edit that same field and change its type to text.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('editField', $phone->id)
            ->set('field.type', FieldType::TEXT)
            ->call('saveField')
            ->assertHasNoErrors()
            ->assertSet('meta.member_match_field_id', null);

        $this->assertNull($form->fresh()->member_match_field_id);
    }

    public function test_removing_the_member_match_field_clears_the_pointer(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();
        $phone = FormField::factory()->for($form)->ofType(FieldType::PHONE)->create(['key' => 'mobile']);
        $form->update(['member_match_field_id' => $phone->id]);

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('removeField', $phone->id);

        $this->assertNull($form->fresh()->member_match_field_id);
        $this->assertDatabaseMissing('form_fields', ['id' => $phone->id]);
    }

    public function test_invalid_notify_email_fails_validation(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.notify_emails_text', 'good@example.com, not-an-email')
            ->call('save')
            ->assertHasErrors(['meta.notify_emails_text']);

        $this->assertNull($form->fresh()->notify_emails);

        // A clean list passes and persists as an array.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->set('meta.notify_emails_text', 'a@example.com, b@example.com')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['a@example.com', 'b@example.com'], $form->fresh()->notify_emails);
    }

    public function test_image_field_persists_the_aspect_ratio_in_settings(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::IMAGE)
            ->set('field.label_en', 'Profile Photo')
            ->set('field.settings_json.aspect_ratio', '16:9')
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->where('key', 'profile_photo')->firstOrFail();
        $this->assertSame(FieldType::IMAGE, $field->type);
        // compactSettings must NOT drop aspect_ratio for the image type (the
        // unknown-type `return []` default would otherwise silently strip it).
        $this->assertSame('16:9', $field->settings_json['aspect_ratio']);
    }

    public function test_image_field_rejects_an_aspect_ratio_outside_the_allowed_set(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::IMAGE)
            ->set('field.label_en', 'Bad Ratio')
            ->set('field.settings_json.aspect_ratio', '5:7') // not one of the 7 allowed
            ->call('saveField')
            ->assertHasErrors(['field.settings_json.aspect_ratio']);

        $this->assertSame(0, $form->fields()->count());
    }

    public function test_image_field_with_no_ratio_saves_with_null_settings(): void
    {
        $this->adminWith(['form_generator.update']);
        $form = Form::factory()->create();

        // An empty aspect_ratio is valid (nullable) and compacts to no settings —
        // the submit path then stores the original photo uncropped.
        Livewire::test(FormBuilder::class, ['form' => $form->slug])
            ->call('startField')
            ->set('field.type', FieldType::IMAGE)
            ->set('field.label_en', 'Any Photo')
            ->call('saveField')
            ->assertHasNoErrors();

        $field = $form->fields()->where('key', 'any_photo')->firstOrFail();
        $this->assertNull($field->settings_json);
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
