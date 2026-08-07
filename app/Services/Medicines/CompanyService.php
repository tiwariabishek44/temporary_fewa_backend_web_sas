<?php

namespace App\Services\Medicines;

use App\Models\Company;
use Illuminate\Support\Str;

class CompanyService
{
    public function create(array $data): Company
    {
        return Company::query()->create($this->normalize($data, null));
    }

    public function update(Company $company, array $data): Company
    {
        $company->update($this->normalize($data, $company));

        return $company;
    }

    public function delete(Company $company): void
    {
        $company->delete();
    }

    private function normalize(array $data, ?Company $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    /**
     * withTrashed() is load-bearing: `companies.slug` is UNIQUE and MySQL's
     * index spans soft-deleted rows, so probing with the default
     * (trashed-excluding) scope hands back a slug that is already taken and the
     * INSERT dies with 1062 → HTTP 500. Two different names can slug identically
     * ("Deurali-Janta" / "Deurali Janta"), so this is reachable even when the
     * name itself is free. Same one-word fix as UnitService::uniqueSlug().
     */
    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;
        $i = 1;

        while (Company::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
