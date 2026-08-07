<?php

namespace App\Services\Medicines;

use App\Models\Therapeutic;
use Illuminate\Support\Str;

class TherapeuticService
{
    public function create(array $data): Therapeutic
    {
        return Therapeutic::query()->create($this->normalize($data, null));
    }

    public function update(Therapeutic $t, array $data): Therapeutic
    {
        $t->update($this->normalize($data, $t));

        return $t;
    }

    public function delete(Therapeutic $t): void
    {
        $t->delete();
    }

    private function normalize(array $data, ?Therapeutic $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    /**
     * withTrashed() is load-bearing: `therapeutics.slug` is UNIQUE and MySQL's
     * index spans soft-deleted rows, so probing with the default
     * (trashed-excluding) scope hands back a slug that is already taken and the
     * INSERT dies with 1062 → HTTP 500. Two different names can slug identically
     * ("Beta-Blockers" / "Beta Blockers"), so this is reachable even when the
     * name itself is free. Same one-word fix as UnitService.
     */
    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'therapeutic';
        $slug = $base;
        $i = 1;

        while (Therapeutic::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
