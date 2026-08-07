<?php

namespace Tests\Feature\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Services\Forms\FormSubmissionService;
use App\Support\Calendar\NepaliCalendar;
use App\Support\Forms\FieldType;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 3 — FormSubmissionService routes DATE fields through
 * DateFieldSubmissionHandler, storing AD canonically + optional __bs sibling.
 *
 * Exercises via FormSubmissionService::submit() directly (not HTTP) because
 * tenant-domain routes 404 in local tests (see feedback_tenant_api_tests_404_locally).
 */
class FormSubmissionCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function service(): FormSubmissionService
    {
        return app(FormSubmissionService::class);
    }

    private function request(): Request
    {
        return Request::create('/forms/test', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit/1.0',
        ]);
    }

    // ── BS submit ─────────────────────────────────────────────────────────

    public function test_bs_submit_stores_ad_canonical_and_bs_sibling(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'dob',
            'type' => FieldType::DATE,
            'is_required' => false,
            'settings_json' => ['allowed_calendars' => ['bs']],
        ]);

        $bsY = 2081;
        $bsM = 6;
        $bsD = 19;

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['dob' => ['calendar' => 'bs', 'bs' => ['y' => $bsY, 'm' => $bsM, 'd' => $bsD]]]],
            $this->request(),
        );

        // Compute expected AD string the same way the handler does.
        $cal = app(NepaliCalendar::class);
        $expectedAd = $cal->toAd($bsY, $bsM, $bsD)->format('Y-m-d');

        $this->assertSame($expectedAd, $submission->answers['dob']);
        $this->assertSame(['y' => $bsY, 'm' => $bsM, 'd' => $bsD], $submission->answers['dob__bs']);
    }

    // ── AD submit ─────────────────────────────────────────────────────────

    public function test_ad_submit_stores_canonical_ad_and_no_bs_sibling(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'issued',
            'type' => FieldType::DATE,
            'is_required' => false,
            'settings_json' => ['allowed_calendars' => ['ad']],
        ]);

        $submission = $this->service()->submit(
            $form->fresh()->load('fields'),
            ['answers' => ['issued' => ['calendar' => 'ad', 'date' => '2024-10-05']]],
            $this->request(),
        );

        $this->assertSame('2024-10-05', $submission->answers['issued']);
        $this->assertArrayNotHasKey('issued__bs', $submission->answers);
    }

    // ── Disallowed calendar ───────────────────────────────────────────────

    public function test_disallowed_calendar_throws_validation_exception(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'event_date',
            'type' => FieldType::DATE,
            'is_required' => false,
            'settings_json' => ['allowed_calendars' => ['ad']],
        ]);

        $this->expectException(ValidationException::class);

        try {
            $this->service()->submit(
                $form->fresh()->load('fields'),
                ['answers' => ['event_date' => ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 1, 'd' => 1]]]],
                $this->request(),
            );
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('answers.event_date', $e->errors());
            throw $e;
        }
    }

    // ── Required empty ────────────────────────────────────────────────────

    public function test_required_date_field_with_empty_input_throws_validation_exception(): void
    {
        $form = Form::factory()->published()->create();
        FormField::factory()->for($form)->create([
            'key' => 'birth_date',
            'type' => FieldType::DATE,
            'is_required' => true,
            'settings_json' => ['allowed_calendars' => ['ad']],
        ]);

        $this->expectException(ValidationException::class);

        try {
            $this->service()->submit(
                $form->fresh()->load('fields'),
                // Empty AD input — no date key provided; handler returns null value.
                ['answers' => ['birth_date' => ['calendar' => 'ad', 'date' => '']]],
                $this->request(),
            );
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('answers.birth_date', $e->errors());
            throw $e;
        }
    }
}
