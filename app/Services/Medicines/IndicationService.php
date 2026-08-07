<?php

namespace App\Services\Medicines;

use App\Models\Indication;
use Illuminate\Support\Str;

class IndicationService
{
    public function create(array $data): Indication
    {
        return Indication::query()->create($this->normalize($data, null));
    }

    public function update(Indication $i, array $data): Indication
    {
        $i->update($this->normalize($data, $i));

        return $i;
    }

    public function delete(Indication $i): void
    {
        $i->delete();
    }

    private function normalize(array $data, ?Indication $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    /**
     * withTrashed() is load-bearing: `indications.slug` is UNIQUE and MySQL's
     * index spans soft-deleted rows, so probing with the default
     * (trashed-excluding) scope hands back a slug that is already taken and the
     * INSERT dies with 1062 → HTTP 500. Two different names can slug identically
     * ("Post-Operative Pain" / "Post Operative Pain"), so this is reachable even
     * when the name itself is free. Same one-word fix as UnitService.
     */
    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'indication';
        $slug = $base;
        $i = 1;

        while (Indication::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
