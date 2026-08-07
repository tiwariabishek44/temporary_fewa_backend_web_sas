<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Admin\FormSubmissionExportController;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Member;
use App\Models\Permission;
use App\Models\User;
use App\Services\Forms\FormSubmissionExport;
use App\Support\Forms\FieldType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 13 — FormSubmissionExport (rows) + FormSubmissionExportController
 * (CSV/XLSX stream + authorization). The export reuses the SAME AnswerRenderer
 * as the table; files render as the original filename (a spreadsheet cell can't
 * carry a live signed link). Live tenant-web HTTP 404s in-suite, so the
 * controller is exercised by direct __invoke (matching the Phase 2/3 idiom).
 */
class FormSubmissionExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function formWithSubmission(): Form
    {
        $form = Form::factory()->create(['title_en' => 'Volunteer Sign-up']);

        FormField::factory()->for($form)->create([
            'key' => 'full_name', 'type' => FieldType::TEXT, 'label_en' => 'Full Name', 'sort_order' => 10,
        ]);
        FormField::factory()->for($form)->create([
            'key' => 'interests', 'type' => FieldType::CHECKBOX, 'label_en' => 'Interests', 'sort_order' => 20,
            'options_json' => [
                ['value' => 'a', 'label_en' => 'Admin'],
                ['value' => 'b', 'label_en' => 'Outreach'],
            ],
        ]);
        FormField::factory()->for($form)->create([
            'key' => 'cv', 'type' => FieldType::FILE, 'label_en' => 'CV', 'sort_order' => 30,
        ]);

        $file = File::query()->create([
            'disk' => 'private', 'path' => 'form-uploads/cv.pdf', 'original_name' => 'cv.pdf',
            'mime_type' => 'application/pdf', 'scope' => 'private', 'collection' => 'form-uploads',
        ]);

        $user = User::factory()->create(['name' => 'Linked Person']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $form->submissions()->create([
            'answers' => ['full_name' => 'Asha', 'interests' => ['a', 'b'], 'cv' => $file->id],
            'member_id' => $member->id,
            'respondent_phone' => '9800000000',
            'submitted_at' => now()->setTime(10, 30),
        ]);

        return $form;
    }

    public function test_rows_header_is_field_labels_plus_meta_columns(): void
    {
        $form = $this->formWithSubmission();

        $rows = iterator_to_array(app(FormSubmissionExport::class)->rows($form));

        $this->assertSame(
            ['Full Name', 'Interests', 'CV', 'Phone', 'Member', 'Submitted At'],
            $rows[0],
        );
    }

    public function test_rows_render_answers_via_shared_renderer(): void
    {
        $form = $this->formWithSubmission();

        $rows = iterator_to_array(app(FormSubmissionExport::class)->rows($form));
        $data = $rows[1];

        $this->assertSame('Asha', $data[0]);                  // text scalar
        $this->assertSame('Admin, Outreach', $data[1]);       // checkbox joined labels
        $this->assertSame('cv.pdf', $data[2]);                // file → original name (no live link in a cell)
        $this->assertSame('9800000000', $data[3]);            // phone
        $this->assertSame('Linked Person', $data[4]);         // linked member name
        $this->assertStringContainsString('10:30', $data[5]); // submitted_at formatted
    }

    public function test_rows_read_member_name_from_denormalized_respondent_name_column(): void
    {
        // FIX C: cursor() does not apply eager loads, so the export reads the
        // denormalized respondent_name column (set by FormSubmissionService on
        // member link) rather than walking member->user (N+1). When the column
        // is populated it must be used verbatim, even for a linked submission.
        $form = Form::factory()->create(['title_en' => 'Denormalized']);
        FormField::factory()->for($form)->create([
            'key' => 'full_name', 'type' => FieldType::TEXT, 'label_en' => 'Full Name', 'sort_order' => 10,
        ]);

        $user = User::factory()->create(['name' => 'User Relation Name']);
        $member = Member::factory()->create(['user_id' => $user->id]);

        $form->submissions()->create([
            'answers' => ['full_name' => 'Asha'],
            'member_id' => $member->id,
            // Denormalized name differs from the relation name to prove the column
            // (not member->user) is the source the export reads.
            'respondent_name' => 'Denormalized Name',
            'respondent_phone' => '9811111111',
            'submitted_at' => now()->setTime(9, 0),
        ]);

        $rows = iterator_to_array(app(FormSubmissionExport::class)->rows($form));

        // Member column = the denormalized respondent_name, not the user relation.
        $this->assertSame('Denormalized Name', $rows[1][2]);
    }

    public function test_rows_fall_back_to_member_user_name_when_respondent_name_null(): void
    {
        // A row linked before denormalization may have a null respondent_name;
        // the export must still surface the linked member's name (graceful
        // fallback via the relation). This is the existing fixture's path.
        $form = $this->formWithSubmission();

        $rows = iterator_to_array(app(FormSubmissionExport::class)->rows($form));

        // The fixture leaves respondent_name unset, so the fallback supplies it.
        $this->assertSame('Linked Person', $rows[1][4]);
    }

    public function test_controller_streams_csv_with_correct_headers(): void
    {
        $this->adminWith(['form_generator.submissions.export']);
        $form = $this->formWithSubmission();

        $response = $this->invoke($form, 'csv');

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', $response->headers->get('Content-Disposition'));

        $body = $this->capture($response);

        // Parse the streamed CSV back so we assert on values, not on fputcsv's
        // (PHP-version-dependent) quoting of header cells that contain spaces.
        $lines = array_values(array_filter(explode("\n", trim($body)), static fn ($l): bool => $l !== ''));
        $header = str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF"));
        $data = str_getcsv($lines[1]);

        $this->assertSame(['Full Name', 'Interests', 'CV', 'Phone', 'Member', 'Submitted At'], $header);
        $this->assertSame('Asha', $data[0]);
        $this->assertSame('Admin, Outreach', $data[1]);
        $this->assertSame('cv.pdf', $data[2]);
    }

    public function test_csv_neutralizes_formula_injection(): void
    {
        $this->adminWith(['form_generator.submissions.export']);

        $form = Form::factory()->create(['title_en' => 'Injection']);
        FormField::factory()->for($form)->create([
            'key' => 'note', 'type' => FieldType::TEXT, 'label_en' => 'Note', 'sort_order' => 10,
        ]);
        FormField::factory()->for($form)->create([
            'key' => 'dde', 'type' => FieldType::TEXT, 'label_en' => 'Dde', 'sort_order' => 20,
        ]);
        $form->submissions()->create([
            // `|cmd` is a DDE-injection vector; it must be neutralized too.
            'answers' => ['note' => '=SUM(1+1)', 'dde' => '|cmd'],
            'submitted_at' => now(),
        ]);

        $body = $this->capture($this->invoke($form, 'csv'));

        // The raw bytes must NOT contain a bare leading "=SUM" / "|cmd" cell; each
        // value is TAB-prefixed so the spreadsheet treats it as inert text.
        $this->assertStringNotContainsString(',=SUM(1+1)', $body);
        $this->assertStringNotContainsString('"=SUM(1+1)"', $body);
        $this->assertStringContainsString("\t=SUM(1+1)", $body);

        $this->assertStringNotContainsString(',|cmd', $body);
        $this->assertStringNotContainsString('"|cmd"', $body);
        $this->assertStringContainsString("\t|cmd", $body);

        // Parsed back, the displayed values are preserved (only TAB-prefixed).
        $lines = array_values(array_filter(explode("\n", trim($body)), static fn ($l): bool => $l !== ''));
        $data = str_getcsv($lines[1]);
        $this->assertSame("\t=SUM(1+1)", $data[0]);
        $this->assertSame("\t|cmd", $data[1]);
    }

    public function test_export_filename_is_sanitized(): void
    {
        $this->adminWith(['form_generator.submissions.export']);

        // A slug carrying header-breaking characters must be neutralized in the
        // Content-Disposition filename.
        $form = Form::factory()->create(['slug' => 'a"b;rm -rf']);
        FormField::factory()->for($form)->create([
            'key' => 'x', 'type' => FieldType::TEXT, 'label_en' => 'X', 'sort_order' => 10,
        ]);

        $disposition = (string) $this->invoke($form, 'csv')->headers->get('Content-Disposition');

        // The filename value must be fully sanitized: no stray quote could break
        // out of the header, and only [A-Za-z0-9._-] survive (the leading
        // "attachment;" separator is the header syntax, not the filename).
        preg_match('/filename="([^"]*)"/', $disposition, $m);
        $this->assertNotEmpty($m, 'Content-Disposition should carry a quoted filename.');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9._-]+\.csv$/', $m[1]);
        $this->assertStringNotContainsString('"', $m[1]);
    }

    public function test_controller_streams_xlsx_with_correct_content_type(): void
    {
        $this->adminWith(['form_generator.submissions.export']);
        $form = $this->formWithSubmission();

        $response = $this->invoke($form, 'xlsx');

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type'),
        );
        $this->assertStringContainsString('.xlsx', $response->headers->get('Content-Disposition'));

        // The streamed bytes must be a valid xlsx the spreadsheet reader can open.
        $body = $this->capture($response);
        $tmp = tempnam(sys_get_temp_dir(), 'fxe').'.xlsx';
        file_put_contents($tmp, $body);
        $sheet = IOFactory::load($tmp)->getActiveSheet();
        $this->assertSame('Full Name', $sheet->getCell('A1')->getValue());
        $this->assertSame('Asha', $sheet->getCell('A2')->getValue());
        @unlink($tmp);
    }

    public function test_controller_defaults_to_csv(): void
    {
        $this->adminWith(['form_generator.submissions.export']);
        $form = $this->formWithSubmission();

        $response = $this->invoke($form, null);

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
    }

    public function test_controller_aborts_403_without_export_permission(): void
    {
        // Admin holds the view perm but NOT export.
        $this->adminWith(['form_generator.submissions.view']);
        $form = $this->formWithSubmission();

        try {
            $this->invoke($form, 'csv');
            $this->fail('Expected the export controller to abort 403 without form_generator.submissions.export.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    private function invoke(Form $form, ?string $format): StreamedResponse
    {
        $request = Request::create('/admin/forms/'.$form->slug.'/submissions/export', 'GET',
            $format !== null ? ['format' => $format] : []);

        return app(FormSubmissionExportController::class)($request, $form);
    }

    private function capture(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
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
