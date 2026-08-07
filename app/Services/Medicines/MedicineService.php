<?php

namespace App\Services\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MedicineService
{
    public function create(array $data): Medicine
    {
        $this->validateActiveFks($data);

        return Medicine::query()->create($this->normalize($data, null));
    }

    /**
     * Quick-add: create an inactive draft from just name + company. The
     * remaining fields (strength, generic) are filled later on the detail/edit
     * form, which gates activation behind full validation.
     *
     * `status` is explicitly `draft`, so scopePublished() keeps the half-built
     * record off the public site and out of the API even if someone flips
     * `is_active` by hand.
     */
    public function createDraft(string $name, int $companyId): Medicine
    {
        $this->validateActiveFks(['company_id' => $companyId]);

        return Medicine::query()->create($this->normalize([
            'name' => $name,
            'company_id' => $companyId,
            'is_active' => false,
            'status' => Medicine::STATUS_DRAFT,
            'source' => Medicine::SOURCE_ADMIN,
        ], null));
    }

    public function update(Medicine $medicine, array $data): Medicine
    {
        $this->validateActiveFks($data);
        $medicine->update($this->normalize($data, $medicine));

        return $medicine;
    }

    public function delete(Medicine $medicine): void
    {
        $medicine->delete();
    }

    private function validateActiveFks(array $data): void
    {
        // `form_id` / `pack_size_id` retired into `medicine_prices` (unit_id +
        // qty); the unit is validated there, per price row.
        $checks = [
            'company_id' => Company::class,
            'generic_id' => Generic::class,
        ];

        $errors = [];

        foreach ($checks as $field => $model) {
            if (! array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }

            $row = $model::query()->find($data[$field]);

            if (! $row || $row->is_active !== true) {
                $errors[$field] = ["Selected {$field} must reference an active row."];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function normalize(array $data, ?Medicine $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    /**
     * withTrashed() is load-bearing: `medicines.slug` is UNIQUE and MySQL's
     * index spans soft-deleted rows, so probing with the default
     * (trashed-excluding) scope hands back a slug that is already taken and the
     * INSERT dies with 1062 → HTTP 500. Two different names can slug identically
     * ("Cetamol-P" / "Cetamol P"), so this is reachable even when the name itself
     * is free — and unlike the lookups, `medicines.name` is NOT unique, so
     * same-name rows are routine. MedicineSubmissionService::uniqueSlug() (the
     * member-facing twin) already probed with withTrashed(); this is the admin
     * side catching up.
     */
    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'medicine';
        $slug = $base;
        $i = 1;

        while (Medicine::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }
}
