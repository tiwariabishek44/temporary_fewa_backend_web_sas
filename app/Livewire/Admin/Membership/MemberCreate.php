<?php

namespace App\Livewire\Admin\Membership;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\ProcessesCustomFieldDates;
use App\Livewire\Concerns\WithAddressCapture;
use App\Models\MembershipType;
use App\Services\Documents\RequirementService;
use App\Services\Membership\AdminOnboardService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Forms\CalendarSystem;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Forms\DateFieldSubmissionHandler;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Phone\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class MemberCreate extends Component
{
    use InteractsWithToasts;
    use ProcessesCustomFieldDates;
    use WithAddressCapture;
    use WithFileUploads;

    public string $name = '';

    /**
     * Email is OPTIONAL for admin-created members. Blank input is normalized to
     * a real null in save() (never ''), so the nullable+unique users.email index
     * stores NULL — which MySQL treats as distinct per-row, letting many members
     * share "no email". Phone stays required and remains the login identifier,
     * so a null email never blocks authentication.
     */
    public ?string $email = null;

    public string $phone = '';

    public ?int $membershipTypeId = null;

    public string $termStatus = 'pending';

    /**
     * Structured BS/AD composite value for the term-start date, bound to
     * <x-forms.composite-date> in Livewire-entangled mode. Shape matches the
     * widget's entangled contract: {calendar:'ad'|'bs', date:'Y-m-d'|'',
     * bs:{y,m,d}}. Canonicalized to a plain AD 'Y-m-d' string via
     * DateFieldSubmissionHandler in save() — that canonical string is what
     * actually gets validated and handed to AdminOnboardService. The admin no
     * longer enters a term-end/expiry date at all; AdminOnboardService derives
     * it from this start date via the same RenewalAnchor-backed logic the
     * public applicant path uses (see MembershipTermResolver).
     *
     * @var array{calendar: string, date: string, bs: array{y: int|string, m: int|string, d: int|string}}
     */
    public array $termStart = [
        'calendar' => 'ad',
        'date' => '',
        'bs' => ['y' => '', 'm' => '', 'd' => ''],
    ];

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $documents = [];

    /**
     * Temporary uploaded files for `file` registration fields, keyed by field
     * code. Each value is a single TemporaryUploadedFile, or an array of them
     * when the field's options.multiple is set.
     *
     * @var array<string, mixed>
     */
    public array $fieldFiles = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $requirements = [];

    /**
     * Dynamic registration field values keyed by field code.
     *
     * @var array<string, mixed>
     */
    public array $fieldValues = [];

    /**
     * Active registration field definitions for the selected membership type.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $registrationFields = [];

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $this->termStart['calendar'] = DateFieldCalendarConfig::fromSettings()->defaultCalendar;

        if ($this->membershipTypeId) {
            $this->loadRequirements($this->membershipTypeId);
            $this->loadRegistrationFields($this->membershipTypeId);
        }

        $this->initAddresses();
    }

    public function updatedMembershipTypeId($value): void
    {
        $this->loadRequirements((int) $value);
        $this->loadRegistrationFields((int) $value);
        $this->documents = [];
        $this->fieldFiles = [];
        $this->fieldValues = [];

        // The kinds a type collects change with the type — re-seed so a switch
        // shows the right blocks (initAddresses is idempotent + drops dropped kinds).
        $this->initAddresses();
    }

    /**
     * Fires when a `file` registration field receives a temporary upload.
     * Validates against the field's options.accept (mimes) + options.max_kb
     * (size), persists the bytes via FileUploader into the private
     * `registration_field` collection, and records the resulting files.id as
     * the field value so AdminOnboardService stores it like any other answer.
     */
    public function updatedFieldFiles(mixed $value, ?string $key = null): void
    {
        if ($key === null) {
            return;
        }

        $code = $key;
        $field = collect($this->registrationFields)->firstWhere('code', $code);

        if (! $field || ($field['field_type'] ?? null) !== 'file') {
            return;
        }

        $this->resetErrorBag('fieldFiles.'.$code);

        $options = $field['options'] ?? [];
        $accept = $options['accept'] ?? [];
        $maxKb = (int) ($options['max_kb'] ?? 0);
        $multiple = (bool) ($options['multiple'] ?? false);

        $rules = ['file'];
        if (! empty($accept)) {
            $rules[] = 'mimetypes:'.implode(',', $accept);
        }
        if ($maxKb > 0) {
            $rules[] = 'max:'.$maxKb;
        }

        $incoming = $multiple
            ? array_values((array) ($this->fieldFiles[$code] ?? []))
            : [$this->fieldFiles[$code]];

        $uploader = app(FileUploader::class);
        $storedIds = [];

        foreach ($incoming as $tmpFile) {
            if (! $tmpFile) {
                continue;
            }

            $validator = Validator::make(
                ['file' => $tmpFile],
                ['file' => $rules],
                [],
                ['file' => $this->localizedFieldLabel($field)],
            );

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $this->addError('fieldFiles.'.$code, $message);
                }

                continue;
            }

            $storedIds[] = $uploader->store($tmpFile, 'registration_field', 'private')->id;
        }

        if ($this->getErrorBag()->has('fieldFiles.'.$code)) {
            return;
        }

        if ($multiple) {
            // Accumulate across successive uploads; each batch is cleared from
            // $fieldFiles below so files are never double-stored.
            $existing = array_values((array) ($this->fieldValues[$code] ?? []));
            $this->fieldValues[$code] = array_merge($existing, $storedIds);
        } else {
            $this->fieldValues[$code] = $storedIds[0] ?? null;
        }

        // Clear the transient temp upload now that it's persisted as a files.id.
        unset($this->fieldFiles[$code]);
    }

    /**
     * Remove an uploaded file for a `file` registration field.
     */
    public function removeFieldFile(string $code): void
    {
        unset($this->fieldFiles[$code]);

        $field = collect($this->registrationFields)->firstWhere('code', $code);
        $multiple = (bool) (($field['options']['multiple'] ?? false));

        $this->fieldValues[$code] = $multiple ? [] : null;
    }

    public function save(AdminOnboardService $onboardService, RegistrationFieldService $fieldService, DateFieldSubmissionHandler $dateHandler): void
    {
        // Canonicalize to the bare 10-digit login form before validating, so the
        // unique:users,phone rule catches a "+977 98…" duplicate of a stored
        // "98…" with a friendly field error (AdminOnboardService re-normalizes
        // defensively at the write).
        $this->phone = PhoneNumber::normalize($this->phone);

        // Email is optional here. Collapse a blank/whitespace-only value to a
        // real null BEFORE validating (mirrors the phone normalize above), so
        // the `nullable` rule short-circuits and the value stored is NULL — never
        // an empty string. This is the crux of the empty-string/unique trap:
        // MySQL treats multiple '' as EQUAL in a unique index but multiple NULL
        // as distinct, so a second blank-email member would collide on '' but
        // never on NULL.
        $this->email = filled(trim((string) $this->email)) ? trim((string) $this->email) : null;

        $validated = $this->validate($this->rules(), [], $this->validationAttributes());

        // Shared tenant default calendar — termStart AND the dynamic
        // date-type registration fields below both canonicalize against this
        // same source, so the two surfaces never disagree on which calendar
        // wins when a field/tenant hasn't picked one explicitly.
        $tenantDefaultCalendar = DateFieldCalendarConfig::fromSettings()->defaultCalendar;

        // Term start: canonicalize the BS/AD composite widget value into a
        // plain AD 'Y-m-d' string via the same handler every other date-field
        // surface in the app uses (it also validates BS calendar validity).
        // term_end is NOT admin input anymore — AdminOnboardService derives it
        // from this start date via the same RenewalAnchor-backed logic the
        // public applicant path uses (see MembershipTermResolver).
        $termStartResult = $dateHandler->process(
            'termStart',
            CalendarSystem::ALL,
            $tenantDefaultCalendar,
            $this->termStart
        );

        $termStartDate = null;

        if ($termStartResult['error'] !== null) {
            $this->addError('termStart', $termStartResult['error']);
        } else {
            $termStartDate = $termStartResult['values']['termStart'] ?? null;

            if ($termStartDate === null) {
                $this->addError('termStart', __('validation.required', ['attribute' => $this->validationAttributes()['termStart']]));
            }
        }

        // Address gate — same rules + hierarchy guard the public wizard runs. A
        // no-op for a tenant without the feature.
        $this->validateAddresses();

        // Validate dynamic registration fields. Admin manual-add: acting user is
        // null, so `file`-field answers must reference admin-uploaded (null-owner)
        // files — never an arbitrary applicant's own upload (C1 IDOR fix).
        $validatedFields = $fieldService->validateFieldValues($this->fieldValues, $validated['membershipTypeId'], null);

        // Route dynamic date-type registration fields (e.g. date_of_birth)
        // through the same BS/AD canonicalization every other custom-date-field
        // surface in the app uses — ProfessionalCreate/ProfessionalEdit, and
        // the public registration wizard via RegistrationService::
        // completeProfile(), which this block mirrors exactly (same
        // RegistrationFieldService, same 'options.allowed_calendars' shape on
        // the field definition, same always-required binary field model).
        // validateFieldValues() above runs FIRST (broad structural gate: file
        // ownership, location subkeys, checkbox arrays, required-non-empty)
        // and only THEN do we canonicalize dates — matching
        // RegistrationService's order exactly, not "dates first", because a
        // date-only "required" check here would short-circuit before the
        // other fields' errors ever get collected.
        $activeFieldDefs = $fieldService->activeFieldsForMembershipType($validated['membershipTypeId']);
        $fieldDefsByCode = $activeFieldDefs->keyBy('code')->map(fn (array $f) => (object) [
            'type' => $f['field_type'],
            'required' => ($f['requirement'] ?? null) === 'required',
            'allowed_calendars' => $f['options']['allowed_calendars'] ?? [],
        ]);

        try {
            $validatedFields = $this->processCustomFieldDates($fieldDefsByCode, $validatedFields, $tenantDefaultCalendar);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                // processCustomFieldDates throws under the "custom_fields.<code>"
                // namespace (see ProcessesCustomFieldDates). Remap onto
                // "fields.<code>" — the namespace RegistrationFieldService::
                // validateFieldValues() already uses and that this blade
                // already renders via @error('fields.'.$fieldCode), so an
                // invalid/missing BS-or-AD date surfaces next to the field
                // exactly like any other registration-field error.
                $mapped = str_starts_with($key, 'custom_fields.')
                    ? 'fields.'.substr($key, strlen('custom_fields.'))
                    : $key;

                foreach ($messages as $message) {
                    $this->addError($mapped, $message);
                }
            }
        }

        $documents = $this->collectDocuments();

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $admin = Auth::guard('admin')->user();
        abort_unless($admin, 403);

        $member = $onboardService->onboard(
            [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
            ],
            $validated['membershipTypeId'],
            $validated['termStatus'],
            $termStartDate,
            $documents,
            $admin,
            fieldValues: $validatedFields,
            accountSource: 'admin_manual',
            plainPassword: $validated['password']
        );

        // Persist the collected addresses onto the freshly-created member (derives
        // the choropleth triple + dual-writes the ID-card text). No-op when off.
        $this->saveAddresses($member);

        $this->toastSuccess(__('membership.admin.members.create_success'));

        $this->redirect(route('admin.members.show', $member), navigate: true);
    }

    public function render(RequirementService $requirements, RegistrationFieldService $fieldService): View
    {
        $types = MembershipType::ordered()->get();

        if (! $this->membershipTypeId && $types->isNotEmpty()) {
            $this->membershipTypeId = $types->first()->id;
            $this->loadRequirements($this->membershipTypeId, $requirements);
            $this->loadRegistrationFields($this->membershipTypeId, $fieldService);
            $this->initAddresses();
        }

        return view('livewire.admin.membership.member-create', [
            'membershipTypes' => $types,
            'termStatusOptions' => [
                'pending' => __('membership.status.pending'),
                'active' => __('membership.status.active'),
                'expired' => __('membership.status.expired'),
                'suspended' => __('membership.status.suspended'),
            ],
        ])->layout('layouts.dashboard', [
            'title' => __('membership.admin.members.create_title'),
        ]);
    }

    private function loadRequirements(int $membershipTypeId, ?RequirementService $requirements = null): void
    {
        $service = $requirements ?? app(RequirementService::class);

        $this->requirements = $service
            ->activeRequirementsForMembershipType($membershipTypeId)
            ->map(fn (array $requirement): array => [
                'document_type_id' => $requirement['document_type_id'],
                'name_en' => $requirement['name_en'],
                'name_ne' => $requirement['name_ne'],
                'requirement' => $requirement['requirement'],
            ])
            ->values()
            ->all();
    }

    private function loadRegistrationFields(int $membershipTypeId, ?RegistrationFieldService $fieldService = null): void
    {
        $service = $fieldService ?? app(RegistrationFieldService::class);

        $this->registrationFields = $service
            ->activeFieldsForMembershipType($membershipTypeId)
            ->all();

        // Same tenant default used everywhere else on this form (termStart,
        // save()'s date canonicalization) — the composite-date widget's Alpine
        // init() only self-heals a missing/empty value, so seeding the
        // correct structured shape here avoids relying on that fallback.
        $calendarConfig = DateFieldCalendarConfig::fromSettings();

        foreach ($this->registrationFields as $field) {
            if (isset($this->fieldValues[$field['code']])) {
                continue;
            }

            $this->fieldValues[$field['code']] = match ($field['field_type']) {
                'checkbox' => [],
                'file' => ($field['options']['multiple'] ?? false) ? [] : null,
                'location' => ['province_id' => null, 'district_id' => null, 'local_level_id' => null],
                // Structured {calendar,date,bs} shape the <x-forms.composite-date>
                // Livewire widget entangles — mirrors RegistrationWizard::selectType()'s
                // seeding for the exact same 'date' field type.
                'date' => [
                    'calendar' => $calendarConfig->defaultCalendar,
                    'date' => '',
                    'bs' => ['y' => '', 'm' => '', 'd' => ''],
                ],
                default => '',
            };
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Email is OPTIONAL for admin-created members. `nullable` short-
            // circuits the remaining rules when save() has normalized a blank
            // value to null, so a member with no email passes and never touches
            // the unique index (two null-email members therefore never collide).
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'max:45', Rule::unique('users', 'phone')],
            'membershipTypeId' => [
                'required',
                'integer',
                Rule::exists('membership_types', 'id'),
            ],
            'termStatus' => ['required', Rule::in(['pending', 'active', 'expired', 'suspended'])],
            // Structural check only — $termStart holds the composite widget's
            // {calendar,date,bs} shape. The substantive "required + valid
            // date" gate runs in save() via DateFieldSubmissionHandler, which
            // is the authoritative validator for date format/calendar
            // validity (same convention as every other composite-date field
            // in the app — see ProfessionalFieldValidator::rulesForDefinition).
            'termStart' => ['required', 'array'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationAttributes(): array
    {
        return [
            'name' => __('membership.admin.members.name_label'),
            'email' => __('membership.admin.members.email_label'),
            'phone' => __('membership.admin.members.phone_label'),
            'membershipTypeId' => __('membership.admin.members.form.membership_type'),
            'termStatus' => __('membership.admin.members.form.term_status'),
            'termStart' => __('membership.admin.members.form.term_start'),
            'password' => __('membership.admin.members.form.password'),
            'password_confirmation' => __('membership.admin.members.form.password_confirmation'),
        ];
    }

    /**
     * @return array<int, TemporaryUploadedFile>
     */
    private function collectDocuments(): array
    {
        $documents = [];

        foreach ($this->requirements as $requirement) {
            $documentTypeId = $requirement['document_type_id'];
            $file = $this->documents[$documentTypeId] ?? null;

            if ($requirement['requirement'] === 'required' && ! $file) {
                $this->addError('documents.'.$documentTypeId, __('membership.admin.members.create_document_required'));

                continue;
            }

            if ($file) {
                $this->validate([
                    'documents.'.$documentTypeId => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                ], [], [
                    'documents.'.$documentTypeId => $this->localizedRequirementName($requirement),
                ]);

                $documents[$documentTypeId] = $file;
            }
        }

        return $documents;
    }

    /**
     * Locale-aware label for a dynamic registration field, mirroring the
     * public registration wizard's `$locale === 'ne' ? (label_ne ?: label_en)
     * : label_en` convention (see registration-wizard.blade.php) so admin
     * validation messages and the create form itself agree with every other
     * bilingual field-answer surface in the app.
     *
     * @param  array<string, mixed>  $field
     */
    private function localizedFieldLabel(array $field): string
    {
        return app()->getLocale() === 'ne'
            ? ((string) ($field['label_ne'] ?? '') ?: $field['label_en'])
            : $field['label_en'];
    }

    /**
     * Locale-aware label for a document requirement (name_en/name_ne), same
     * fallback convention as localizedFieldLabel().
     *
     * @param  array<string, mixed>  $requirement
     */
    private function localizedRequirementName(array $requirement): string
    {
        return app()->getLocale() === 'ne'
            ? ((string) ($requirement['name_ne'] ?? '') ?: $requirement['name_en'])
            : $requirement['name_en'];
    }
}
