<?php

namespace Tests\Unit\Membership;

use App\Models\File;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Membership\FormSubmissionMembershipImporter;
use App\Support\Forms\FieldType;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Rolpali one-time form-lead → membership import.
 *
 * Covers the idempotent setup (Lifetime/General types + mirrored registration
 * fields) and the per-submission mapping (user + request + field values, slip
 * re-file, dry-run, skip list). Runs inside the tenant test context via
 * RefreshTwoDatabases (the same pattern as MembershipApplicationServiceTest).
 */
class FormSubmissionMembershipImporterTest extends TestCase
{
    use RefreshDatabase;

    private function importer(): FormSubmissionMembershipImporter
    {
        return app(FormSubmissionMembershipImporter::class);
    }

    // --- Task 2: types + registration fields -------------------------------

    public function test_ensure_types_creates_lifetime_and_general_once(): void
    {
        $importer = $this->importer();

        $first = $importer->ensureTypes();
        $second = $importer->ensureTypes(); // re-run must be idempotent

        $this->assertSame($first['lifetime']->id, $second['lifetime']->id);
        $this->assertSame($first['general']->id, $second['general']->id);
        $this->assertTrue($first['lifetime']->is_lifetime);
        $this->assertFalse($first['general']->is_lifetime);
        $this->assertEquals('10000.00', (string) $first['lifetime']->default_renewal_charge);
        $this->assertEquals('500.00', (string) $first['general']->default_renewal_charge);
        $this->assertEquals('paid', $first['lifetime']->payment_mode);
        $this->assertEquals('paid', $first['general']->payment_mode);
        // period_months is NOT NULL (default 12) in the tenant schema; it is
        // inert for lifetime types (is_lifetime short-circuits term math), so
        // Lifetime takes the schema default rather than the spec's null.
        $this->assertEquals(12, $first['lifetime']->period_months);
        $this->assertEquals(12, $first['general']->period_months);
        $this->assertEquals(1, MembershipType::where('name_en', 'Lifetime')->count());
        $this->assertEquals(1, MembershipType::where('name_en', 'General')->count());

        // 2-digit code_numeric, unique, allocator skipped any collisions.
        $this->assertMatchesRegularExpression('/^\d{2}$/', $first['lifetime']->code_numeric);
        $this->assertMatchesRegularExpression('/^\d{2}$/', $first['general']->code_numeric);
        $this->assertNotEquals($first['lifetime']->code_numeric, $first['general']->code_numeric);
    }

    public function test_ensure_types_allocator_skips_existing_two_digit_codes(): void
    {
        // Pre-seed a 2-digit code so the allocator must skip it.
        MembershipType::query()->create([
            'code_numeric' => '01',
            'name_en' => 'Pre-existing',
            'name_ne' => null,
            'is_lifetime' => false,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
            'period_months' => 12, // NOT NULL column (default 12) — cannot seed null
            'is_active' => true,
            'order_index' => 1,
        ]);

        $types = $this->importer()->ensureTypes();

        $this->assertNotEquals('01', $types['lifetime']->code_numeric);
        $this->assertNotEquals('01', $types['general']->code_numeric);
    }

    public function test_ensure_registration_fields_creates_eleven_text_and_select_fields_once(): void
    {
        $importer = $this->importer();
        $types = $importer->ensureTypes();
        $ids = [$types['lifetime']->id, $types['general']->id];

        $importer->ensureRegistrationFields($ids);
        $importer->ensureRegistrationFields($ids); // re-run

        $this->assertEquals(11, RegistrationField::count());

        $gender = RegistrationField::where('code', 'gender')->firstOrFail();
        $this->assertEquals('select', $gender->field_type);
        $this->assertEqualsCanonicalizing(['male', 'female', 'other'], array_column($gender->options, 'value'));

        $dob = RegistrationField::where('code', 'date_of_birth')->firstOrFail();
        $this->assertEquals('date', $dob->field_type);

        // Long-text fields use the 'text' type (no textarea type exists).
        $reason = RegistrationField::where('code', 'reason_for_joining')->firstOrFail();
        $this->assertEquals('text', $reason->field_type);

        // current_address (form answer) maps onto this field, replacing the
        // old direct write to the (now-dropped) membership_requests.user_address column.
        $temporaryAddress = RegistrationField::where('code', 'temporary_address')->firstOrFail();
        $this->assertEquals('text', $temporaryAddress->field_type);

        // Every field is attached to BOTH membership types.
        foreach (RegistrationField::all() as $field) {
            $this->assertEqualsCanonicalizing($ids, $field->for_membership_type_ids, "field {$field->code} types");
        }
    }

    public function test_ensure_registration_fields_preserves_admin_added_types_on_rerun(): void
    {
        $importer = $this->importer();
        $types = $importer->ensureTypes();
        $ids = [$types['lifetime']->id, $types['general']->id];

        $importer->ensureRegistrationFields($ids);

        // Simulate an admin attaching one field to an extra membership type.
        $extraType = MembershipType::query()->where('name_en', 'Default')->firstOrFail();
        $gender = RegistrationField::where('code', 'gender')->firstOrFail();
        $gender->forceFill([
            'for_membership_type_ids' => array_merge($ids, [$extraType->id]),
        ])->save();

        // Re-run must NOT strip the admin-added type (merge, not replace).
        $importer->ensureRegistrationFields($ids);

        $this->assertEqualsCanonicalizing(
            array_merge($ids, [$extraType->id]),
            $gender->fresh()->for_membership_type_ids,
        );
    }

    // --- Task 3: per-submission mapping ------------------------------------

    public function test_imports_one_lifetime_new_submission_fully(): void
    {
        Storage::fake('private');
        [$form] = $this->seedRolpaliForm();
        $slip = File::factory()->create([
            'disk' => 'private', 'scope' => 'private', 'collection' => 'form-uploads',
            'path' => 'form-uploads/slip-'.\Illuminate\Support\Str::uuid().'.png',
        ]);
        $photo = File::factory()->create([
            'disk' => 'private', 'scope' => 'private', 'collection' => 'form-uploads',
            'path' => 'form-uploads/photo-'.\Illuminate\Support\Str::uuid().'.jpg',
        ]);
        Storage::disk('private')->put($slip->path, 'SLIP-BYTES');
        Storage::disk('private')->put($photo->path, 'PHOTO-BYTES');

        $sub = $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'Ram Bahadur', 'fathers_name' => 'Hari',
            'grandfathers_name' => 'Krishna', 'gender' => 'male', 'date_of_birth' => '1990-01-01',
            'citizenship_number' => '12-34', 'permanent_address' => 'Rolpa', 'current_address' => 'Ktm',
            'contact_number' => '9841000000', 'email' => 'ram@example.com',
            'educational_qualification' => 'BA', 'profession' => 'Teacher',
            'reason_for_joining_the_organization' => 'Service', 'social_service_experience' => '5y',
            'applicant_photo_2' => $photo->id,
            'payment_status' => 'new', 'payment_slip' => $slip->id,
        ]);

        $this->importer()->import($form, skipIds: [], dryRun: false);

        $user = User::where('email', 'ram@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('12345678', $user->password));
        $this->assertEquals('Ram Bahadur', $user->name);
        $this->assertEquals('9841000000', $user->phone);
        $this->assertNotNull($user->email_verified_at);

        // Photo re-filed onto the user: NEW File row, profile_photo collection,
        // copied bytes at a NEW unique uploads/ path (authorizer dispatches on
        // collection under the uploads/ prefix).
        $this->assertNotNull($user->profile_photo_file_id);
        $newPhoto = File::find($user->profile_photo_file_id);
        $this->assertNotEquals($photo->id, $newPhoto->id);
        $this->assertEquals('profile_photo', $newPhoto->collection);
        $this->assertNotEquals($photo->path, $newPhoto->path);
        $this->assertStringStartsWith('uploads/profile_photo/', $newPhoto->path);
        $this->assertEquals('PHOTO-BYTES', Storage::disk('private')->get($newPhoto->path));

        $req = MembershipRequest::where('user_id', $user->id)->firstOrFail();
        $this->assertEquals('pending_review', $req->status);
        $this->assertEquals('pending', $req->payment_status);
        $this->assertEquals('admin_import', $req->submitted_via);
        $this->assertEquals($sub->id, $req->source_form_submission_id);
        $this->assertTrue(MembershipType::find($req->membership_type_id)->is_lifetime);

        // 11 normalized field values + custom_field_values JSON.
        $this->assertEquals(11, $req->fieldValues()->count());
        $this->assertEquals('Hari', $req->custom_field_values['fathers_name']);
        $this->assertEquals('Service', $req->custom_field_values['reason_for_joining']);

        // current_address ('Ktm') is no longer written to the (now-dropped)
        // membership_requests.user_address column — it now flows through
        // CUSTOM_KEYS into the temporary_address registration field, landing in
        // BOTH custom_field_values JSON and a normalized field-value row.
        $this->assertEquals('Ktm', $req->custom_field_values['temporary_address']);
        $temporaryAddressField = RegistrationField::where('code', 'temporary_address')->firstOrFail();
        $this->assertEquals(
            'Ktm',
            $req->fieldValues()->where('registration_field_id', $temporaryAddressField->id)->value('value'),
        );

        // Slip re-filed into the payment_slip collection (NEW row, copied bytes
        // at a NEW unique uploads/payment_slip/ path — files.path is UNIQUE and
        // the payment_slip authorizer branch dispatches on collection under the
        // uploads/ prefix).
        $newSlip = File::find($req->payment_slip_file_id);
        $this->assertEquals('payment_slip', $newSlip->collection);
        $this->assertNotEquals($slip->id, $newSlip->id);
        $this->assertNotEquals($slip->path, $newSlip->path);
        $this->assertStringStartsWith('uploads/payment_slip/', $newSlip->path);
        $this->assertEquals('SLIP-BYTES', Storage::disk('private')->get($newSlip->path));
        // Original form file untouched (same row, same collection, bytes intact).
        $this->assertEquals('form-uploads', $slip->fresh()->collection);
        $this->assertEquals('SLIP-BYTES', Storage::disk('private')->get($slip->path));
    }

    public function test_already_paid_maps_to_paid_status(): void
    {
        [$form] = $this->seedRolpaliForm();
        $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'Sita', 'email' => 'sita@example.com',
            'payment_status' => 'already',
        ]);

        $this->importer()->import($form, [], false);

        $req = MembershipRequest::whereHas('user', fn ($q) => $q->where('email', 'sita@example.com'))->firstOrFail();
        $this->assertEquals('paid', $req->payment_status);
    }

    public function test_new_general_and_renewal_general_both_map_to_general(): void
    {
        [$form] = $this->seedRolpaliForm();
        $this->seedSubmission($form, [
            'membership_type' => 'new-general', 'full_name' => 'A', 'email' => 'a@example.com', 'payment_status' => 'new',
        ]);
        $this->seedSubmission($form, [
            'membership_type' => 'renewal-general', 'full_name' => 'B', 'email' => 'b@example.com', 'payment_status' => 'new',
        ]);

        $this->importer()->import($form, [], false);

        $general = MembershipType::where('name_en', 'General')->firstOrFail();
        $reqA = MembershipRequest::whereHas('user', fn ($q) => $q->where('email', 'a@example.com'))->firstOrFail();
        $reqB = MembershipRequest::whereHas('user', fn ($q) => $q->where('email', 'b@example.com'))->firstOrFail();
        $this->assertEquals($general->id, $reqA->membership_type_id);
        $this->assertEquals($general->id, $reqB->membership_type_id);
    }

    public function test_rerun_is_idempotent(): void
    {
        [$form] = $this->seedRolpaliForm();
        $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'Once', 'email' => 'once@example.com', 'payment_status' => 'new',
        ]);

        $first = $this->importer()->import($form, [], false);
        $second = $this->importer()->import($form, [], false);

        $this->assertEquals(1, User::where('email', 'once@example.com')->count());
        $this->assertEquals(1, MembershipRequest::count());
        $this->assertEquals('created', $first[0]['action']);
        $this->assertEquals('skipped_exists', $second[0]['action']);
    }

    public function test_skip_ids_are_not_imported(): void
    {
        [$form] = $this->seedRolpaliForm();
        $junk = $this->seedSubmission($form, ['full_name' => 'dsad', 'email' => '']);
        $real = $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'Real', 'email' => 'real@example.com', 'payment_status' => 'new',
        ]);

        $rows = $this->importer()->import($form, skipIds: [$junk->id], dryRun: false);

        $this->assertEquals(0, MembershipRequest::where('source_form_submission_id', $junk->id)->count());
        $this->assertEquals(1, MembershipRequest::where('source_form_submission_id', $real->id)->count());
        $junkRow = collect($rows)->firstWhere('submission_id', $junk->id);
        $this->assertEquals('skipped_junk', $junkRow['action']);
    }

    public function test_dry_run_writes_nothing(): void
    {
        [$form] = $this->seedRolpaliForm();
        $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'Dry', 'email' => 'dry@example.com', 'payment_status' => 'new',
        ]);

        $rows = $this->importer()->import($form, [], dryRun: true);

        $this->assertEquals(0, User::where('email', 'dry@example.com')->count());
        $this->assertEquals(0, MembershipRequest::count());
        // A true dry-run writes NOTHING — it does not create the Lifetime/General
        // types or any registration fields (only the migration-seeded "Default"
        // placeholder type pre-exists).
        $this->assertEquals(0, MembershipType::whereIn('name_en', ['Lifetime', 'General'])->count());
        $this->assertEquals(0, RegistrationField::count());
        $this->assertEquals('would_create', $rows[0]['action']);
        // amount_due is still reported correctly from the in-memory type stub.
        $this->assertEquals(10000, $rows[0]['amount_due']);
    }

    public function test_gibberish_phone_becomes_null(): void
    {
        [$form] = $this->seedRolpaliForm();
        $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'NoPhone', 'email' => 'nophone@example.com',
            'contact_number' => 'fasf', 'payment_status' => 'new',
        ]);

        $this->importer()->import($form, [], false);

        $user = User::where('email', 'nophone@example.com')->firstOrFail();
        $this->assertNull($user->phone);
    }

    public function test_bad_row_is_logged_and_skipped_without_aborting_the_batch(): void
    {
        // Spec §5: a single failing submission must not abort the batch. A row
        // with no email cannot create a User — it should be marked 'error' while
        // the following valid row still imports.
        [$form] = $this->seedRolpaliForm();
        $bad = $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'NoEmail', 'email' => '', 'payment_status' => 'new',
        ]);
        $good = $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'Good', 'email' => 'good@example.com', 'payment_status' => 'new',
        ]);

        $rows = collect($this->importer()->import($form, [], false))->keyBy('submission_id');

        $this->assertEquals('error', $rows[$bad->id]['action']);
        $this->assertEquals('created', $rows[$good->id]['action']);
        $this->assertEquals(0, MembershipRequest::where('source_form_submission_id', $bad->id)->count());
        $this->assertEquals(1, MembershipRequest::where('source_form_submission_id', $good->id)->count());
    }

    public function test_dry_run_table_reports_amount_due_by_type_and_payment(): void
    {
        [$form] = $this->seedRolpaliForm();
        $lifePending = $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'LP', 'email' => 'lp@example.com', 'payment_status' => 'new',
        ]);
        $lifePaid = $this->seedSubmission($form, [
            'membership_type' => 'lifetime', 'full_name' => 'LA', 'email' => 'la@example.com', 'payment_status' => 'already',
        ]);
        $genPending = $this->seedSubmission($form, [
            'membership_type' => 'new-general', 'full_name' => 'GP', 'email' => 'gp@example.com', 'payment_status' => 'new',
        ]);

        $rows = collect($this->importer()->import($form, [], dryRun: true))->keyBy('submission_id');

        $this->assertEquals(10000, $rows[$lifePending->id]['amount_due']);
        $this->assertEquals(0, $rows[$lifePaid->id]['amount_due']);
        $this->assertEquals(500, $rows[$genPending->id]['amount_due']);
    }

    // --- helpers ----------------------------------------------------------

    /**
     * Create Form #1 with the 18 fields mirroring Rolpali's real form, keyed by
     * the form-answer keys the importer maps. Returns [$form, $fields].
     *
     * @return array{0: Form, 1: \Illuminate\Support\Collection<int, FormField>}
     */
    private function seedRolpaliForm(): array
    {
        $form = Form::factory()->published()->create([
            'title_en' => 'General Membership Application Form',
        ]);

        $defs = [
            ['membership_type', FieldType::SELECT],
            ['full_name', FieldType::TEXT],
            ['fathers_name', FieldType::TEXT],
            ['grandfathers_name', FieldType::TEXT],
            ['gender', FieldType::SELECT],
            ['date_of_birth', FieldType::DATE],
            ['citizenship_number', FieldType::TEXT],
            ['permanent_address', FieldType::TEXT],
            ['current_address', FieldType::TEXT],
            ['contact_number', FieldType::TEXT],
            ['email', FieldType::EMAIL],
            ['educational_qualification', FieldType::TEXT],
            ['profession', FieldType::TEXT],
            ['reason_for_joining_the_organization', FieldType::TEXT],
            ['social_service_experience', FieldType::TEXT],
            ['applicant_photo_2', FieldType::FILE],
            ['payment_status', FieldType::SELECT],
            ['payment_slip', FieldType::FILE],
        ];

        $sort = 0;
        $fields = collect($defs)->map(function (array $d) use ($form, &$sort) {
            return FormField::create([
                'form_id' => $form->id,
                'key' => $d[0],
                'type' => $d[1],
                'label_en' => ucwords(str_replace('_', ' ', $d[0])),
                'sort_order' => $sort++,
            ]);
        });

        return [$form, $fields];
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function seedSubmission(Form $form, array $answers): FormSubmission
    {
        return FormSubmission::create([
            'form_id' => $form->id,
            'answers' => $answers,
            'respondent_name' => $answers['full_name'] ?? null,
            'submitted_at' => now(),
        ]);
    }
}
