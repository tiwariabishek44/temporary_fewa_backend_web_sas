<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Str;

trait GeneratesUniqueSlugs
{
    protected function generateUniqueSlug(string $source, string $modelClass, ?int $excludeId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = 'item';
        }

        $slug = $base;
        $suffix = 1;

        while (
            $modelClass::query()
                ->where('slug', $slug)
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                ->exists()
        ) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
