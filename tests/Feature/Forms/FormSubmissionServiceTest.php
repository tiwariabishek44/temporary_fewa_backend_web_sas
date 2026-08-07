<?php

namespace Tests\Feature\Forms;

use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\Member;
use App\Models\User;
use App\Services\Forms\FormSubmissionService;
use App\Support\Forms\FieldType;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 9 — FormSubmissionService orchestrates spec §7 steps 3-6: store files
 * (private, form-uploads), assemble answers JSON, normalize the member-match
 * phone → respondent_phone/name/member_id, persist the row, and enforce the
 * submission cap atomically. Honeypot/timing live in the controller; the service
 * is only called when the form is accepting.
 */
class FormSubmissionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): FormSubmissionService
    {
        return app(FormSubmissionService::class);
    }

    private function request(array $files = []): Request
    {
        $request = Request::create('/forms/x', 'POST', [], [], $files, [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_USER_AGENT' => 'PHPUnit-Bot/1.0',
        ]);

        return $request;
    }

    public function test_persists_answers_and_records_respondent_metadata(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'full_name', 'type' => FieldType::TEXT]);
        $phone = FormField::factory()->for($form)->create(['key' => 'phone', 'type' => FieldType::PHONE]);
        $form->update(['member_match_field_id' => $phone->id]);

        $validated = ['answers' => ['full_name' => 'Sita Rai', 'phone' => '9812345678']];

        $submission = $this->service()->submit($form->fresh()->load('fields'), $validated, $this->request());

        $this->assertInstanceOf(FormSubmission::class, $submission);
        $this->assertSame('Sita Rai', $submission->answers['full_name']);
        $this->assertSame('9812345678', $submission->answers['phone']);
        $this->assertSame('9812345678', $submission->respondent_phone);
        $this->assertSame('203.0.113.9', $submission->ip_address);
        $this->assertNotNull($submission->submitted_at);
        $this->assertNull($submission->member_id);
    }

    public function test_links_member_on_unique_phone_match(): void
    {
        $user = User::factory()->create(['name' => 'Hari Thapa', 'phone' => '+977-9811111111']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $form = Form::factory()->published()->create();
        $phone = FormField::factory()->for($form)->create(['key' => 'phone', 'type' => FieldType::PHONE]);
        $form->update(['member_match_field_id' => $phone->id]);

        $validated = ['answers' => ['phone' => '98 1111 1111']];

        $submission = $this->service()->submit($form->fresh()->load('fields'), $validated, $this->request());

        $this->assertSame($member->id, $submission->member_id);
        $this->assertSame('Hari Thapa', $submission->respondent_name);
    }

    public function test_no_member_match_leaves_member_null(): void
    {
        $form = Form::factory()->published()->create();
        $phone = FormField::factory()->for($form)->create(['key' => 'phone', 'type' => FieldType::PHONE]);
        $form->update(['member_match_field_id' => $phone->id]);

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['phone' => '9800000000']],
            $this->request(),
        );

        $this->assertNull($submission->member_id);
        $this->assertSame('9800000000', $submission->respondent_phone);
    }

    public function test_checkbox_array_and_location_object_are_stored_as_given(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'topics', 'type' => FieldType::CHECKBOX,
            'options_json' => [['value' => 'a', 'label_en' => 'A'], ['value' => 'b', 'label_en' => 'B']],
        ]);
        FormField::factory()->for($form)->create(['key' => 'where', 'type' => FieldType::LOCATION]);

        $validated = ['answers' => [
            'topics' => ['a', 'b'],
            'where' => ['province_id' => 1, 'district_id' => 2, 'local_level_id' => 3],
        ]];

        $submission = $this->service()->submit($form->fresh()->load('fields'), $validated, $this->request());

        $this->assertSame(['a', 'b'], $submission->answers['topics']);
        $this->assertSame(['province_id' => 1, 'district_id' => 2, 'local_level_id' => 3], $submission->answers['where']);
    }

    public function test_single_file_is_stored_private_and_answer_holds_file_id(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'doc', 'type' => FieldType::FILE,
            'settings_json' => ['accept' => ['pdf'], 'max_kb' => 2048, 'multiple' => false],
        ]);

        $upload = UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf');
        $validated = ['answers' => ['doc' => $upload]];

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            $validated,
            $this->request(['answers' => ['doc' => $upload]]),
        );

        $fileId = $submission->answers['doc'];
        $this->assertIsInt($fileId);

        $file = File::findOrFail($fileId);
        $this->assertSame('private', $file->scope);
        $this->assertSame('form-uploads', $file->collection);
        Storage::disk('private')->assertExists($file->path);
    }

    public function test_multiple_files_store_array_of_ids(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'pics', 'type' => FieldType::FILE,
            'settings_json' => ['accept' => ['png'], 'max_kb' => 2048, 'multiple' => true],
        ]);

        $files = [
            UploadedFile::fake()->image('a.png'),
            UploadedFile::fake()->image('b.png'),
        ];
        $validated = ['answers' => ['pics' => $files]];

        $submission = $this->service()->submit($form->fresh()->load('fields'), $validated, $this->request());

        $ids = $submission->answers['pics'];
        $this->assertCount(2, $ids);
        foreach ($ids as $id) {
            $this->assertSame('form-uploads', File::findOrFail($id)->collection);
        }
    }

    public function test_image_field_is_cover_cropped_to_the_aspect_ratio_and_stored_private(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE,
            'settings_json' => ['aspect_ratio' => '1:1'],
        ]);

        // A 1200×600 (2:1) source cover-cropped to 1:1 yields an exact square
        // (the largest centered 600×600 region) — deterministic, so we can assert
        // width === height precisely.
        $upload = UploadedFile::fake()->image('portrait.jpg', 1200, 600);
        $validated = ['answers' => ['photo' => $upload]];

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            $validated,
            $this->request(['answers' => ['photo' => $upload]]),
        );

        $fileId = $submission->answers['photo'];
        $this->assertIsInt($fileId);

        $file = File::findOrFail($fileId);
        $this->assertSame('private', $file->scope);
        $this->assertSame('form-uploads', $file->collection);
        Storage::disk('private')->assertExists($file->path);

        // The STORED bytes must carry the cropped dimensions (crop actually ran).
        $bytes = Storage::disk('private')->get($file->path);
        [$w, $h] = getimagesizefromstring($bytes);
        $this->assertGreaterThan(0, $w);
        $this->assertSame($w, $h, 'A 1:1 aspect ratio must produce a square image.');
        // And it must be strictly smaller than the 1200-wide original (cropped).
        $this->assertLessThan(1200, $w);
    }

    public function test_image_field_16_9_crops_to_the_target_ratio(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'cover', 'type' => FieldType::IMAGE,
            'settings_json' => ['aspect_ratio' => '16:9'],
        ]);

        // 800×800 square cover-cropped to 16:9 → width stays 800, height = 450.
        $upload = UploadedFile::fake()->image('square.jpg', 800, 800);

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['cover' => $upload]],
            $this->request(['answers' => ['cover' => $upload]]),
        );

        $file = File::findOrFail($submission->answers['cover']);
        $bytes = Storage::disk('private')->get($file->path);
        [$w, $h] = getimagesizefromstring($bytes);

        // Ratio matches 16:9 within a 1px rounding tolerance.
        $this->assertEqualsWithDelta(16 / 9, $w / $h, 0.02, 'Stored image must match the 16:9 aspect ratio.');
        $this->assertSame(800, $w);
        $this->assertSame(450, $h);
    }

    public function test_image_field_without_aspect_ratio_stores_the_original_uncropped(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE,
            'settings_json' => null, // no aspect_ratio → no crop
        ]);

        $upload = UploadedFile::fake()->image('as-is.jpg', 1000, 400);

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['photo' => $upload]],
            $this->request(['answers' => ['photo' => $upload]]),
        );

        $file = File::findOrFail($submission->answers['photo']);
        $bytes = Storage::disk('private')->get($file->path);
        [$w, $h] = getimagesizefromstring($bytes);

        // Original dimensions preserved — no crop happened.
        $this->assertSame(1000, $w);
        $this->assertSame(400, $h);
    }

    public function test_image_exceeding_the_pixel_guard_is_stored_uncropped_without_decoding(): void
    {
        // Decompression-bomb belt-and-suspenders: an image past the per-side pixel
        // guard, submitted STRAIGHT to the service (bypassing request validation),
        // must BAIL before any decode and store the original bytes uncropped —
        // never a GD memory_limit FATAL / 500. 6001×10 is 1px over the cap but
        // trivially small to allocate for the test.
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE,
            'settings_json' => ['aspect_ratio' => '1:1'],
        ]);

        $upload = UploadedFile::fake()->image('wide.jpg', 6001, 10);

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['photo' => $upload]],
            $this->request(['answers' => ['photo' => $upload]]),
        );

        $file = File::findOrFail($submission->answers['photo']);
        [$w, $h] = getimagesizefromstring(Storage::disk('private')->get($file->path));

        // Original dimensions preserved — the guard bailed instead of cropping.
        $this->assertSame(6001, $w);
        $this->assertSame(10, $h);
    }

    public function test_image_field_falls_back_to_storing_the_original_when_bytes_are_not_a_real_image(): void
    {
        Storage::fake('private');

        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'photo', 'type' => FieldType::IMAGE,
            'settings_json' => ['aspect_ratio' => '4:3'],
        ]);

        // A file that claims to be a jpg but is not a decodable image: the crop
        // must degrade gracefully (store the original) instead of throwing.
        $upload = UploadedFile::fake()->create('not-really.jpg', 8, 'image/jpeg');

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['photo' => $upload]],
            $this->request(['answers' => ['photo' => $upload]]),
        );

        $fileId = $submission->answers['photo'];
        $this->assertIsInt($fileId, 'A non-decodable image must still persist a File id (no 500).');

        $file = File::findOrFail($fileId);
        $this->assertSame('form-uploads', $file->collection);
        Storage::disk('private')->assertExists($file->path);
    }

    public function test_only_defined_field_keys_are_persisted(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create(['key' => 'a', 'type' => FieldType::TEXT]);

        $validated = ['answers' => ['a' => 'keep', 'evil' => 'drop', 'b' => 'unknown']];

        $submission = $this->service()->submit($form->fresh()->load('fields'), $validated, $this->request());

        $this->assertArrayHasKey('a', $submission->answers);
        $this->assertArrayNotHasKey('evil', $submission->answers);
        $this->assertArrayNotHasKey('b', $submission->answers);
    }

    public function test_atomic_cap_blocks_the_overshooting_submission(): void
    {
        $form = Form::factory()->published()->create(['max_submissions' => 2]);
        FormField::factory()->for($form)->create(['key' => 'a', 'type' => FieldType::TEXT]);

        // Fill to the cap.
        FormSubmission::factory()->for($form)->count(2)->create();

        $result = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['a' => 'late']],
            $this->request(),
        );

        $this->assertNull($result, 'Submission past the cap must be rejected.');
        $this->assertSame(2, $form->submissions()->count());
    }

    public function test_under_cap_submission_succeeds(): void
    {
        $form = Form::factory()->published()->create(['max_submissions' => 2]);
        FormField::factory()->for($form)->create(['key' => 'a', 'type' => FieldType::TEXT]);
        FormSubmission::factory()->for($form)->count(1)->create();

        $result = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['a' => 'ok']],
            $this->request(),
        );

        $this->assertNotNull($result);
        $this->assertSame(2, $form->submissions()->count());
    }

    public function test_only_one_of_two_final_slot_submissions_wins(): void
    {
        // With exactly one slot left (cap 1, zero used), two sequential submits
        // must resolve to exactly one insert and one null — the parent-row lock
        // serializes them and the second reads the now-full count.
        $form = Form::factory()->published()->create(['max_submissions' => 1]);
        FormField::factory()->for($form)->create(['key' => 'a', 'type' => FieldType::TEXT]);
        $form = $form->fresh()->load('fields');

        $first = $this->service()->submit($form, ['answers' => ['a' => 'first']], $this->request());
        $second = $this->service()->submit($form, ['answers' => ['a' => 'second']], $this->request());

        $this->assertNotNull($first, 'The first final-slot submission must win.');
        $this->assertNull($second, 'The second final-slot submission must be rejected.');
        $this->assertSame(1, $form->submissions()->count());
    }
}
