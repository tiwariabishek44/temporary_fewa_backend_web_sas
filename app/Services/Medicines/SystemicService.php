<?php

namespace App\Services\Medicines;

use App\Models\Systemic;
use Illuminate\Support\Str;

class SystemicService
{
    public function create(array $data): Systemic
    {
        return Systemic::query()->create($this->normalize($data, null));
    }

    public function update(Systemic $s, array $data): Systemic
    {
        $s->update($this->normalize($data, $s));

        return $s;
    }

    public function delete(Systemic $s): void
    {
        $s->delete();
    }

    private function normalize(array $data, ?Systemic $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    /**
     * withTrashed() is load-bearing: `systemics.slug` is UNIQUE and MySQL's
     * index spans soft-deleted rows, so probing with the default
     * (trashed-excluding) scope hands back a slug that is already taken and the
     * INSERT dies with 1062 → HTTP 500. Two different names can slug identically
     * ("Cardio-Vascular" / "Cardio Vascular"), so this is reachable even when the
     * name itself is free. Same one-word fix as UnitService.
     */
    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'systemic';
        $slug = $base;
        $i = 1;

        while (Systemic::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
