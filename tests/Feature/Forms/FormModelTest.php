<?php

namespace Tests\Feature\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Support\Forms\FieldType;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class FormModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_has_ordered_fields_and_casts_json(): void
    {
        $form = Form::factory()->create(['notify_emails' => ['a@x.com']]);
        FormField::factory()->for($form)->create(['key' => 'b', 'sort_order' => 20]);
        FormField::factory()->for($form)->create(['key' => 'a', 'sort_order' => 10]);

        $this->assertIsArray($form->fresh()->notify_emails);
        $this->assertSame(['a@x.com'], $form->fresh()->notify_emails);
        $this->assertSame(['a', 'b'], $form->fresh()->fields->pluck('key')->all());
        $this->assertSame('draft', $form->status);
    }

    public function test_is_accepting_respects_status_and_window(): void
    {
        $open = Form::factory()->create(['status' => 'published']);
        $draft = Form::factory()->create(['status' => 'draft']);
        $closed = Form::factory()->create(['status' => 'published', 'closes_at' => now()->subDay()]);
        $notYetOpen = Form::factory()->create(['status' => 'published', 'opens_at' => now()->addDay()]);

        $this->assertTrue($open->isAcceptingSubmissions());
        $this->assertFalse($draft->isAcceptingSubmissions());
        $this->assertFalse($closed->isAcceptingSubmissions());
        $this->assertFalse($notYetOpen->isAcceptingSubmissions());
    }

    public function test_max_submissions_cap_blocks_when_reached(): void
    {
        $form = Form::factory()->create(['status' => 'published', 'max_submissions' => 1]);
        $this->assertTrue($form->isAcceptingSubmissions());

        $form->submissions()->create([
            'answers' => ['x' => 'y'],
            'submitted_at' => now(),
        ]);

        $this->assertFalse($form->fresh()->isAcceptingSubmissions());
    }

    public function test_form_uses_slug_as_route_key_and_casts_submission_answers(): void
    {
        $form = Form::factory()->create(['slug' => 'my-survey']);
        $this->assertSame('slug', $form->getRouteKeyName());

        $submission = $form->submissions()->create([
            'answers' => ['name' => 'Ram', 'tags' => ['a', 'b']],
            'submitted_at' => now(),
        ]);

        $this->assertIsArray($submission->fresh()->answers);
        $this->assertSame(['a', 'b'], $submission->fresh()->answers['tags']);
        $this->assertTrue($submission->form->is($form));
    }

    public function test_field_helpers_for_options_and_bilingual_label(): void
    {
        $form = Form::factory()->create();
        $text = FormField::factory()->for($form)->create([
            'key' => 'name', 'type' => FieldType::TEXT, 'label_en' => 'Name', 'label_ne' => null,
        ]);
        $select = FormField::factory()->for($form)->create([
            'key' => 'choice', 'type' => FieldType::SELECT, 'label_en' => 'Choice', 'label_ne' => 'छनोट',
        ]);

        $this->assertFalse($text->hasOptions());
        $this->assertTrue($select->hasOptions());

        $this->assertSame('Name', $text->label('en'));
        $this->assertSame('Name', $text->label('ne')); // falls back to _en when _ne is null
        $this->assertSame('छनोट', $select->label('ne'));
        $this->assertSame('Choice', $select->label('en'));
    }

    public function test_field_type_catalog_has_thirteen_types(): void
    {
        // 13 since the IMAGE type (auto cover-crop uploader) was added alongside
        // the original 12.
        $this->assertCount(13, FieldType::ALL);
        $this->assertContains(FieldType::LOCATION, FieldType::ALL);
        $this->assertContains(FieldType::FILE, FieldType::ALL);
        $this->assertContains(FieldType::IMAGE, FieldType::ALL);
        // IMAGE is NOT a choice type (no option set).
        $this->assertNotContains(FieldType::IMAGE, FieldType::CHOICE);
        $this->assertSame(
            [FieldType::SELECT, FieldType::RADIO, FieldType::CHECKBOX],
            FieldType::CHOICE
        );
    }
}
