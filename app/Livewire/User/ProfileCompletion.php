<?php

namespace App\Livewire\User;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithAddressCapture;
use App\Models\MembershipType;
use App\Services\Auth\OtpService;
use App\Services\Documents\RequirementService;
use App\Services\Membership\RegistrationService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ProfileCompletion extends Component
{
    use InteractsWithToasts;
    use WithAddressCapture;
    use WithFileUploads;

    public int $currentStep = 1;

    public ?int $membershipTypeId = null;

    public array $membershipTypes = [];

    public array $fields = [];

    public array $fieldValues = [];

    public ?string $phone = null;

    public bool $phoneVerified = false;

    public ?string $otpCode = null;

    public array $documentRequirements = [];

    /** @var array<int, TemporaryUploadedFile|null> */
    public array $documentFiles = [];

    public array $uploadedDocuments = [];

    public bool $acceptTerms = false;

    // Settings
    public bool $phoneRequired = false;

    public bool $phoneVerificationRequired = false;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user->profile_completed_at) {
            $this->redirect(route('dashboard'));

            return;
        }

        $this->phone = $user->phone;
        $this->phoneVerified = ! is_null($user->phone_verified_at);
        $this->phoneRequired = Settings::getBool('registration.phone_required', true);
        $this->phoneVerificationRequired = Settings::getBool('registration.phone_verification_required', false);

        $this->membershipTypes = MembershipType::query()
            ->where('is_active', true)
            ->ordered()
            ->get()
            ->map(fn ($t) => ['id' => $t->id, 'name_en' => $t->name_en, 'name_ne' => $t->name_ne])
            ->all();
    }

    public function selectMembershipType(): void
    {
        $this->validate(['membershipTypeId' => ['required', 'integer', 'exists:membership_types,id']]);

        $this->loadFieldsForType($this->membershipTypeId);
        $this->loadDocumentRequirements($this->membershipTypeId);
        $this->initAddresses(Auth::user());
        $this->currentStep = 2;
    }

    public function saveFields(): void
    {
        // Dynamic validation happens in the service on submit; the address block is
        // Livewire-native, so it is validated here (errors surface next to it).
        $this->validateAddresses();

        $this->currentStep = 3;
    }

    public function sendPhoneOtp(OtpService $otpService): void
    {
        $this->validate(['phone' => ['required', 'string', 'max:25']]);

        // Store the bare 10-digit login form so OtpService::assertTenDigits (SMS
        // delivery) accepts it and the number matches at login later.
        $this->phone = PhoneNumber::normalizeNullable($this->phone);

        $user = Auth::user();
        $user->update(['phone' => $this->phone]);

        try {
            $result = $otpService->send($user, 'phone_verify');
            $this->toastSuccess(__('OTP sent to your phone.'));
        } catch (\Exception $e) {
            $this->toastError($e->getMessage());
        }
    }

    public function verifyPhoneOtp(OtpService $otpService): void
    {
        $this->validate(['otpCode' => ['required', 'string', 'size:6']]);

        $user = Auth::user();

        try {
            $otpService->verify($user, $this->otpCode, 'phone_verify');
            // phone_verified_at is not mass-assignable (verification state) —
            // set it via forceFill only after the OTP is proven above.
            $user->forceFill(['phone_verified_at' => now()])->save();
            $this->phoneVerified = true;
            $this->otpCode = null;
            $this->toastSuccess(__('Phone number verified.'));
        } catch (\Exception $e) {
            $this->addError('otpCode', $e->getMessage());
        }
    }

    public function skipPhone(): void
    {
        if (! $this->phoneRequired) {
            $this->currentStep = 4;
        }
    }

    public function savePhone(): void
    {
        if ($this->phoneRequired) {
            $this->validate(['phone' => ['required', 'string', 'max:25']]);
        }

        if ($this->phoneVerificationRequired && ! $this->phoneVerified) {
            $this->addError('phone', __('Please verify your phone number first.'));

            return;
        }

        $this->currentStep = 4;
    }

    public function uploadDocuments(): void
    {
        $this->currentStep = 5;
    }

    public function submit(RegistrationService $registrationService): void
    {
        $this->validate(['acceptTerms' => ['accepted']]);

        $user = Auth::user();

        // Prepare uploaded documents
        $documentData = $this->prepareDocumentData();

        // Authoritative address gate before any write, so a crafted submit that
        // skipped saveFields cannot slip a blank/invalid required address through.
        $this->validateAddresses();

        try {
            $request = $registrationService->completeProfile(
                user: $user,
                membershipTypeId: $this->membershipTypeId,
                fieldValues: $this->fieldValues,
                documentData: $documentData,
                acceptTerms: $this->acceptTerms,
                phone: $this->phone,
            );

            $this->saveAddresses($request);

            $this->redirect(route('dashboard'));
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }
        }
    }

    public function goToStep(int $step): void
    {
        if ($step < $this->currentStep && $step >= 1) {
            $this->currentStep = $step;
        }
    }

    public function render(): View
    {
        return view('livewire.user.profile-completion')->layout('layouts.public', [
            'title' => __('profile_completion.title'),
        ]);
    }

    private function loadFieldsForType(int $membershipTypeId): void
    {
        $service = app(RegistrationFieldService::class);
        $this->fields = $service->activeFieldsForMembershipType($membershipTypeId)->all();

        foreach ($this->fields as $field) {
            if (isset($this->fieldValues[$field['code']])) {
                continue;
            }

            $this->fieldValues[$field['code']] = match ($field['field_type']) {
                'checkbox' => [],
                'location' => ['province_id' => null, 'district_id' => null, 'local_level_id' => null],
                default => '',
            };
        }
    }

    private function loadDocumentRequirements(int $membershipTypeId): void
    {
        $service = app(RequirementService::class);
        $this->documentRequirements = $service->activeRequirementsForMembershipType($membershipTypeId)->all();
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
}
