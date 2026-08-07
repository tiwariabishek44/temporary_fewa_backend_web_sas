<?php

namespace App\Services\Professionals;

use App\Livewire\Concerns\ProcessesCustomFieldDates;
use App\Models\District;
use App\Models\File;
use App\Models\LocalLevel;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\User;
use App\Support\Forms\DateFieldCalendarConfig;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfessionalRegistrationService
{
    use ProcessesCustomFieldDates;

    public function __construct(private ProfessionalFieldValidator $fieldValidator) {}

    /** @param array<string, mixed> $payload */
    public function apply(User $user, array $payload): Professional
    {
        if (Professional::query()->where('user_id', $user->id)->exists()) {
            throw new DomainException('User already has a professional record');
        }

        $category = ProfessionalCategory::query()->findOrFail($payload['professional_category_id'] ?? null);
        $data = $this->validatePayload($category, $payload);
        $data = $this->processDateFields($category, $data);
        $this->assertLocationIntegrity($data);

        // Resolve the supplied public image files (validated to be the right
        // collection + public scope) up-front so the transaction stays small.
        $photoFileId = $this->resolveSuppliedImageFile($data, 'photo_file_id', 'professional_photo');
        $coverFileId = $this->resolveSuppliedImageFile($data, 'cover_file_id', 'professional_cover');

        // Auto-fill from the user's own profile when the applicant did NOT supply
        // their own image. We COPY the bytes into a fresh PUBLIC File (the source
        // profile photo/banner are PRIVATE — we never link/expose them directly).
        if ($photoFileId === null) {
            $photoFileId = $this->copyToPublicFile($this->resolveUserPhotoFile($user), 'professional_photo')?->id;
        }
        if ($coverFileId === null) {
            $coverFileId = $this->copyToPublicFile($user->profileBannerFile, 'professional_cover')?->id;
        }

        return DB::transaction(fn () => Professional::query()->create([
            'professional_category_id' => $category->id,
            'user_id' => $user->id,
            'status' => Professional::STATUS_PENDING,
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'license_number' => $data['license_number'],
            'photo_file_id' => $photoFileId,
            'cover_file_id' => $coverFileId,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'district' => $data['district'] ?? null,
            'province_id' => $data['province_id'],
            'district_id' => $data['district_id'],
            'local_level_id' => $data['local_level_id'] ?? null,
            'custom_fields' => $data['custom_fields'] ?? null,
        ]));
    }

    /** @param array<string, mixed> $payload */
    public function updateOwn(Professional $pro, array $payload): Professional
    {
        if ($pro->status === Professional::STATUS_APPROVED) {
            throw new DomainException('Approved records require admin edit');
        }

        $category = $pro->category;
        // Patch semantics: keys the caller omits fall back to the stored record so
        // that a partial PATCH which doesn't touch location still satisfies the
        // required province/district rules.
        $data = $this->validatePayload($category, $payload + $pro->only([
            'professional_category_id', 'full_name', 'email', 'license_number',
            'province_id', 'district_id', 'local_level_id',
        ]));
        $data = $this->processDateFields($category, $data);
        $this->assertLocationIntegrity($data);

        // Patch semantics for images: only overwrite when a (valid) file_id is
        // supplied; an omitted key leaves the stored image untouched. No
        // auto-fill on patch — auto-fill is an apply()-only convenience.
        $photoFileId = array_key_exists('photo_file_id', $data)
            ? $this->resolveSuppliedImageFile($data, 'photo_file_id', 'professional_photo')
            : $pro->photo_file_id;
        $coverFileId = array_key_exists('cover_file_id', $data)
            ? $this->resolveSuppliedImageFile($data, 'cover_file_id', 'professional_cover')
            : $pro->cover_file_id;

        $pro->fill([
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? $pro->phone,
            'license_number' => $data['license_number'],
            'photo_file_id' => $photoFileId,
            'cover_file_id' => $coverFileId,
            'address' => $data['address'] ?? $pro->address,
            'city' => $data['city'] ?? $pro->city,
            'district' => $data['district'] ?? $pro->district,
            'province_id' => $data['province_id'],
            'district_id' => $data['district_id'],
            'local_level_id' => $data['local_level_id'] ?? null,
            'custom_fields' => $data['custom_fields'] ?? $pro->custom_fields,
            'status' => Professional::STATUS_PENDING,
            'rejection_reason' => null,
        ])->save();

        return $pro->fresh();
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function validatePayload(ProfessionalCategory $category, array $payload): array
    {
        $rules = array_merge([
            'professional_category_id' => ['required', 'integer', 'exists:professional_categories,id'],
            'full_name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'license_number' => ['required', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            // Real location FK triple: province + district required, local level optional.
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'local_level_id' => ['nullable', 'integer', 'exists:local_levels,id'],
            // Pre-uploaded PUBLIC image files (1:1 photo, 16:9 cover). Upload via
            // POST /api/v1/files with collection=professional_photo|professional_cover
            // first, then pass the returned file id. Collection + public-scope
            // ownership is asserted in resolveSuppliedImageFile().
            'photo_file_id' => ['nullable', 'integer', 'exists:files,id'],
            'cover_file_id' => ['nullable', 'integer', 'exists:files,id'],
        ], $this->fieldValidator->rulesFor($category));

        return Validator::make($payload, $rules)->validate();
    }

    /**
     * Resolve a supplied image file id to a validated id, or null when not
     * supplied. Asserts the file exists, is PUBLIC, and belongs to the expected
     * professional collection — raising a 422 otherwise.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveSuppliedImageFile(array $data, string $key, string $collection): ?int
    {
        $id = $data[$key] ?? null;
        if ($id === null) {
            return null;
        }

        /** @var File|null $file */
        $file = File::query()->find($id);

        if (! $file || $file->scope !== 'public' || $file->collection !== $collection) {
            throw ValidationException::withMessages([
                $key => [__('The selected :collection image is invalid.', ['collection' => $collection])],
            ]);
        }

        return $file->id;
    }

    /**
     * Auto-fill source for the profile photo: the member's photo File takes
     * precedence (the canonical avatar consumed by ID cards / directory), then
     * the user-level photo File for registered users without a member row.
     */
    private function resolveUserPhotoFile(User $user): ?File
    {
        return $user->member?->profilePhotoFile ?? $user->profilePhotoFile;
    }

    /**
     * Copy the bytes of a source (PRIVATE) profile File into a NEW PUBLIC File in
     * the given professional collection, returning that new File. The new File is
     * fully independent — it does NOT link or expose the private source File.
     * Returns null when there is no source or the source bytes are missing.
     */
    private function copyToPublicFile(?File $source, string $collection): ?File
    {
        if (! $source) {
            return null;
        }

        $sourceDisk = Storage::disk($source->disk);
        if (! $sourceDisk->exists($source->path)) {
            return null;
        }

        $extension = pathinfo($source->path, PATHINFO_EXTENSION) ?: 'jpg';
        $directory = 'uploads/'.$collection;
        $path = $directory.'/'.Str::uuid()->toString().'.'.$extension;

        $publicDisk = Storage::disk('public');
        $publicDisk->makeDirectory($directory);

        $stream = $sourceDisk->readStream($source->path);
        if ($stream === null) {
            return null;
        }
        $publicDisk->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return File::query()->create([
            'disk' => 'public',
            'path' => $path,
            'original_name' => $source->original_name,
            'mime_type' => $source->mime_type,
            'size' => $publicDisk->size($path),
            'scope' => 'public',
            'collection' => $collection,
        ]);
    }

    /**
     * Route date custom fields through DateFieldSubmissionHandler so the service
     * stores canonical AD values + optional __bs siblings, matching the web path.
     * Non-date fields and missing custom_fields are passed through unchanged.
     *
     * @param  array<string, mixed>  $data  already-validated payload
     * @return array<string, mixed>
     */
    private function processDateFields(ProfessionalCategory $category, array $data): array
    {
        $customFields = $data['custom_fields'] ?? null;
        if (empty($customFields) || ! is_array($customFields)) {
            return $data;
        }

        $defsByKey = $category->fieldDefinitions->keyBy('key');
        $tenantDefault = DateFieldCalendarConfig::fromSettings()->defaultCalendar;

        // processCustomFieldDates is provided by ProcessesCustomFieldDates trait;
        // it normalizes legacy strings → structured AD, then routes through the handler.
        $data['custom_fields'] = $this->processCustomFieldDates($defsByKey, $customFields, $tenantDefault);

        return $data;
    }

    /**
     * Enforce FK hierarchy: the district must belong to the chosen province and
     * the local level (if supplied) must belong to the chosen district. Mirrors
     * MemberForm::saveLocation()'s integrity checks but raises a 422 rather than
     * a toast since this runs over the API.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertLocationIntegrity(array $data): void
    {
        $provinceId = $data['province_id'] ?? null;
        $districtId = $data['district_id'] ?? null;
        $localLevelId = $data['local_level_id'] ?? null;

        if ($districtId && $provinceId) {
            $district = District::find($districtId);
            if (! $district || (int) $district->province_id !== (int) $provinceId) {
                throw ValidationException::withMessages([
                    'district_id' => __('The selected district does not belong to the chosen province.'),
                ]);
            }
        }

        if ($localLevelId && $districtId) {
            $localLevel = LocalLevel::find($localLevelId);
            if (! $localLevel || (int) $localLevel->district_id !== (int) $districtId) {
                throw ValidationException::withMessages([
                    'local_level_id' => __('The selected local level does not belong to the chosen district.'),
                ]);
            }
        }
    }
}
