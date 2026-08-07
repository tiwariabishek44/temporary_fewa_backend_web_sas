<?php

namespace App\Services\Membership;

use App\Models\FormSubmission;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\RegistrationField;
use App\Models\User;
use App\Support\Forms\FieldType;
use App\Support\Membership\FormUploadReFiler;
use App\Support\Phone\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Generalized, per-form single-submission importer: turns ONE flagged public
 * form submission into a `pending_review` MembershipRequest with a backing User
 * account, re-filed photo/slip File rows, and normalized custom field values.
 *
 * Config-driven sibling of FormSubmissionMembershipImporter (the hardcoded
 * Rolpali CLI). Reads the form's per-form config from `forms.settings`:
 *   - feeds_membership (bool)  — the gate
 *   - member_type_id   (int)   — the admin-chosen target MemberType (bridge below)
 *   - field_map        (array) — { form_field_key: member_target }
 *
 * TAXONOMY BRIDGE: the admin picks a MemberType, onboarding assigns a
 * MembershipType. We resolve MemberType->membership_type_id and stamp THAT on the
 * request; on approval MembershipOnboardingService copies it to
 * member.membership_type_id, and the registration-mode MemberType roster
 * (MemberRosterQuery) filters on members.membership_type_id — so the approved
 * member surfaces under the chosen MemberType.
 *
 * SECURITY POSTURE (this handles ANONYMOUS public input):
 *   - Every submission ALWAYS creates a FRESH applicant User. It NEVER resolves,
 *     links, or mutates a pre-existing account by the submitted (unverified)
 *     email/phone — otherwise an attacker could attach a request to, or set a
 *     photo on, a known member's account. Admin reconciles real duplicates at
 *     approval (Member::firstOrNew on user_id).
 *   - A mapped answer is treated as a file id ONLY when its source form field is
 *     a FILE/IMAGE type, and FormUploadReFiler additionally refuses any source
 *     file that is not a genuine `form-uploads` upload (private-file IDOR guard).
 *   - It NEVER creates registration fields (schema mutation from public input);
 *     it only READS fields the admin provisioned at config time.
 *   - Failures/skips are recorded on the submission (routing_status) so a drop is
 *     visible to the admin instead of silently swallowed.
 *
 * IDEMPOTENCY: keyed on membership_requests.source_form_submission_id; a re-fire
 * or manual call is a no-op. DEDUPE: skips creation when an OPEN (pending_review)
 * request already exists for the same identity + membership type.
 *
 * Runs inside the tenant DB context (the observer fires in-tenant on submit).
 */
class FormMembershipRouter
{
    /** Reserved member-field targets that get special handling. */
    public const TARGET_FULL_NAME = 'full_name';

    public const TARGET_EMAIL = 'email';

    public const TARGET_PHONE = 'phone';

    public const TARGET_PROFILE_PHOTO = 'profile_photo';

    public const TARGET_PAYMENT_SLIP = 'payment_slip';

    /**
     * The member-field targets the config UI offers per form field, in display
     * order. Non-reserved targets are treated as custom values keyed by their
     * name (which equals the registration-field code the admin provisions).
     *
     * @var list<string>
     */
    public const MEMBER_FIELD_TARGETS = [
        self::TARGET_FULL_NAME,
        self::TARGET_EMAIL,
        self::TARGET_PHONE,
        'date_of_birth',
        'permanent_address',
        'temporary_address',
        'citizenship_number',
        'gender',
        self::TARGET_PROFILE_PHOTO,
        self::TARGET_PAYMENT_SLIP,
    ];

    /** File-only targets — a mapped answer is a files.id, valid only from a file/image field. */
    public const FILE_TARGETS = [
        self::TARGET_PROFILE_PHOTO,
        self::TARGET_PAYMENT_SLIP,
    ];

    // Routing outcomes recorded on form_submissions.routing_status.
    public const STATUS_ROUTED = 'routed';

    public const STATUS_DEDUPED = 'deduped';

    public const STATUS_SKIPPED_NOT_CONFIGURED = 'skipped_not_configured';

    public const STATUS_SKIPPED_NO_IDENTITY = 'skipped_no_identity';

    public const STATUS_ERROR = 'error';

    /**
     * Route a single submission into a membership request. Returns the request
     * (existing or newly created), or null when the form is not flagged / not
     * configured / the submission carries no usable identity / a duplicate is
     * open. Records the outcome on the submission's routing_status either way.
     */
    public function route(FormSubmission $submission): ?MembershipRequest
    {
        $form = $submission->form;
        if (! $form) {
            return null;
        }

        $settings = $form->settings ?? [];
        if (empty($settings['feeds_membership'])) {
            return null;
        }

        // Idempotency — the once-key. A re-fire / manual call is a no-op.
        $existing = MembershipRequest::query()
            ->where('source_form_submission_id', $submission->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        $memberType = MemberType::query()->find((int) ($settings['member_type_id'] ?? 0));
        if (! $memberType || ! $memberType->membership_type_id) {
            $this->mark($submission, self::STATUS_SKIPPED_NOT_CONFIGURED, 'Member type is missing or not linked to a membership type.');
            Log::warning('Form feeds_membership but its member type is missing/unlinked; not routing.', [
                'form_id' => $form->id, 'submission_id' => $submission->id,
                'member_type_id' => $settings['member_type_id'] ?? null,
            ]);

            return null;
        }

        $membershipType = MembershipType::query()->find($memberType->membership_type_id);
        if (! $membershipType) {
            $this->mark($submission, self::STATUS_SKIPPED_NOT_CONFIGURED, 'Linked membership type no longer exists.');

            return null;
        }

        $fieldTypes = $form->fields->pluck('type', 'key')->all();
        $parsed = $this->parseAnswers((array) ($settings['field_map'] ?? []), $submission->answers ?? [], $fieldTypes);

        $email = Str::lower($parsed['email']);
        $phoneRaw = $parsed['phone'];
        $cleanPhone = $this->cleanPhone($phoneRaw);
        $name = $parsed['name'] !== '' ? $parsed['name'] : (string) ($submission->respondent_name ?? '');

        // A user must be keyable on email or phone. Without either there is no
        // viable applicant account.
        if ($email === '' && $cleanPhone === null) {
            $this->mark($submission, self::STATUS_SKIPPED_NO_IDENTITY, 'Submission mapped no usable email or phone.');

            return null;
        }

        // Dedupe: an already-open request for the same identity + type.
        $dupe = MembershipRequest::query()
            ->where('status', 'pending_review')
            ->where('membership_type_id', $membershipType->id)
            ->where(function ($q) use ($email, $phoneRaw): void {
                if ($email !== '') {
                    $q->orWhere('email', $email);
                }
                if ($phoneRaw !== '') {
                    $q->orWhere('phone', $phoneRaw);
                }
            })
            ->first();
        if ($dupe) {
            $this->mark($submission, self::STATUS_DEDUPED, 'An open request already exists for this applicant and member type (#'.$dupe->id.').');

            return $dupe;
        }

        /** @var array<int, array{0:string,1:string}> $writtenBytes paths to clean up on rollback */
        $writtenBytes = [];
        $skippedNotes = $parsed['skipped'];

        try {
            $request = DB::transaction(function () use ($submission, $membershipType, $parsed, $email, $phoneRaw, $cleanPhone, $name, &$writtenBytes, &$skippedNotes): MembershipRequest {
                $user = $this->createFreshApplicant($email, $cleanPhone, $name);

                $customValues = [];
                $normalizedRows = [];

                // Photo → re-file (private, owner-stamped), stamp on the fresh user,
                // and mirror into the admin-provisioned maps_to=profile_photo field
                // so onboarding copies it onto the member. No field ⇒ user-only.
                if ($parsed['photo_file_id'] !== null) {
                    $newPhoto = FormUploadReFiler::reFile($parsed['photo_file_id'], 'profile_photo', $user->id);
                    if ($newPhoto) {
                        $writtenBytes[] = [$newPhoto->disk, $newPhoto->path];
                        $user->forceFill(['profile_photo_file_id' => $newPhoto->id])->save();

                        $photoCode = $this->photoFieldCode($membershipType->id);
                        if ($photoCode !== null) {
                            $customValues[$photoCode] = $newPhoto->id;
                        } else {
                            $skippedNotes[] = 'photo (no maps_to=profile_photo field on the member type — member auto-copy skipped)';
                        }
                    }
                }

                // Slip → re-file (private, owner-stamped) referenced by the request.
                $slip = null;
                if ($parsed['slip_file_id'] !== null) {
                    $slip = FormUploadReFiler::reFile($parsed['slip_file_id'], 'payment_slip', $user->id);
                    if ($slip) {
                        $writtenBytes[] = [$slip->disk, $slip->path];
                    }
                }

                // Custom (non-reserved) targets → always into the free-form JSON;
                // a normalized row ONLY when the admin already provisioned a field
                // with that code (never create schema from public input).
                foreach ($parsed['custom'] as $target => $value) {
                    $customValues[$target] = $value;
                    $field = RegistrationField::query()->where('code', $target)->where('is_active', true)->first();
                    if ($field) {
                        $normalizedRows[$field->id] = is_array($value) ? json_encode($value) : (string) $value;
                    } else {
                        $skippedNotes[] = $target.' (no registration field — stored as raw value only)';
                    }
                }

                $paymentStatus = ($membershipType->payment_mode === 'free') ? 'not_required' : 'pending';

                $request = MembershipRequest::query()->create([
                    'user_id' => $user->id,
                    'membership_type_id' => $membershipType->id,
                    'name' => $name !== '' ? $name : ($email !== '' ? $email : ($cleanPhone ?? 'Applicant')),
                    'phone' => $phoneRaw,
                    'email' => $email !== '' ? $email : ($cleanPhone ?? ''),
                    'custom_field_values' => $customValues,
                    'status' => 'pending_review',
                    'payment_status' => $paymentStatus,
                    'submitted_via' => 'self_service',
                    'submitted_at' => $submission->submitted_at ?? now(),
                    'status_changed_at' => now(),
                    'source_form_submission_id' => $submission->id,
                    'payment_slip_file_id' => $slip?->id,
                    'review_notes' => 'Routed from form "'.$submission->form->title_en.'" (submission #'.$submission->id.').',
                ]);

                foreach ($normalizedRows as $fieldId => $scalar) {
                    MembershipRequestFieldValue::query()->create([
                        'membership_request_id' => $request->id,
                        'registration_field_id' => $fieldId,
                        'value' => $scalar,
                    ]);
                }

                return $request;
            });
        } catch (\Throwable $e) {
            // Rollback removes the rows but NOT the re-filed bytes on the private
            // disk — clean them up so a failure doesn't orphan files.
            foreach ($writtenBytes as [$disk, $path]) {
                try {
                    Storage::disk($disk)->delete($path);
                } catch (\Throwable) {
                    // best-effort
                }
            }

            throw $e;
        }

        $note = 'Created request #'.$request->id.'.';
        if ($skippedNotes !== []) {
            $note .= ' Unmapped: '.implode('; ', $skippedNotes).'.';
        }
        $this->mark($submission, self::STATUS_ROUTED, $note);

        return $request;
    }

    /**
     * Parse the field_map + answers into identity, file ids (file/image source
     * fields only), and custom values, recording any skipped file mappings.
     *
     * @param  array<string, mixed>  $map  form_field_key => member_target
     * @param  array<string, mixed>  $answers  form_field_key => answer
     * @param  array<string, string>  $fieldTypes  form_field_key => field type
     * @return array{name:string,email:string,phone:string,photo_file_id:?int,slip_file_id:?int,custom:array<string,mixed>,skipped:list<string>}
     */
    private function parseAnswers(array $map, array $answers, array $fieldTypes): array
    {
        $out = [
            'name' => '', 'email' => '', 'phone' => '',
            'photo_file_id' => null, 'slip_file_id' => null,
            'custom' => [], 'skipped' => [],
        ];

        foreach ($map as $formKey => $target) {
            if (! is_string($target) || $target === '' || ! array_key_exists($formKey, $answers)) {
                continue;
            }
            $value = $answers[$formKey];
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (in_array($target, self::FILE_TARGETS, true)) {
                // A file target is only honored from a FILE/IMAGE source field —
                // never a text/number field carrying an arbitrary files.id.
                $type = $fieldTypes[$formKey] ?? null;
                if ($type !== FieldType::FILE && $type !== FieldType::IMAGE) {
                    $out['skipped'][] = $target.' (mapped from non-file field "'.$formKey.'")';

                    continue;
                }
                $fileId = $this->firstFileId($value);
                if ($fileId === null) {
                    continue;
                }
                $out[$target === self::TARGET_PROFILE_PHOTO ? 'photo_file_id' : 'slip_file_id'] = $fileId;

                continue;
            }

            match ($target) {
                self::TARGET_FULL_NAME => $out['name'] = $this->asString($value),
                self::TARGET_EMAIL => $out['email'] = $this->asString($value),
                self::TARGET_PHONE => $out['phone'] = $this->asString($value),
                default => $out['custom'][$target] = $value,
            };
        }

        return $out;
    }

    /**
     * ALWAYS create a fresh applicant User — never resolve/link/mutate an existing
     * account by the submitted (unverified) email/phone. A real email/phone is
     * stamped ONLY when it is not already owned by another account (email is
     * nullable + unique, phone is nullable + unique); otherwise it is left null on
     * the user and preserved on the request, avoiding both a unique collision and
     * any binding to the pre-existing account. The account gets a RANDOM password
     * (applicant sets their own via reset / admin sets it at approval) and is
     * activated; email is NOT auto-verified (it was never confirmed).
     */
    private function createFreshApplicant(string $email, ?string $cleanPhone, string $name): User
    {
        $displayName = $name !== '' ? $name : ($email !== '' ? $email : ($cleanPhone ?? 'Applicant'));

        $freeEmail = ($email !== '' && ! User::query()->where('email', $email)->exists()) ? $email : null;
        $freePhone = ($cleanPhone !== null && ! User::query()->where('phone', $cleanPhone)->exists()) ? $cleanPhone : null;

        $user = User::query()->create([
            'name' => $displayName,
            'email' => $freeEmail,
            'password' => Str::password(24),
            'phone' => $freePhone,
        ]);

        $user->forceFill([
            'is_active' => true,
            'registered_at' => $user->registered_at ?? now(),
        ])->save();

        return $user;
    }

    /**
     * Read-only: the code of the maps_to=profile_photo file field attached to the
     * membership type (provisioned admin-time). Mirrors ProfilePhotoCopier's
     * resolver so the runtime copy and this write agree on which field is "photo".
     */
    private function photoFieldCode(int $membershipTypeId): ?string
    {
        return RegistrationField::query()
            ->where('field_type', RegistrationField::TYPE_FILE)
            ->where('is_active', true)
            ->whereJsonContains('for_membership_type_ids', $membershipTypeId)
            ->whereJsonContains('options->maps_to', 'profile_photo')
            ->orderBy('order_index')
            ->value('code');
    }

    private function mark(FormSubmission $submission, string $status, string $note): void
    {
        $submission->forceFill([
            'routing_status' => $status,
            'routing_note' => Str::limit($note, 480, ''),
        ])->save();
    }

    /**
     * Canonicalize a raw phone to the bare login form, or null when it is not a
     * plausible phone (7–15 digits). Mirrors the Rolpali importer.
     */
    private function cleanPhone(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        $digits = PhoneNumber::normalize($raw);

        if ($digits === '' || strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }

        return $digits;
    }

    private function asString(mixed $value): string
    {
        if (is_array($value)) {
            $value = $value[0] ?? '';
        }

        return trim((string) $value);
    }

    /**
     * A file answer is a files.id (single) or a list of ids (multiple upload).
     * Take the first positive id.
     */
    private function firstFileId(mixed $answer): ?int
    {
        if (is_array($answer)) {
            $answer = $answer[0] ?? null;
        }

        $id = (int) $answer;

        return $id > 0 ? $id : null;
    }
}
