<?php

namespace App\Services\Membership;

use App\Events\MembershipRequestSubmitted;
use App\Livewire\Concerns\ProcessesCustomFieldDates;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipRequestFieldValue;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Documents\RequirementService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegistrationService
{
    use ProcessesCustomFieldDates;

    public function __construct(
        private readonly RequirementService $requirementService,
        private readonly RegistrationFieldService $fieldService,
    ) {}

    /**
     * Create a minimal user account (simplified registration).
     */
    public function createAccount(string $name, string $email, string $password, ?string $phone = null): User
    {
        // Canonicalize to the bare 10-digit login form so the pre-check + store
        // below use the SAME value the login resolver derives — a defensive
        // choke point for callers (e.g. the web wizard) that reach the service
        // without passing through SimpleRegisterRequest's prepareForValidation.
        $phone = PhoneNumber::normalizeNullable($phone);

        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => __('An account with this email already exists.'),
            ]);
        }

        if ($phone !== null && $phone !== '' && User::query()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => __('registration.validation.phone_taken'),
            ]);
        }

        try {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone !== '' ? $phone : null,
                'password' => Hash::make($password),
                'preferred_locale' => app()->getLocale(),
                'registered_at' => now(),
            ]);

            // is_member / is_active are not mass-assignable — set explicitly.
            $user->forceFill([
                'is_member' => false,
                'is_active' => true,
            ])->save();

            return $user;
        } catch (UniqueConstraintViolationException $e) {
            // Race-condition safety net mirroring completeProfile(): another
            // request claimed the email/phone between the pre-check and the
            // insert. Re-surface as a friendly field error rather than a 500.
            throw $this->contactUniquenessException($e);
        }
    }

    /**
     * Complete a user's profile: validate dynamic fields, create membership request, store documents.
     *
     * @param  array<string, mixed>  $fieldValues  Keyed by field code
     * @param  array<int, array{path:string, original_name:string|null, mime_type:string|null, size:int|null}>  $documentData
     */
    public function completeProfile(
        User $user,
        int $membershipTypeId,
        array $fieldValues,
        array $documentData,
        bool $acceptTerms,
        ?string $phone = null,
    ): MembershipRequest {
        // Canonicalize once, up front: every downstream use — the uniqueness
        // pre-check, the users.phone update, and the denormalized
        // membership_requests.phone — then stores the same bare 10-digit form
        // the login resolver matches on.
        $phone = PhoneNumber::normalizeNullable($phone);

        if (! $acceptTerms) {
            throw ValidationException::withMessages([
                'accept_terms' => __('You must accept the terms and conditions to continue.'),
            ]);
        }

        $membershipType = MembershipType::query()->where('is_active', true)->findOrFail($membershipTypeId);

        // Validate dynamic fields. Pass the acting user so `file`-field answers
        // are checked for ownership (C1 IDOR fix) — an applicant may only
        // reference files they uploaded themselves.
        $validatedFields = $this->fieldService->validateFieldValues($fieldValues, $membershipTypeId, $user->id);

        // Route date fields through the DateFieldSubmissionHandler so we get
        // canonical AD scalars + optional __bs siblings. Non-date fields pass through.
        $activeFieldDefs = $this->fieldService->activeFieldsForMembershipType($membershipTypeId);
        $defsByCode = $activeFieldDefs->keyBy('code');
        $tenantDefault = DateFieldCalendarConfig::fromSettings()->defaultCalendar;

        // Build a collection of lightweight objects that ProcessesCustomFieldDates expects:
        // each entry must have ->type, ->required, ->allowed_calendars.
        $defObjects = $defsByCode->map(fn (array $f) => (object) [
            'type' => $f['field_type'],
            'required' => ($f['requirement'] ?? null) === 'required',
            'allowed_calendars' => $f['options']['allowed_calendars'] ?? [],
        ]);

        $cleanedFields = $this->processCustomFieldDates($defObjects, $validatedFields, $tenantDefault);

        // Validate documents
        $documents = $this->validateDocuments($documentData, $membershipType->id);

        // Guard phone (and, defensively, email) uniqueness BEFORE the write.
        // users.phone carries a UNIQUE index; writing a phone already owned by
        // another user raised "1062 Duplicate entry ... users_phone_unique" → a
        // 500 at submit. Surface a friendly, localized field error instead.
        // (The race-condition window is closed by the catch around $user->update().)
        $this->assertContactUniqueness($user, $phone);

        try {
            $membershipRequest = DB::transaction(function () use ($user, $membershipType, $cleanedFields, $defsByCode, $documents, $phone): MembershipRequest {
                // Update user with phone if provided
                $userUpdates = ['profile_completed_at' => now()];
                if ($phone) {
                    $userUpdates['phone'] = $phone;
                }

                // Mirror the PAN answers onto their dedicated user columns.
                $legacyFieldMap = [
                    'pan_number_en' => 'pan_number_en',
                    'pan_number_ne' => 'pan_number_ne',
                ];
                // Use cleanedFields for legacy map (date fields now carry the AD scalar).
                foreach ($legacyFieldMap as $fieldCode => $column) {
                    if (isset($cleanedFields[$fieldCode])) {
                        $userUpdates[$column] = $cleanedFields[$fieldCode];
                    }
                }

                $user->update($userUpdates);

                // Build denormalized JSON for quick access: include AD canonical + __bs siblings.
                $membershipRequest = MembershipRequest::query()->create([
                    'user_id' => $user->id,
                    'membership_type_id' => $membershipType->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $phone ?? $user->phone,
                    'pan_number_en' => $cleanedFields['pan_number_en'] ?? null,
                    'pan_number_ne' => $cleanedFields['pan_number_ne'] ?? null,
                    'custom_field_values' => $cleanedFields,
                    'status' => 'pending_review',
                    'payment_status' => $membershipType->requiresPayment() ? 'pending' : 'not_required',
                    'submitted_at' => now(),
                    'status_changed_at' => now(),
                    'submitted_via' => 'self_service',
                ]);

                // Store field values in the normalized table: iterate canonical field definitions
                // (not raw cleaned keys) so __bs sibling keys are never inserted as rows.
                foreach ($defsByCode as $code => $fieldDef) {
                    // For date fields only the AD canonical scalar is stored here;
                    // the optional __bs sibling lives in the JSON map (custom_field_values).
                    $value = $cleanedFields[$code] ?? null;

                    if ($value === null && ! isset($cleanedFields[$code])) {
                        continue;
                    }

                    MembershipRequestFieldValue::query()->create([
                        'membership_request_id' => $membershipRequest->id,
                        'registration_field_id' => $fieldDef['id'],
                        'value' => is_array($value) ? json_encode($value) : (string) ($value ?? ''),
                    ]);
                }

                // Move documents
                $directoriesToCleanup = [];
                foreach ($documents as $documentTypeId => $info) {
                    $finalDirectory = "membership_requests/{$membershipRequest->id}";
                    Storage::disk('private')->makeDirectory($finalDirectory);
                    $targetPath = $finalDirectory.'/'.basename($info['path']);
                    Storage::disk('private')->move($info['path'], $targetPath);
                    $directoriesToCleanup[] = dirname($info['path']);

                    MembershipRequestDocument::query()->create([
                        'membership_request_id' => $membershipRequest->id,
                        'document_type_id' => $documentTypeId,
                        'filepath' => $targetPath,
                        'original_name' => $info['original_name'],
                        'mime_type' => $info['mime_type'],
                        'filesize' => $info['size'],
                    ]);
                }

                foreach (array_unique($directoriesToCleanup) as $directory) {
                    if (str_starts_with($directory, 'registrations/tmp')) {
                        Storage::disk('private')->deleteDirectory($directory);
                    }
                }

                return $membershipRequest;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Race-condition safety net: another request claimed the phone/email
            // between the pre-check and the write. The DB transaction has rolled
            // back, so re-surface as a friendly field error rather than a 500.
            throw $this->contactUniquenessException($e);
        }

        // Acknowledge receipt to the applicant (in-app + push) AFTER the
        // transaction commits, so the notification listener never reads a
        // half-written request. Fired outside the try so a notification
        // hiccup cannot masquerade as a uniqueness violation.
        MembershipRequestSubmitted::dispatch($membershipRequest);

        return $membershipRequest;
    }

    /**
     * Reject a phone/email already owned by ANOTHER user before we attempt the
     * write, surfacing a localized validation error on the offending field.
     */
    private function assertContactUniqueness(User $user, ?string $phone): void
    {
        $errors = [];

        if ($phone !== null && $phone !== '') {
            $phoneTaken = User::query()
                ->where('phone', $phone)
                ->whereKeyNot($user->getKey())
                ->exists();

            if ($phoneTaken) {
                $errors['phone'] = __('registration.validation.phone_taken');
            }
        }

        // Defensive: email is set at account creation, but if a collision somehow
        // exists on another row, surface it here too rather than 500 on write.
        if ($user->email !== null && $user->email !== '') {
            $emailTaken = User::query()
                ->where('email', $user->email)
                ->whereKeyNot($user->getKey())
                ->exists();

            if ($emailTaken) {
                $errors['email'] = __('registration.validation.email_taken');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Map a unique-constraint violation onto a friendly, localized validation
     * error keyed by the colliding field (phone/email), falling back to phone.
     */
    private function contactUniquenessException(UniqueConstraintViolationException $e): ValidationException
    {
        $message = $e->getMessage();

        if (str_contains($message, 'users_email_unique') || str_contains($message, "key 'email'")) {
            return ValidationException::withMessages([
                'email' => __('registration.validation.email_taken'),
            ]);
        }

        // Default to phone — it is the only other unique contact column written here.
        return ValidationException::withMessages([
            'phone' => __('registration.validation.phone_taken'),
        ]);
    }

    /**
     * @return array<int, array{path:string, original_name:string|null, mime_type:string|null, size:int|null}>
     */
    private function validateDocuments(array $documentData, int $membershipTypeId): array
    {
        $documents = [];

        $requirements = $this->requirementService
            ->activeRequirementsForMembershipType($membershipTypeId)
            ->keyBy('document_type_id');

        foreach ($requirements as $documentTypeId => $requirement) {
            $entry = $documentData[$documentTypeId] ?? null;

            if ($requirement['requirement'] === 'required' && empty($entry)) {
                throw ValidationException::withMessages([
                    'documents.'.$documentTypeId => __(':document is required.', ['document' => $requirement['name_en']]),
                ]);
            }

            if ($entry) {
                $documents[$documentTypeId] = $entry;
            }
        }

        return $documents;
    }

    /**
     * @param  array<int, array{code?:string,key?:string,filename?:string,content:string}>  $documents
     * @return array<int, array{path:string, original_name:string, mime_type:string|null, size:int|null}>
     */
    public function prepareDocumentsFromPayload(array $documents, int $membershipTypeId): array
    {
        $prepared = [];

        $requirements = $this->requirementService
            ->activeRequirementsForMembershipType($membershipTypeId)
            ->keyBy(fn (array $item) => $item['code']);

        foreach ($documents as $document) {
            $lookupKey = $document['code'] ?? $document['key'] ?? null;

            if (! $lookupKey || ! $requirements->has($lookupKey)) {
                throw ValidationException::withMessages([
                    'documents' => __('Invalid document key :key', ['key' => $lookupKey ?? '']),
                ]);
            }

            $requirement = $requirements->get($lookupKey);

            $payload = $this->decodeBase64Document($document['content'] ?? '');

            if (! empty($requirement['allowed_mime']) && $payload['mime'] !== null && ! in_array($payload['mime'], $requirement['allowed_mime'], true)) {
                throw ValidationException::withMessages([
                    'documents' => __('Invalid file type for :document', ['document' => $requirement['name_en']]),
                ]);
            }

            if (! empty($requirement['max_size_kb']) && $payload['size'] > ($requirement['max_size_kb'] * 1024)) {
                throw ValidationException::withMessages([
                    'documents' => __('File too large for :document', ['document' => $requirement['name_en']]),
                ]);
            }

            $tmpDir = 'registrations/tmp/api/'.Str::uuid().'/'.$requirement['code'];
            Storage::disk('private')->makeDirectory($tmpDir);

            $filename = $document['filename'] ?? ($requirement['code'].'.bin');
            $path = $tmpDir.'/'.$filename;

            Storage::disk('private')->put($path, $payload['binary']);

            $prepared[$requirement['document_type_id']] = [
                'path' => $path,
                'original_name' => $filename,
                'mime_type' => $payload['mime'],
                'size' => $payload['size'],
            ];
        }

        return $prepared;
    }

    /**
     * @return array{binary:string, mime:?string, size:int}
     */
    private function decodeBase64Document(string $encoded): array
    {
        if (str_contains($encoded, ';base64,')) {
            [$meta, $content] = explode(';base64,', $encoded, 2);
            $mime = str_replace('data:', '', $meta);
        } else {
            $content = $encoded;
            $mime = null;
        }

        $binary = base64_decode($content, true);

        if ($binary === false) {
            throw ValidationException::withMessages([
                'documents' => __('Invalid document encoding provided.'),
            ]);
        }

        return [
            'binary' => $binary,
            'mime' => $mime,
            'size' => strlen($binary),
        ];
    }
}
