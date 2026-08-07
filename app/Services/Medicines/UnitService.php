<?php

namespace App\Services\Medicines;

use App\Models\Unit;
use Illuminate\Support\Str;

/**
 * Admin CRUD for `units`. Replaces MedicineFormService + PackSizeService, which
 * retired with their tables.
 */
class UnitService
{
    public function create(array $data): Unit
    {
        return Unit::query()->create($this->normalize($data, null));
    }

    public function update(Unit $unit, array $data): Unit
    {
        $unit->update($this->normalize($data, $unit));

        return $unit;
    }

    public function delete(Unit $unit): void
    {
        $unit->delete();
    }

    /**
     * Find an existing unit by name (case-insensitive) or create it. Used by the
     * importer and by the inline "＋ Create" affordance on the brand form, so an
     * admin never has to leave the form to add a missing unit.
     */
    public function findOrCreateByName(string $name): Unit
    {
        $name = trim($name);

        $existing = Unit::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return $this->create(['name' => $name, 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, ?Unit $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug((string) $data['name'], $existing?->id);
        }

        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'unit';
        $slug = $base;
        $i = 1;

        while (Unit::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }
}
