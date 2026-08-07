<?php

namespace App\Livewire\Public;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithAddressCapture;
use App\Models\File;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Services\Documents\RequirementService;
use App\Services\Membership\PaymentRequirementResolver;
use App\Services\Membership\RegistrationService;
use App\Services\Payments\EsewaGatewayService;
use App\Services\Payments\InvoiceService;
use App\Services\Payments\ManualSlipService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Media\FileUploader;
use App\Support\Phone\PhoneNumber;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class RegistrationWizard extends Component
{
    use InteractsWithToasts;
    use WithAddressCapture;
    use WithFileUploads;

    public int $currentStep = 1;

    public ?int $membershipTypeId = null;

    public array $membershipTypes = [];

    public array $fields = [];

    public array $fieldValues = [];

    public array $documentRequirements = [];

    /** @var array<int, TemporaryUploadedFile|null> */
    public array $documentFiles = [];

    /**
     * Temporary uploaded file(s) for `file` registration fields, keyed by field
     * code. Each upload is validated against the field's options.accept /
     * options.max_kb, stored via FileUploader, and the resulting files.id is
     * written into $fieldValues[$code] (single int or array of ids when the
     * field allows multiple). This holds only the in-flight TemporaryUploadedFile
     * — the persisted answer lives in $fieldValues, like every other field.
     *
     * @var array<string, TemporaryUploadedFile|null>
     */
    public array $fieldFiles = [];

    public array $documentData = [];

    public bool $acceptTerms = false;

    #[Locked]
    public ?int $membershipRequestId = null;

    public ?string $name = null;

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $password = null;

    // --- Payment step (step 6) -------------------------------------------------

    /** Invoice issued for a paid type at submit; held directly (NOT via ApplicantInvoicePaymentService). */
    #[Locked]
    public ?int $invoiceId = null;

    /** Whether the selected type required payment (drives step-6 rendering). */
    public bool $paymentRequired = false;

    /** Fee shown on the payment step, in NPR. */
    public float $paymentAmount = 0.0;

    /** @var array<int, PaymentMethod> Active methods (with accounts) for the payment step. */
    public array $paymentMethods = [];

    public ?int $selectedPaymentMethodId = null;

    /** Uploaded bank-slip file for the manual-slip branch. */
    public mixed $paymentSlip = null;

    /** eSewa auto-submit form payload (set by payWithEsewa, consumed by the hidden form in the view). */
    public ?string $esewaFormUrl = null;

    /** @var array<string, string> */
    public array $esewaFormParams = [];

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect(route('dashboard'));

            return;
        }

        $this->membershipTypes = MembershipType::query()
            ->where('is_active', true)
            ->ordered()
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'name_en' => $t->name_en,
                'name_ne' => $t->name_ne,
                'default_renewal_charge' => (float) $t->default_renewal_charge,
                'period_months' => $t->period_months,
            ])
            ->all();
    }

    public function selectType(): void
    {
        $this->validate(['membershipTypeId' => ['required', 'integer', 'exists:membership_types,id']]);

        $this->fields = app(RegistrationFieldService::class)
            ->activeFieldsForMembershipType($this->membershipTypeId)->all();

        $calConfig = DateFieldCalendarConfig::fromSettings();

        foreach ($this->fields as $field) {
            if (! isset($this->fieldValues[$field['code']])) {
                $this->fieldValues[$field['code']] = match ($field['field_type']) {
                    'checkbox' => [],
                    'location' => ['province_id' => null, 'district_id' => null, 'local_level_id' => null],
                    'date' => [
                        'calendar' => $calConfig->defaultCalendar,
                        'date' => '',
                        'bs' => ['y' => '', 'm' => '', 'd' => ''],
                    ],
                    // A file field starts empty: [] when it accepts several files,
                    // null for a single upload. The actual answer is a files.id
                    // (or array of ids), set by updatedFieldFiles() after upload.
                    'file' => (($field['options']['multiple'] ?? false) ? [] : null),
                    default => '',
                };
            }
        }

        $this->documentRequirements = app(RequirementService::class)
            ->activeRequirementsForMembershipType($this->membershipTypeId)->all();

        // Seed the address block for the kinds this membership type collects. `[]`
        // for every tenant that has not enabled the feature — the details step then
        // renders exactly as it does today. Additive: the address section sits
        // ALONGSIDE the dynamic fields, it does not replace them.
        $this->initAddresses();

        $this->currentStep = 2;
    }

    /** Validation rules for the account step (reused by inline + on-Continue validation). */
    private function accountRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            // Phone carries a UNIQUE index on users; gate it here so a duplicate is
            // caught at the account step with a friendly error (and no orphan user
            // is ever created at submit). The service layer re-checks defensively.
            'phone' => ['required', 'string', 'max:25', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }

    /** Friendly, specific copy + attribute names shared by inline + on-Continue validation. */
    private function accountValidationMessages(): array
    {
        return [
            'email.unique' => __('registration.validation.email_taken'),
            'email.email' => __('registration.validation.email_invalid'),
            'phone.unique' => __('registration.validation.phone_taken'),
            'password.min' => __('registration.validation.password_min'),
        ];
    }

    private function accountAttributes(): array
    {
        $locale = app()->getLocale();

        return [
            'name' => $locale === 'ne' ? __('registration.labels.full_name_ne') : __('registration.labels.full_name_en'),
            'email' => $locale === 'ne' ? __('registration.labels.email_ne') : __('registration.labels.email_en'),
            'phone' => $locale === 'ne' ? __('registration.labels.phone_ne') : __('registration.labels.phone_en'),
            'password' => $locale === 'ne' ? __('registration.labels.password_ne') : __('registration.labels.password_en'),
        ];
    }

    /**
     * Inline, on-blur validation for the account step. Validates only the field
     * the user just left so errors appear/clear field-by-field as they type —
     * without firing premature errors on fields they haven't reached. The full
     * on-Continue validation in saveAccount() still runs and is authoritative
     * (it resets the error bag), so this never weakens or duplicates the gate.
     */
    public function updated(string $property): void
    {
        // Only the account step uses live, per-field validation.
        if ($this->currentStep !== 2) {
            return;
        }

        $accountProps = ['name', 'email', 'phone', 'password'];
        if (! in_array($property, $accountProps, true)) {
            return;
        }

        try {
            $this->validateOnly($property, $this->accountRules(), $this->accountValidationMessages(), $this->accountAttributes());
        } catch (ValidationException $e) {
            // validateOnly already populated the error bag for this field; swallow
            // so blur doesn't throw. Continue is still gated by saveAccount().
        }
    }

    public function saveAccount(): void
    {
        // Canonicalize to the bare 10-digit login form before the authoritative
        // account-step validation, so unique:users,phone measures "+977 98…"
        // against a stored "98…". completeProfile() re-normalizes at the write.
        // Null-safe: a blank phone stays null and is caught by the required rule.
        $this->phone = PhoneNumber::normalizeNullable($this->phone);

        try {
            $this->validate(
                $this->accountRules(),
                $this->accountValidationMessages(),
                $this->accountAttributes(),
            );
        } catch (ValidationException $e) {
            $this->focusFirstError($e);

            throw $e;
        }

        $this->currentStep = $this->firstFieldStepOrSkip();
    }

    /**
     * Dispatch the first invalid field key to the browser so a tiny JS listener
     * can scroll it into view and focus it — keeps a failed Continue/Submit from
     * silently leaving the user staring at an unchanged form.
     */
    private function focusFirstError(ValidationException $e): void
    {
        $first = array_key_first($e->errors());

        if ($first !== null) {
            $this->dispatch('wizard-validation-failed', field: $first);
        }
    }

    public function saveFields(): void
    {
        // Dynamic field validation runs in RegistrationFieldService at submit; the
        // address block, being a Livewire-native cascade, is validated HERE so its
        // errors surface next to the fields the member is looking at rather than on
        // the far-off payment step. A blank REQUIRED address keeps them on step 3.
        try {
            $this->validateAddresses();
        } catch (ValidationException $e) {
            $this->focusFirstError($e);

            throw $e;
        }

        $this->currentStep = ! empty($this->documentRequirements) ? 4 : 5;
    }

    /**
     * Livewire hook fired the moment a `file` registration field receives an
     * upload (wire:model="fieldFiles.<code>"). We validate the temporary file
     * against the field's options.accept (MIME types) and options.max_kb (size),
     * persist it via FileUploader to the `registration_field` collection on the
     * private disk, and set $fieldValues[$code] to the resulting files.id — a
     * single int, or an appended id when the field allows multiple. The
     * temporary holder is then cleared so the next upload starts clean and the
     * component never re-serializes a TemporaryUploadedFile across requests.
     *
     * On validation failure the bytes are discarded, the field value is left
     * untouched (so a bad upload can't masquerade as an answer), and an error is
     * surfaced under fieldFiles.<code> for the blade to render.
     */
    public function updatedFieldFiles(mixed $value, string $key): void
    {
        // $key is the field code (Livewire passes the array key after the dot).
        $code = $key;
        $file = $this->fieldFiles[$code] ?? null;

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $field = $this->fieldDefByCode($code);

        if ($field === null || ($field['field_type'] ?? null) !== 'file') {
            // Unknown / non-file field — drop the stray upload, never store it.
            $this->fieldFiles[$code] = null;

            return;
        }

        $options = $field['options'] ?? [];
        $accept = array_values(array_filter((array) ($options['accept'] ?? [])));
        $maxKb = (int) ($options['max_kb'] ?? 0);

        $rules = ['file'];
        if (! empty($accept)) {
            $rules[] = 'mimetypes:'.implode(',', $accept);
        }
        if ($maxKb > 0) {
            $rules[] = 'max:'.$maxKb;
        }

        try {
            $this->validateOnly('fieldFiles.'.$code, ['fieldFiles.'.$code => $rules]);
        } catch (ValidationException $e) {
            // Discard the rejected bytes and leave the existing answer untouched.
            $this->fieldFiles[$code] = null;

            throw $e;
        }

        $stored = app(FileUploader::class)->store($file, 'registration_field', 'private');

        $multiple = (bool) ($options['multiple'] ?? false);

        if ($multiple) {
            $existing = is_array($this->fieldValues[$code] ?? null) ? $this->fieldValues[$code] : [];
            $existing[] = $stored->id;
            $this->fieldValues[$code] = array_values($existing);
        } else {
            $this->fieldValues[$code] = $stored->id;
        }

        // Clear the transient holder: the persisted answer now lives in
        // $fieldValues, and we never want a TemporaryUploadedFile to survive the
        // round-trip (it would re-upload / re-validate on the next request).
        $this->fieldFiles[$code] = null;
    }

    /**
     * Remove a previously-uploaded file from a `file` field's answer. For a
     * single-upload field this resets the value to null; for a multiple field it
     * drops the given files.id from the array. The persisted `files` row is left
     * in place (it is harmless orphan metadata if the registration is abandoned;
     * a request that never completes is cleaned up separately) — what matters is
     * that the field's ANSWER no longer references it, so it won't be saved.
     */
    public function removeFieldFile(string $code, int $fileId): void
    {
        $field = $this->fieldDefByCode($code);

        if ($field === null || ($field['field_type'] ?? null) !== 'file') {
            return;
        }

        $multiple = (bool) ($field['options']['multiple'] ?? false);
        $current = $this->fieldValues[$code] ?? null;

        if ($multiple) {
            $remaining = collect(is_array($current) ? $current : [])
                ->reject(fn ($id) => (int) $id === $fileId)
                ->values()
                ->all();
            $this->fieldValues[$code] = $remaining;
        } elseif ((int) $current === $fileId) {
            $this->fieldValues[$code] = null;
        }
    }

    /**
     * Resolve the active field definition (the array shape returned by
     * RegistrationFieldService::activeFieldsForMembershipType) for a code.
     *
     * @return array<string, mixed>|null
     */
    private function fieldDefByCode(string $code): ?array
    {
        foreach ($this->fields as $field) {
            if (($field['code'] ?? null) === $code) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Stamp owner_user_id on the registration-field files this anonymous wizard
     * session uploaded, once the account exists. Only currently-unowned (null)
     * files in the `registration_field` collection are claimed — a tampered
     * fieldValues pointing at another user's already-owned file is NOT reassigned
     * (its owner stays put), so the downstream ownership check still rejects it.
     */
    private function claimAnonymousFieldFiles(int $userId): void
    {
        $fileIds = [];

        foreach ($this->fields as $field) {
            if (($field['field_type'] ?? null) !== 'file') {
                continue;
            }

            $value = $this->fieldValues[$field['code']] ?? null;

            foreach (is_array($value) ? $value : [$value] as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $fileIds[] = $id;
                }
            }
        }

        if ($fileIds === []) {
            return;
        }

        File::query()
            ->whereIn('id', array_unique($fileIds))
            ->where('collection', 'registration_field')
            ->whereNull('owner_user_id')
            ->update(['owner_user_id' => $userId]);
    }

    public function saveDocuments(): void
    {
        if (! empty($this->documentFiles)) {
            try {
                $this->validate([
                    'documentFiles.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
                ]);
            } catch (ValidationException $e) {
                $this->focusFirstError($e);

                throw $e;
            }
        }

        $this->documentData = $this->prepareDocumentData();
        $this->currentStep = 5;
    }

    public function submit(RegistrationService $registrationService): mixed
    {
        // Re-entry guard: once the request exists (e.g. user back-navigated from
        // the payment step to review), do not create a second User/request — just
        // return to the appropriate terminal step.
        if ($this->membershipRequestId) {
            $this->currentStep = $this->paymentRequired ? 6 : 5;

            return null;
        }

        try {
            $this->validate(['acceptTerms' => ['accepted']]);

            // Authoritative address gate, re-run at submit so a crafted request that
            // skipped saveFields cannot slip a blank/invalid required address past —
            // and, critically, BEFORE createAccount, so a rejected address never
            // leaves an orphan User behind.
            $this->validateAddresses();
        } catch (ValidationException $e) {
            $this->focusFirstError($e);

            throw $e;
        }

        try {
            $user = $registrationService->createAccount($this->name, $this->email, $this->password);
            Auth::login($user);

            // Public-wizard `file` answers are uploaded ANONYMOUSLY (the account
            // doesn't exist until this submit), so the files have no owner yet.
            // Stamp ownership now for the files THIS wizard session uploaded —
            // restricted to currently-unowned (null) files, so a tampered
            // fieldValues that points at someone else's already-owned file can't
            // be hijacked here (it stays foreign and is rejected by the
            // ownership check inside completeProfile). C1 IDOR fix.
            $this->claimAnonymousFieldFiles($user->id);

            $request = $registrationService->completeProfile(
                user: $user,
                membershipTypeId: $this->membershipTypeId,
                fieldValues: $this->fieldValues,
                documentData: $this->documentData,
                acceptTerms: $this->acceptTerms,
                phone: $this->phone,
            );

            $this->membershipRequestId = $request->id;

            // Persist the collected addresses onto the request. AddressService owns
            // the ID-card dual-write (§5) and the choropleth FK derivation (§6);
            // saveAddresses is a no-op for a tenant without the feature.
            $this->saveAddresses($request);

            // Paid types: issue an invoice for the renewal charge and branch to the
            // payment step. The request STAYS pending_review — payment is recorded
            // but does NOT auto-approve; an admin must still approve before
            // onboarding activates membership (see Task 9 lifecycle decision).
            $type = MembershipType::findOrFail($this->membershipTypeId);

            if (app(PaymentRequirementResolver::class)->isRequired($type)) {
                $method = $this->defaultPaymentMethod();

                if ($method) {
                    $invoice = app(InvoiceService::class)->issueForRequest(
                        membershipRequest: $request,
                        paymentMethod: $method,
                        // Brand-new member: the registration fee REPLACES the first
                        // renewal fee (renewals keep charging default_renewal_charge).
                        amountNpr: $type->registrationFee(),
                    );

                    $this->invoiceId = $invoice->id;
                    $this->paymentRequired = true;
                    $this->paymentAmount = $type->registrationFee();
                    $this->loadPaymentMethods();
                    $this->autoSelectSlipAccount();
                    $this->currentStep = 6;

                    // CRITICAL (419 fix): Auth::login() above rotated the session
                    // (SessionGuard::updateSession → migrate(true)). The browser is
                    // still holding the pre-login CSRF token/session in <meta> +
                    // Livewire's config, so the very next step-6 request (the slip
                    // upload's _startUpload / upload-file POST, or payWithSlip /
                    // payWithEsewa) can travel with a stale token and 419 — which
                    // Livewire turns into a full page reload of /register, a
                    // guest-only route that then bounces the now-authenticated user
                    // to /dashboard with the slip never saved. Tell the browser to
                    // pull a fresh token from /session/csrf and patch it into both
                    // the <meta> tag and window.livewireScriptConfig.csrf BEFORE the
                    // user can act on the payment step, so every step-6 request
                    // carries a token valid for the post-login session.
                    $this->dispatch('registration-authenticated');

                    return null;
                }
            }

            return $this->redirect(route('register.submitted'));
        } catch (ValidationException $e) {
            $firstKey = null;
            foreach ($e->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    // Map dynamic-field errors (keyed by code) back onto fieldValues.* and documentFiles.*
                    $mapped = $this->mapErrorKey($key);
                    $firstKey ??= $mapped;
                    $this->addError($mapped, $message);
                }
            }

            if ($firstKey !== null) {
                $this->dispatch('wizard-validation-failed', field: $firstKey);
            }

            return null;
        }
    }

    private function mapErrorKey(string $key): string
    {
        if (str_starts_with($key, 'documents.')) {
            return 'documentFiles.'.substr($key, strlen('documents.'));
        }

        // Date validation errors from ProcessesCustomFieldDates use the
        // "custom_fields.<code>" namespace; remap to "fieldValues.<code>".
        if (str_starts_with($key, 'custom_fields.')) {
            return 'fieldValues.'.substr($key, strlen('custom_fields.'));
        }

        // Known account keys pass through; everything else is a dynamic field code.
        if (in_array($key, ['email', 'name', 'phone', 'password', 'acceptTerms', 'accept_terms'], true)) {
            return $key === 'accept_terms' ? 'acceptTerms' : $key;
        }

        return 'fieldValues.'.$key;
    }

    /**
     * @return array<int, array{path:string, original_name:string|null, mime_type:string|null, size:int|null}>
     */
    private function prepareDocumentData(): array
    {
        $prepared = [];
        $sessionId = session()->getId();

        foreach ($this->documentFiles as $documentTypeId => $file) {
            if (! $file) {
                continue;
            }

            $tmpDir = "registrations/tmp/{$sessionId}/doc_{$documentTypeId}";
            $filename = Str::uuid().'.'.$file->getClientOriginalExtension();

            Storage::disk('private')->makeDirectory($tmpDir);
            $path = Storage::disk('private')->putFileAs($tmpDir, $file, $filename);

            $prepared[$documentTypeId] = [
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }

        return $prepared;
    }

    /**
     * Manual bank-slip payment. Uploads the slip and submits it for admin review.
     * The Payment lands pending_review; membership activation still requires
     * admin approval.
     *
     * The slip is OPTIONAL ("pay later / pay in person"): the membership request
     * was already created (pending_review, payment_status pending) at submit(),
     * before this step. So a user who has no slip to upload yet can finish here
     * without one — we simply land them on the confirmation page and the request
     * stays awaiting payment for an admin to reconcile in person. When a slip IS
     * provided we validate + record a pending Payment exactly as before.
     */
    public function payWithSlip(ManualSlipService $manualSlipService): mixed
    {
        if (! $this->invoiceId) {
            return null;
        }

        // No slip attached → "pay later". The request already exists awaiting
        // payment; just finish on the confirmation page without creating a
        // Payment row.
        if (! $this->paymentSlip) {
            return $this->redirect(route('register.submitted'));
        }

        $this->validate([
            'paymentSlip' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $invoice = Invoice::where('id', $this->invoiceId)
            ->where('membership_request_id', $this->membershipRequestId)
            ->firstOrFail();
        $account = $this->resolveSelectedAccount($invoice);

        try {
            $manualSlipService->submitSlip(
                invoice: $invoice,
                file: $this->paymentSlip,
                userId: (int) Auth::id(),
                account: $account,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('paymentSlip', $message);
                }
            }

            return null;
        }

        return $this->redirect(route('register.submitted'));
    }

    /**
     * eSewa online payment. Builds the ePay V2 form payload, records a pending
     * Payment keyed by the transaction_uuid, and dispatches a browser event so
     * the hidden form in the view auto-POSTs to eSewa. eSewa redirects back to
     * the public verify route with `?return=web`, which lands the browser on the
     * registration-confirmation page.
     */
    public function payWithEsewa(EsewaGatewayService $esewaService): mixed
    {
        if (! $this->invoiceId) {
            return null;
        }

        $esewaMethod = PaymentMethod::query()
            ->where('driver', PaymentMethod::DRIVER_ESEWA)
            ->where('is_active', true)
            ->first();

        if (! $esewaMethod) {
            $this->addError('payment', __('registration.payment.esewa_unavailable'));

            return null;
        }

        $invoice = Invoice::where('id', $this->invoiceId)
            ->where('membership_request_id', $this->membershipRequestId)
            ->firstOrFail();

        $baseUrl = rtrim((string) config('app.url'), '/');
        // Web return: eSewa verify lands a browser on the confirmation page
        // (mobile WebView omits return=web and gets the HTML result page).
        $successUrl = "{$baseUrl}/api/v1/payments/esewa/verify?type=success&return=web";
        $failureUrl = "{$baseUrl}/api/v1/payments/esewa/verify?type=failure&return=web";

        $form = $esewaService->initiatePayment($invoice, $esewaMethod, $successUrl, $failureUrl);

        $invoice->payments()->create([
            'payment_method_id' => $esewaMethod->id,
            'method' => Payment::METHOD_GATEWAY_CARD,
            'source' => Payment::SOURCE_GATEWAY,
            'amount_npr' => $invoice->amount_npr,
            'status' => Payment::STATUS_PENDING_REVIEW,
            'review_channel' => 'esewa',
            'txn_ref' => $form['form_params']['transaction_uuid'],
            'submitted_by' => (int) Auth::id(),
            'submitted_at' => now(),
        ]);

        $this->esewaFormUrl = $form['form_url'];
        $this->esewaFormParams = $form['form_params'];

        $this->dispatch('esewa-redirect');

        return null;
    }

    /** Default active payment method to attach to the issued invoice. */
    private function defaultPaymentMethod(): ?PaymentMethod
    {
        return PaymentMethod::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->first();
    }

    private function loadPaymentMethods(): void
    {
        $this->paymentMethods = PaymentMethod::query()
            ->where('is_active', true)
            ->with('paymentAccounts')
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->get()
            ->all();
    }

    /**
     * When the manual-slip method has exactly ONE active account, pre-select it
     * so a single-account tenant never has to tap the radio (and never trips the
     * "account unavailable" guard for simply not choosing). With multiple
     * accounts the user picks; with none, slip upload proceeds without an account.
     */
    private function autoSelectSlipAccount(): void
    {
        if ($this->selectedPaymentMethodId) {
            return;
        }

        $accounts = $this->activeSlipAccounts();

        if ($accounts->count() === 1) {
            $this->selectedPaymentMethodId = (int) $accounts->first()->id;
        }
    }

    /**
     * Active payment accounts belonging to active manual-slip methods. These are
     * the only accounts a bank-slip payment may legitimately reference.
     *
     * @return Collection<int, PaymentMethodAccount>
     */
    private function activeSlipAccounts(): Collection
    {
        return collect($this->paymentMethods)
            ->filter(fn ($m) => $m->driver === PaymentMethod::DRIVER_MANUAL_SLIP && $m->is_active)
            ->flatMap(fn ($m) => $m->paymentAccounts)
            ->filter(fn ($a) => (bool) $a->is_active)
            ->values();
    }

    /**
     * Resolve the account a bank slip is being paid into. The account is optional
     * metadata on the Payment (the invoice's own payment_method_id drives the
     * record), so we only validate when one is actually selected — and validate
     * that it is an ACTIVE account on an ACTIVE manual-slip method, NOT that it
     * equals the invoice's default method. (The invoice may have been issued with
     * a different default method, e.g. eSewa, while the user pays by slip — that
     * is legitimate and must not throw.) A normal user therefore never hits a
     * spurious error: no selection → null; valid selection → the account;
     * inactive/foreign selection → rejected.
     */
    private function resolveSelectedAccount(Invoice $invoice): ?PaymentMethodAccount
    {
        if (! $this->selectedPaymentMethodId) {
            return null;
        }

        $account = $this->activeSlipAccounts()
            ->firstWhere('id', $this->selectedPaymentMethodId);

        // Fall back to a fresh, scoped lookup in case the in-memory method list
        // is stale (e.g. a back/forward navigation re-hydrated the component).
        if (! $account) {
            $account = PaymentMethodAccount::query()
                ->where('is_active', true)
                ->whereHas('paymentMethod', fn ($q) => $q
                    ->where('is_active', true)
                    ->where('driver', PaymentMethod::DRIVER_MANUAL_SLIP))
                ->find($this->selectedPaymentMethodId);
        }

        if (! $account) {
            throw ValidationException::withMessages([
                'paymentSlip' => __('registration.payment.account_unavailable'),
            ]);
        }

        return $account;
    }

    public function goToStep(int $step): void
    {
        if ($step >= 1 && $step < $this->currentStep) {
            $this->currentStep = $step;
        }
    }

    /**
     * Move back one visible step, skipping empty Details/Documents steps so
     * Back-navigation mirrors the forward skip logic.
     */
    public function previousStep(): void
    {
        $this->currentStep = $this->priorVisibleStep($this->currentStep);
    }

    private function priorVisibleStep(int $from): int
    {
        $step = $from - 1;

        // Documents step (4) is hidden when there are no requirements.
        if ($step === 4 && empty($this->documentRequirements)) {
            $step = 3;
        }

        // Details step (3) is hidden when there are neither dynamic fields NOR an
        // address block to collect.
        if ($step === 3 && ! $this->hasDetailsStep()) {
            $step = 2;
        }

        return max(1, $step);
    }

    private function firstFieldStepOrSkip(): int
    {
        return $this->hasDetailsStep() ? 3 : (! empty($this->documentRequirements) ? 4 : 5);
    }

    /**
     * The details step (3) exists when the tenant has dynamic registration fields
     * OR an address block for this membership type. Address capture must not make
     * the step appear for a tenant that never enabled it: addressKinds() is `[]`
     * for all 27 others, so this reduces to the exact old `! empty($fields)` test.
     */
    private function hasDetailsStep(): bool
    {
        return ! empty($this->fields) || ! empty($this->addressKinds());
    }

    public function render(): View
    {
        return view('livewire.public.registration-wizard', [
            'calendarConfig' => DateFieldCalendarConfig::fromSettings(),
        ])->layout('layouts.public', ['title' => __('registration.heading')]);
    }
}
