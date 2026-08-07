<?php

namespace Tests\Unit\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Services\Forms\FormValidationRuleBuilder;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\In;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 8 — pure rule-compilation logic (no HTTP). Each of the 12 field types
 * compiles its FormField definition into the Laravel rules array the public
 * submit request consumes, keyed by `answers.<key>` (with nested keys for
 * location/checkbox/multiple-file). Mirrors spec §4.
 */
class FormValidationRuleBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function builder(): FormValidationRuleBuilder
    {
        return app(FormValidationRuleBuilder::class);
    }

    /** Flatten a rule entry to a string for substring assertions. */
    private function ruleString(mixed $rule): string
    {
        return implode('|', array_map(
            fn ($r) => is_object($r) ? (string) $r : $r,
            (array) $rule,
        ));
    }

    /** Locate the In rule object within a rule set (or null). */
    private function findIn(mixed $rule): ?In
    {
        foreach ((array) $rule as $r) {
            if ($r instanceof In) {
                return $r;
            }
        }

        return null;
    }

    /**
     * Run the supplied data through the compiled rules and report pass/fail.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     */
    private function passes(array $data, array $rules): bool
    {
        return Validator::make($data, $rules)->passes();
    }

    private function field(Form $form, string $type, array $overrides = []): FormField
    {
        return FormField::factory()->for($form)->create(array_merge([
            'type' => $type,
            'key' => $type.'_'.uniqid(),
        ], $overrides));
    }

    public function test_required_prepends_required_and_optional_prepends_nullable(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::TEXT, ['key' => 'name', 'is_required' => true]);
        $this->field($form, FieldType::TEXT, ['key' => 'nick', 'is_required' => false]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('required', $rules['answers.name']);
        $this->assertNotContains('nullable', $rules['answers.name']);
        $this->assertContains('nullable', $rules['answers.nick']);
        $this->assertNotContains('required', $rules['answers.nick']);
    }

    public function test_text_and_textarea_are_strings_with_max(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::TEXT, ['key' => 'a', 'validation_json' => ['max' => 50]]);
        $this->field($form, FieldType::TEXTAREA, ['key' => 'b']);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('string', $rules['answers.a']);
        $this->assertContains('max:50', $rules['answers.a']);
        $this->assertContains('string', $rules['answers.b']);
    }

    public function test_number_is_numeric_with_min_max(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::NUMBER, ['key' => 'age', 'validation_json' => ['min' => 1, 'max' => 120]]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('numeric', $rules['answers.age']);
        $this->assertContains('min:1', $rules['answers.age']);
        $this->assertContains('max:120', $rules['answers.age']);
    }

    public function test_email_url_date_phone(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::EMAIL, ['key' => 'email']);
        $this->field($form, FieldType::URL, ['key' => 'site']);
        $this->field($form, FieldType::DATE, ['key' => 'dob']);
        $this->field($form, FieldType::PHONE, ['key' => 'phone']);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('email', $rules['answers.email']);
        $this->assertContains('url', $rules['answers.site']);
        // The composite BS/AD calendar widget (#196) submits an array
        // {calendar, date?, bs?}; the builder asserts the shape is an array and
        // defers real content validation to DateFieldSubmissionHandler. (This
        // assertion previously expected 'date' and was left stale by the
        // calendar work — corrected to match the builder's actual DATE output.)
        $this->assertContains('array', $rules['answers.dob']);
        $this->assertContains('string', $rules['answers.phone']);
    }

    public function test_select_and_radio_use_in_option_values(): void
    {
        $form = Form::factory()->create();
        $options = [['value' => 'a', 'label_en' => 'A'], ['value' => 'b', 'label_en' => 'B']];
        $this->field($form, FieldType::SELECT, ['key' => 'sel', 'options_json' => $options]);
        $this->field($form, FieldType::RADIO, ['key' => 'rad', 'options_json' => $options]);

        $rules = $this->builder()->build($form->load('fields'));

        // The option constraint is an Illuminate In rule object (not a string),
        // so comma-bearing values stay intact.
        $this->assertInstanceOf(In::class, $this->findIn($rules['answers.sel']));
        $this->assertInstanceOf(In::class, $this->findIn($rules['answers.rad']));

        // Behavioural: a valid value passes, an unknown value fails.
        $this->assertTrue($this->passes(['answers' => ['sel' => 'a', 'rad' => 'b']], $rules));
        $this->assertFalse($this->passes(['answers' => ['sel' => 'zzz']], $rules));
    }

    public function test_checkbox_is_array_with_each_in_options(): void
    {
        $form = Form::factory()->create();
        $options = [['value' => 'x', 'label_en' => 'X'], ['value' => 'y', 'label_en' => 'Y']];
        $cb = $this->field($form, FieldType::CHECKBOX, ['key' => 'cb', 'is_required' => true, 'options_json' => $options]);

        $rules = $this->builder()->build($form->load('fields'));

        // The base key is required + array; the wildcard validates each value.
        $this->assertContains('required', $rules['answers.cb']);
        $this->assertContains('array', $rules['answers.cb']);
        $this->assertArrayHasKey('answers.cb.*', $rules);
        $this->assertInstanceOf(In::class, $this->findIn($rules['answers.cb.*']));
        $this->assertSame($cb->key, 'cb');
    }

    public function test_option_values_with_commas_validate_correctly(): void
    {
        $form = Form::factory()->create();
        $options = [
            ['value' => 'Yes, I agree', 'label_en' => 'Yes, I agree'],
            ['value' => 'No', 'label_en' => 'No'],
        ];
        $this->field($form, FieldType::SELECT, ['key' => 'consent', 'options_json' => $options]);

        $rules = $this->builder()->build($form->load('fields'));

        // The comma-bearing option must be accepted as a single value — the old
        // `in:a,b` string form would have split it into "Yes" and " I agree".
        $this->assertTrue($this->passes(['answers' => ['consent' => 'Yes, I agree']], $rules));
        $this->assertFalse($this->passes(['answers' => ['consent' => 'Yes']], $rules));
        $this->assertFalse($this->passes(['answers' => ['consent' => 'I agree']], $rules));
    }

    public function test_checkbox_option_values_with_commas_validate_correctly(): void
    {
        $form = Form::factory()->create();
        $options = [
            ['value' => 'A, B', 'label_en' => 'A, B'],
            ['value' => 'C', 'label_en' => 'C'],
        ];
        $this->field($form, FieldType::CHECKBOX, ['key' => 'picks', 'options_json' => $options]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertTrue($this->passes(['answers' => ['picks' => ['A, B', 'C']]], $rules));
        $this->assertFalse($this->passes(['answers' => ['picks' => ['A']]], $rules));
    }

    public function test_single_file_uses_file_mimes_and_max_from_settings(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::FILE, [
            'key' => 'doc',
            'settings_json' => ['accept' => ['pdf', 'jpg'], 'max_kb' => 2048, 'multiple' => false],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('file', $rules['answers.doc']);
        $this->assertContains('mimes:pdf,jpg', $rules['answers.doc']);
        $this->assertContains('max:2048', $rules['answers.doc']);
        $this->assertArrayNotHasKey('answers.doc.*', $rules);
    }

    public function test_multiple_file_validates_each_under_wildcard(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::FILE, [
            'key' => 'docs',
            'is_required' => true,
            'settings_json' => ['accept' => ['png'], 'max_kb' => 500, 'multiple' => true],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        // base key is required + array; each uploaded file validated under .*
        $this->assertContains('required', $rules['answers.docs']);
        $this->assertContains('array', $rules['answers.docs']);
        $this->assertArrayHasKey('answers.docs.*', $rules);
        $this->assertContains('file', $rules['answers.docs.*']);
        $this->assertContains('mimes:png', $rules['answers.docs.*']);
        $this->assertContains('max:500', $rules['answers.docs.*']);
    }

    public function test_empty_accept_file_field_falls_back_to_safe_mime_allow_list(): void
    {
        $form = Form::factory()->create();
        // No `accept` and no `max_kb` — the bare ['file'] hole the hardening closes.
        $this->field($form, FieldType::FILE, [
            'key' => 'doc',
            'settings_json' => ['multiple' => false],
        ]);

        $rules = $this->builder()->build($form->load('fields'));
        $ruleString = $this->ruleString($rules['answers.doc']);

        // A mimes: constraint must be present even with empty accept.
        $this->assertStringContainsString('mimes:', $ruleString);

        // The default allow-list must include safe document/image types …
        foreach (['jpg', 'png', 'pdf'] as $safe) {
            $this->assertStringContainsString($safe, $ruleString);
        }

        // … and must EXCLUDE executables / scripts / markup.
        $mimesClause = '';
        foreach ((array) $rules['answers.doc'] as $r) {
            if (is_string($r) && str_starts_with($r, 'mimes:')) {
                $mimesClause = substr($r, strlen('mimes:'));
            }
        }
        $allowed = explode(',', $mimesClause);
        foreach (['php', 'phtml', 'svg', 'html', 'htm', 'exe', 'sh', 'js'] as $danger) {
            $this->assertNotContains($danger, $allowed, "Default mimes must not allow .$danger");
        }
    }

    public function test_file_field_without_max_kb_still_gets_a_default_size_ceiling(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::FILE, [
            'key' => 'doc',
            'settings_json' => ['accept' => ['pdf'], 'multiple' => false],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        // Some max: ceiling must be present even though max_kb was unset.
        $hasMax = false;
        foreach ((array) $rules['answers.doc'] as $r) {
            if (is_string($r) && str_starts_with($r, 'max:')) {
                $hasMax = true;
            }
        }
        $this->assertTrue($hasMax, 'An unset max_kb must still compile a default max: ceiling.');
    }

    public function test_multiple_file_array_gets_a_count_cap(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::FILE, [
            'key' => 'docs',
            'settings_json' => ['multiple' => true],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        // The array (base) rule must carry a count cap so a submitter can't
        // attach unlimited files.
        $hasArrayCap = false;
        foreach ((array) $rules['answers.docs'] as $r) {
            if (is_string($r) && str_starts_with($r, 'max:')) {
                $hasArrayCap = true;
            }
        }
        $this->assertContains('array', $rules['answers.docs']);
        $this->assertTrue($hasArrayCap, 'A multiple file field must cap the number of files (array max:).');
    }

    public function test_image_field_compiles_image_plus_mimes_plus_size_and_is_single_file(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::IMAGE, [
            'key' => 'photo',
            'settings_json' => ['aspect_ratio' => '16:9'],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('image', $rules['answers.photo']);

        $ruleString = $this->ruleString($rules['answers.photo']);
        $this->assertStringContainsString('mimes:', $ruleString);

        // A size ceiling is always present even when max_kb was unset.
        $hasMax = false;
        foreach ((array) $rules['answers.photo'] as $r) {
            if (is_string($r) && str_starts_with($r, 'max:')) {
                $hasMax = true;
            }
        }
        $this->assertTrue($hasMax, 'An image field must compile a max: size ceiling.');

        // Single upload → no wildcard element rule (unlike a multiple file field).
        $this->assertArrayNotHasKey('answers.photo.*', $rules);

        // The image mimes list is raster-only and must never allow svg.
        $mimesClause = '';
        foreach ((array) $rules['answers.photo'] as $r) {
            if (is_string($r) && str_starts_with($r, 'mimes:')) {
                $mimesClause = substr($r, strlen('mimes:'));
            }
        }
        $this->assertNotContains('svg', explode(',', $mimesClause), 'Image field must not allow svg.');
    }

    public function test_image_field_caps_dimensions_to_block_decompression_bombs(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::IMAGE, [
            'key' => 'photo',
            'settings_json' => ['aspect_ratio' => '1:1'],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        // A per-side dimensions ceiling must be present so a tiny-on-disk but
        // huge-in-pixels upload is rejected at validation (header read only),
        // before the crop decoder can OOM the worker.
        $ruleString = $this->ruleString($rules['answers.photo']);
        $this->assertStringContainsString('dimensions:', $ruleString);
        $this->assertStringContainsString('max_width=6000', $ruleString);
        $this->assertStringContainsString('max_height=6000', $ruleString);

        // Behavioural: a 6001px-wide image (1px over the cap, but trivially small
        // to allocate) is REJECTED; a normal photo passes.
        $bomb = \Illuminate\Http\UploadedFile::fake()->image('bomb.jpg', 6001, 10);
        $ok = \Illuminate\Http\UploadedFile::fake()->image('ok.jpg', 800, 800);

        $this->assertFalse(
            $this->passes(['answers' => ['photo' => $bomb]], $rules),
            'An over-dimension image must be rejected at validation.'
        );
        $this->assertTrue(
            $this->passes(['answers' => ['photo' => $ok]], $rules),
            'A normal-size image must pass validation.'
        );
    }

    public function test_image_field_honors_admin_max_kb(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::IMAGE, [
            'key' => 'photo',
            'settings_json' => ['aspect_ratio' => '1:1', 'max_kb' => 3000],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('max:3000', $rules['answers.photo']);
    }

    public function test_default_file_mimes_now_include_every_raster_but_still_exclude_svg(): void
    {
        // Point 4: the empty-accept file default was broadened to accept every
        // raster image type — but svg stays out (XSS/exec exclusion).
        $form = Form::factory()->create();
        $this->field($form, FieldType::FILE, ['key' => 'doc', 'settings_json' => ['multiple' => false]]);

        $rules = $this->builder()->build($form->load('fields'));

        $mimesClause = '';
        foreach ((array) $rules['answers.doc'] as $r) {
            if (is_string($r) && str_starts_with($r, 'mimes:')) {
                $mimesClause = substr($r, strlen('mimes:'));
            }
        }
        $allowed = explode(',', $mimesClause);

        foreach (['webp', 'gif', 'bmp', 'avif', 'heic', 'tiff', 'ico'] as $raster) {
            $this->assertContains($raster, $allowed, "Default file mimes must now allow .$raster");
        }

        // The original safe types still there …
        foreach (['jpg', 'png', 'pdf'] as $safe) {
            $this->assertContains($safe, $allowed);
        }

        // … and svg + other executable/markup types remain excluded.
        foreach (['svg', 'php', 'phtml', 'html', 'htm', 'exe', 'sh', 'js'] as $danger) {
            $this->assertNotContains($danger, $allowed, "Default file mimes must not allow .$danger");
        }
    }

    public function test_location_expands_to_three_nested_exists_keys(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::LOCATION, [
            'key' => 'loc',
            'is_required' => true,
            'settings_json' => ['deepest_level' => 'local_level'],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        // The bare key is not itself a rule line; the three parts are.
        $this->assertArrayHasKey('answers.loc.province_id', $rules);
        $this->assertArrayHasKey('answers.loc.district_id', $rules);
        $this->assertArrayHasKey('answers.loc.local_level_id', $rules);

        // A required location field requires EVERY collected level (province
        // through deepest_level) — not just the province, else a respondent could
        // submit only a province and pass.
        $this->assertContains('required', $rules['answers.loc.province_id']);
        $this->assertContains('required', $rules['answers.loc.district_id']);
        $this->assertContains('required', $rules['answers.loc.local_level_id']);

        $this->assertStringContainsString('exists:provinces,id', $this->ruleString($rules['answers.loc.province_id']));
        $this->assertStringContainsString('exists:districts,id', $this->ruleString($rules['answers.loc.district_id']));
        $this->assertStringContainsString('exists:local_levels,id', $this->ruleString($rules['answers.loc.local_level_id']));
    }

    public function test_non_required_location_leaves_every_level_nullable(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::LOCATION, [
            'key' => 'loc',
            'is_required' => false,
            'settings_json' => ['deepest_level' => 'local_level'],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertContains('nullable', $rules['answers.loc.province_id']);
        $this->assertContains('nullable', $rules['answers.loc.district_id']);
        $this->assertContains('nullable', $rules['answers.loc.local_level_id']);
        $this->assertNotContains('required', $rules['answers.loc.province_id']);
        $this->assertNotContains('required', $rules['answers.loc.district_id']);
        $this->assertNotContains('required', $rules['answers.loc.local_level_id']);
    }

    public function test_location_deepest_level_district_stops_at_district(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::LOCATION, [
            'key' => 'loc',
            'settings_json' => ['deepest_level' => 'district'],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertArrayHasKey('answers.loc.province_id', $rules);
        $this->assertArrayHasKey('answers.loc.district_id', $rules);
        $this->assertArrayNotHasKey('answers.loc.local_level_id', $rules);
    }

    public function test_regex_validation_is_applied(): void
    {
        $form = Form::factory()->create();
        $this->field($form, FieldType::TEXT, [
            'key' => 'code',
            'validation_json' => ['regex' => '^[A-Z]{3}$'],
        ]);

        $rules = $this->builder()->build($form->load('fields'));

        $this->assertStringContainsString('regex:', $this->ruleString($rules['answers.code']));
    }
}
