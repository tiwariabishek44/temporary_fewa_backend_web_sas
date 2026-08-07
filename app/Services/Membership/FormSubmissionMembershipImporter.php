<?php

namespace App\Services\Membership;

use App\Models\File;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * One-time, idempotent importer that turns a tenant's custom Form submissions
 * into membership-review requests. It ensures the two membership types
 * (Lifetime / General) and the mirrored registration fields exist, then maps
 * each non-junk submission into a `pending_review` MembershipRequest with a
 * backing User account, normalized field values, custom_field_values JSON, and
 * re-filed payment-slip / applicant-photo File rows.
 *
 * Idempotency keys: MembershipRequest.source_form_submission_id (per submission),
 * users.email (per applicant), registration_fields.code, membership_types.name_en.
 * Re-running is a no-op for already-imported submissions.
 *
 * Used by App\Console\Commands\ImportRolpaliFormLeadsCommand. Must run inside
 * the target tenant's DB context (the command wraps it in $tenant->run()).
 */
class FormSubmissionMembershipImporter
{
    /**
     * Mirrored registration-field definitions. NOTE: registration_fields has no
     * file/textarea type — long text fields use 'text' (RegistrationField::FIELD_TYPES).
     * The applicant photo is NOT a registration field; it is set on the created
     * User's profile_photo_file_id instead.
     */
    public const REGISTRATION_FIELDS = [
        ['code' => 'fathers_name',              'field_type' => 'text',   'label_en' => "Father's Name",             'label_ne' => 'बुबाको नाम'],
        ['code' => 'grandfathers_name',         'field_type' => 'text',   'label_en' => "Grandfather's Name",        'label_ne' => 'हजुरबुबाको नाम'],
        ['code' => 'gender',                    'field_type' => 'select', 'label_en' => 'Gender',                    'label_ne' => 'लिङ्ग',
            'options' => [
                ['value' => 'male', 'label_en' => 'Male', 'label_ne' => 'पुरुष'],
                ['value' => 'female', 'label_en' => 'Female', 'label_ne' => 'महिला'],
                ['value' => 'other', 'label_en' => 'Other', 'label_ne' => 'अन्य'],
            ]],
        ['code' => 'date_of_birth',             'field_type' => 'date',   'label_en' => 'Date of Birth',             'label_ne' => 'जन्म मिति'],
        ['code' => 'citizenship_number',        'field_type' => 'text',   'label_en' => 'Citizenship Number',        'label_ne' => 'नागरिकता नम्बर'],
        ['code' => 'permanent_address',         'field_type' => 'text',   'label_en' => 'Permanent Address',         'label_ne' => 'स्थायी ठेगाना'],
        ['code' => 'temporary_address',         'field_type' => 'text',   'label_en' => 'Temporary Address',         'label_ne' => 'अस्थायी ठेगाना'],
        ['code' => 'educational_qualification', 'field_type' => 'text',   'label_en' => 'Educational Qualification', 'label_ne' => 'शैक्षिक योग्यता'],
        ['code' => 'profession',                'field_type' => 'text',   'label_en' => 'Profession',                'label_ne' => 'पेशा'],
        ['code' => 'reason_for_joining',        'field_type' => 'text',   'label_en' => 'Reason for Joining',        'label_ne' => 'सम्मिलित हुनुको कारण'],
        ['code' => 'social_service_experience', 'field_type' => 'text',   'label_en' => 'Social Service Experience', 'label_ne' => 'सामाजिक सेवाको अनुभव'],
    ];

    /**
     * Form-answer key → registration-field code. Drives both the normalized
     * MembershipRequestFieldValue rows and the custom_field_values JSON.
     */
    private const CUSTOM_KEYS = [
        'fathers_name' => 'fathers_name',
        'grandfathers_name' => 'grandfathers_name',
        'gender' => 'gender',
        'date_of_birth' => 'date_of_birth',
        'citizenship_number' => 'citizenship_number',
        'permanent_address' => 'permanent_address',
        'current_address' => 'temporary_address',
        'educational_qualification' => 'educational_qualification',
        'profession' => 'profession',
        'reason_for_joining_the_organization' => 'reason_for_joining',
        'social_service_experience' => 'social_service_experience',
    ];

    public function __construct(
        private readonly RegistrationFieldService $fieldService = new RegistrationFieldService,
    ) {}

    /**
     * Ensure the Lifetime + General membership types exist (idempotent by name_en).
     *
     * @return array{lifetime: MembershipType, general: MembershipType}
     */
    public function ensureTypes(): array
    {
        // NOTE: membership_types.period_months is NOT NULL (default 12) in the
        // tenant schema, so Lifetime cannot use null as the spec originally
        // assumed. The value is inert for lifetime types — MembershipOnboardingService
        // / RenewalService short-circuit on is_lifetime before ever reading
        // period_months — so Lifetime takes the schema default 12 (never used).
        return [
            'lifetime' => $this->ensureType('Lifetime', 'आजीवन सदस्य', true, 10000, 12),
            'general' => $this->ensureType('General', 'साधारण सदस्य', false, 500, 12),
        ];
    }

    private function ensureType(string $nameEn, string $nameNe, bool $lifetime, int $charge, int $months): MembershipType
    {
        $existing = MembershipType::query()->where('name_en', $nameEn)->first();
        if ($existing) {
            return $existing;
        }

        return MembershipType::query()->create([
            'code_numeric' => $this->nextTypeCode(),
            'name_en' => $nameEn,
            'name_ne' => $nameNe,
            'is_lifetime' => $lifetime,
            'payment_mode' => 'paid',
            'default_renewal_charge' => $charge,
            'period_months' => $months,
            'is_active' => true,
            'order_index' => (int) MembershipType::query()->max('order_index') + 10,
        ]);
    }

    /**
     * Allocate the lowest free 2-digit code_numeric (skips collisions such as
     * the existing 4-char "_DF_" placeholder or any 2-digit code already taken).
     */
    private function nextTypeCode(): string
    {
        for ($i = 1; $i <= 99; $i++) {
            $code = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            if (! MembershipType::query()->where('code_numeric', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('No free 2-digit membership type code available.');
    }

    /**
     * Ensure the mirrored registration fields exist (idempotent by `code`) and
     * are attached to BOTH given membership types.
     *
     * @param  array<int, int>  $typeIds
     * @return Collection<string, RegistrationField> keyed by `code`
     */
    public function ensureRegistrationFields(array $typeIds): Collection
    {
        $order = (int) RegistrationField::query()->max('order_index');

        foreach (self::REGISTRATION_FIELDS as $def) {
            $field = RegistrationField::query()->firstOrCreate(
                ['code' => $def['code']],
                [
                    'field_type' => $def['field_type'],
                    'label_en' => $def['label_en'],
                    'label_ne' => $def['label_ne'] ?? null,
                    'options' => $def['options'] ?? null,
                    'is_active' => true,
                    'order_index' => $order += 10,
                ]
            );

            // MERGE (do not replace) the type assignments: setForMembershipTypes
            // overwrites for_membership_type_ids, so a re-run would otherwise STRIP
            // any types an admin attached to this field in the interim. Union our
            // two types with whatever is already there, so re-running is safe.
            $merged = array_values(array_unique(array_merge(
                array_map('intval', $field->for_membership_type_ids ?? []),
                array_map('intval', $typeIds),
            )));
            $this->fieldService->setForMembershipTypes($field, $merged);
        }

        return RegistrationField::query()->get()->keyBy('code');
    }

    /**
     * Import the form's submissions into membership requests.
     *
     * @param  array<int, int>  $skipIds  submission ids to skip (junk)
     * @return array<int, array{submission_id:int,name:string,email:string,type:string,payment_status:string,amount_due:int,has_slip:bool,action:string}>
     *                                                                                                                                                    action ∈ created|skipped_junk|skipped_exists|would_create
     */
    public function import(Form $form, array $skipIds, bool $dryRun): array
    {
        // A true dry-run writes NOTHING: resolve types for the mapping table
        // in-memory (existing rows or non-persisted stubs with the spec charges)
        // and skip the registration-field setup entirely.
        if ($dryRun) {
            return $this->dryRun($form, array_map('intval', $skipIds));
        }

        $types = $this->ensureTypes();
        $fields = $this->ensureRegistrationFields([$types['lifetime']->id, $types['general']->id]);
        $skipIds = array_map('intval', $skipIds);
        $results = [];

        foreach ($form->submissions()->orderBy('id')->get() as $sub) {
            if (in_array((int) $sub->id, $skipIds, true)) {
                $results[] = $this->row($sub, $types, 'skipped_junk');

                continue;
            }

            if (MembershipRequest::query()->where('source_form_submission_id', $sub->id)->exists()) {
                $results[] = $this->row($sub, $types, 'skipped_exists');

                continue;
            }

            // Spec §5: each submission is written in its own transaction; a single
            // bad row is logged + skipped and never aborts the batch.
            try {
                DB::transaction(function () use ($sub, $types, $fields, &$results) {
                    $this->importOne($sub, $types, $fields);
                    $results[] = $this->row($sub, $types, 'created');
                });
            } catch (\Throwable $e) {
                Log::error('Form-lead import failed for submission '.$sub->id.': '.$e->getMessage(), [
                    'submission_id' => $sub->id,
                    'exception' => $e,
                ]);
                $results[] = $this->row($sub, $types, 'error');
            }
        }

        return $results;
    }

    /**
     * Dry-run: build the mapping table WITHOUT writing anything. Types are
     * resolved from existing rows when present, else as non-persisted stubs
     * carrying the spec name/charge so amount_due is reported correctly.
     *
     * @param  array<int, int>  $skipIds
     * @return array<int, array{submission_id:int,name:string,email:string,type:string,payment_status:string,amount_due:int,has_slip:bool,action:string}>
     */
    private function dryRun(Form $form, array $skipIds): array
    {
        $types = $this->previewTypes();
        $results = [];

        foreach ($form->submissions()->orderBy('id')->get() as $sub) {
            if (in_array((int) $sub->id, $skipIds, true)) {
                $results[] = $this->row($sub, $types, 'skipped_junk');

                continue;
            }

            if (MembershipRequest::query()->where('source_form_submission_id', $sub->id)->exists()) {
                $results[] = $this->row($sub, $types, 'skipped_exists');

                continue;
            }

            $results[] = $this->row($sub, $types, 'would_create');
        }

        return $results;
    }

    /**
     * In-memory type pair for dry-run reporting — reuses an existing row when the
     * type already exists (by name_en), otherwise a non-persisted stub with the
     * spec charge. Never touches the DB.
     *
     * @return array{lifetime: MembershipType, general: MembershipType}
     */
    private function previewTypes(): array
    {
        return [
            'lifetime' => MembershipType::query()->where('name_en', 'Lifetime')->first()
                ?? new MembershipType(['name_en' => 'Lifetime', 'default_renewal_charge' => 10000, 'is_lifetime' => true]),
            'general' => MembershipType::query()->where('name_en', 'General')->first()
                ?? new MembershipType(['name_en' => 'General', 'default_renewal_charge' => 500, 'is_lifetime' => false]),
        ];
    }

    /**
     * @param  array{lifetime: MembershipType, general: MembershipType}  $types
     * @param  Collection<string, RegistrationField>  $fields
     */
    private function importOne(FormSubmission $sub, array $types, Collection $fields): void
    {
        $a = $sub->answers ?? [];
        $type = $this->mapType((string) ($a['membership_type'] ?? ''), $types);
        $payStatus = $this->mapPaymentStatus($a['payment_status'] ?? null);

        // The account is keyed on email (users.email is NOT NULL + unique). A row
        // without a usable email cannot create a User — surface it as a per-row
        // error (caught in import()) rather than a DB null violation. The real 10
        // leads all have valid emails; junk rows are excluded via --skip.
        $email = trim((string) ($a['email'] ?? ''));
        if ($email === '') {
            throw new \RuntimeException('Submission has no email; cannot create user account.');
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $a['full_name'] ?? $email,
                'password' => '12345678', // 'hashed' cast hashes this — never bcrypt manually
                'phone' => $this->cleanPhone($a['contact_number'] ?? null),
            ]
        );

        // is_active + email_verified_at are NOT in User::$fillable, so set them
        // via forceFill — only on the freshly created account (an existing user
        // is left untouched for idempotency).
        if ($user->wasRecentlyCreated) {
            $user->forceFill([
                'is_active' => true,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        }

        $photo = $this->reFile($a['applicant_photo_2'] ?? null, 'profile_photo', $user->id);
        if ($photo && ! $user->profile_photo_file_id) {
            $user->forceFill(['profile_photo_file_id' => $photo->id])->save();
        }

        $slip = $this->reFile($a['payment_slip'] ?? null, 'payment_slip', $user->id);

        // membership_requests.{name,phone,email} are NOT NULL with no default.
        // The request preserves what was submitted (the RAW phone, even if
        // non-dialable), unlike the User account which only stores a clean +
        // unique dialable phone (null otherwise). Empty-string fallbacks keep the
        // NOT NULL columns satisfiable for sparse junk-ish rows.
        //
        // `current_address` is no longer written to a dedicated column — it flows
        // through CUSTOM_KEYS into the `temporary_address` registration field
        // (both the custom_field_values JSON and the normalized field-value row),
        // which is what the ID card's `custom:temporary_address` slot reads.
        $name = (string) ($a['full_name'] ?? $email);

        $req = MembershipRequest::query()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'name' => $name,
            'phone' => (string) ($a['contact_number'] ?? ''),
            'email' => $email,
            'custom_field_values' => $this->customJson($a),
            'status' => 'pending_review',
            'payment_status' => $payStatus,
            'submitted_via' => 'admin_import',
            'submitted_at' => $sub->submitted_at,
            'status_changed_at' => now(),
            'source_form_submission_id' => $sub->id,
            'payment_slip_file_id' => $slip?->id,
            'review_notes' => $this->originNote($a),
        ]);

        $this->writeFieldValues($req, $a, $fields);
    }

    /**
     * @param  array{lifetime: MembershipType, general: MembershipType}  $types
     */
    private function mapType(string $answer, array $types): MembershipType
    {
        return $answer === 'lifetime' ? $types['lifetime'] : $types['general'];
    }

    private function mapPaymentStatus(?string $answer): string
    {
        return $answer === 'already' ? 'paid' : 'pending';
    }

    /**
     * Return clean digits only when plausibly a phone (7–15 digits) and not
     * already taken by another user (phone has a unique constraint). Gibberish
     * or duplicates → null.
     */
    private function cleanPhone(?string $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        // Canonicalize to the bare 10-digit login form (strips a +977/00977
        // country prefix too), so imported applicants can log in by phone and
        // dedupe against the same stored form the login resolver derives.
        $digits = PhoneNumber::normalize($raw);

        if ($digits === '' || strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }

        if (User::query()->where('phone', $digits)->exists()) {
            return null;
        }

        return $digits;
    }

    /**
     * Re-file a source form-upload into a private collection the review pipeline
     * recognizes. Physically COPIES the source bytes to a NEW unique path under
     * `uploads/{collection}/` (the prefix the private-file authorizer dispatches
     * on, PrivateFileDownloadController) and creates a NEW File row pointing at
     * that copy. We cannot reuse the source path: `files.path` is UNIQUE and the
     * form-upload `form-uploads/` prefix is admin-only (not request/photo aware).
     * The original form-upload row + its bytes are never mutated.
     *
     * Collections: 'payment_slip' (slip → request) and 'profile_photo' (photo →
     * user) — both have explicit branches in the private-file authorizer.
     *
     * The re-filed row is stamped with `owner_user_id` = the applicant (the user
     * this import creates/updates). This is REQUIRED for photos: the private-file
     * authorizer resolves a profile_photo's owner from `files.owner_user_id` ONLY
     * (no claim fallback — the claim columns are attacker-writable), so a
     * null-owner imported photo would fail closed and neither the applicant nor a
     * reviewer could view it. Stamping it here is the same rule the web/API upload
     * paths already follow.
     */
    private function reFile(mixed $fileId, string $collection, ?int $ownerUserId = null): ?File
    {
        return \App\Support\Membership\FormUploadReFiler::reFile($fileId, $collection, $ownerUserId);
    }

    /**
     * @param  array<string, mixed>  $a
     * @return array<string, mixed>
     */
    private function customJson(array $a): array
    {
        $out = [];
        foreach (self::CUSTOM_KEYS as $formKey => $code) {
            if (array_key_exists($formKey, $a) && $a[$formKey] !== null && $a[$formKey] !== '') {
                $out[$code] = $a[$formKey];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  Collection<string, RegistrationField>  $fields
     */
    private function writeFieldValues(MembershipRequest $req, array $a, Collection $fields): void
    {
        foreach (self::CUSTOM_KEYS as $formKey => $code) {
            $val = $a[$formKey] ?? null;
            if ($val === null || $val === '') {
                continue;
            }

            $field = $fields->get($code);
            if (! $field) {
                continue;
            }

            MembershipRequestFieldValue::query()->create([
                'membership_request_id' => $req->id,
                'registration_field_id' => $field->id,
                'value' => is_array($val) ? json_encode($val) : $val,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $a
     */
    private function originNote(array $a): string
    {
        return 'Imported from custom form ('.($a['membership_type'] ?? 'n/a').', payment: '.($a['payment_status'] ?? 'n/a').').';
    }

    /**
     * @param  array{lifetime: MembershipType, general: MembershipType}  $types
     * @return array{submission_id:int,name:string,email:string,type:string,payment_status:string,amount_due:int,has_slip:bool,action:string}
     */
    private function row(FormSubmission $sub, array $types, string $action): array
    {
        $a = $sub->answers ?? [];
        $type = $this->mapType((string) ($a['membership_type'] ?? ''), $types);
        $pay = $this->mapPaymentStatus($a['payment_status'] ?? null);

        return [
            'submission_id' => (int) $sub->id,
            'name' => (string) ($a['full_name'] ?? ''),
            'email' => (string) ($a['email'] ?? ''),
            'type' => $type->name_en,
            'payment_status' => $pay,
            'amount_due' => $pay === 'paid' ? 0 : (int) $type->default_renewal_charge,
            'has_slip' => ! empty($a['payment_slip']),
            'action' => $action,
        ];
    }
}
