<?php

namespace App\Services\Medicines;

use App\Models\Generic;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GenericService
{
    /** MySQL's "Integrity constraint violation: Duplicate entry ... for key". */
    private const ERR_DUPLICATE_ENTRY = 1062;

    /**
     * `$data['therapeutic_id']` is accepted for backwards compatibility with the
     * scalar-FK era: it now means "make this the PRIMARY therapeutic class" and
     * is written to the generic_therapeutic pivot, not to a column.
     *
     * @param  array<int,array{id:int,type:string}>  $indications
     */
    public function create(array $data, array $indications = []): Generic
    {
        return DB::transaction(function () use ($data, $indications) {
            $therapeuticId = $this->pullTherapeuticId($data);

            $trashed = $this->findTrashedByName($data['name'] ?? null);

            if ($trashed !== null) {
                // `generics.name` is UNIQUE and MySQL's index does not honour
                // `deleted_at`, so a soft-deleted row keeps holding its name
                // forever — while GenericTable's default scope hides it, leaving
                // the admin unable to see (let alone undo) the blocker. Refusing
                // here would point them at an invisible record, so honour the
                // intent instead: bring the row back and overwrite it with what
                // was just typed. This is what makes the form's
                // `->withoutTrashed()` rule honest.
                $generic = $this->guardDuplicateName(function () use ($trashed, $data) {
                    $trashed->restore();
                    $trashed->update($this->normalize($data, $trashed));

                    return $trashed;
                }, (string) ($data['name'] ?? ''));
            } else {
                $generic = $this->guardDuplicateName(
                    fn () => Generic::query()->create($this->normalize($data, null)),
                    (string) ($data['name'] ?? ''),
                );
            }

            $this->syncIndications($generic, $indications);
            $this->setPrimaryTherapeutic($generic, $therapeuticId);

            return $generic;
        });
    }

    /**
     * @param  array<int,array{id:int,type:string}>|null  $indications  null = leave pivot unchanged
     */
    public function update(Generic $generic, array $data, ?array $indications = null): Generic
    {
        DB::transaction(function () use ($generic, $data, $indications) {
            $hasTherapeutic = array_key_exists('therapeutic_id', $data);
            $therapeuticId = $this->pullTherapeuticId($data);

            if ($data !== []) {
                $this->guardDuplicateName(
                    fn () => $generic->update($this->normalize($data, $generic)),
                    (string) ($data['name'] ?? $generic->name),
                );
            }

            if ($indications !== null) {
                $this->syncIndications($generic, $indications);
            }

            if ($hasTherapeutic) {
                $this->setPrimaryTherapeutic($generic, $therapeuticId);
            }
        });

        return $generic;
    }

    /**
     * Point the generic's PRIMARY class at $therapeuticId.
     *
     * Non-destructive by design: the other classes stay attached (merely demoted).
     * DIMS gives 291 generics 2-5 therapeutic classes, and the admin form only
     * has room for one — so a save through that form must never be able to
     * silently drop the classes it cannot display.
     *
     * $therapeuticId === null clears the primary flag but keeps the links.
     */
    public function setPrimaryTherapeutic(Generic $generic, ?int $therapeuticId): void
    {
        $generic->therapeutics()->newPivotQuery()
            ->where('generic_id', $generic->id)
            ->update(['is_primary' => false]);

        if ($therapeuticId === null) {
            $generic->unsetRelation('therapeutics')->unsetRelation('primaryTherapeutic');

            return;
        }

        $generic->therapeutics()->syncWithoutDetaching([
            $therapeuticId => ['is_primary' => true],
        ]);

        // syncWithoutDetaching only writes pivot attributes on ATTACH, so an
        // already-linked class needs the flag set explicitly.
        $generic->therapeutics()->updateExistingPivot($therapeuticId, ['is_primary' => true]);

        $generic->unsetRelation('therapeutics')->unsetRelation('primaryTherapeutic');
    }

    /** Extracts and removes therapeutic_id from a mass-assignment payload. */
    private function pullTherapeuticId(array &$data): ?int
    {
        if (! array_key_exists('therapeutic_id', $data)) {
            return null;
        }

        $id = $data['therapeutic_id'];
        unset($data['therapeutic_id']);

        return $id === null || $id === '' ? null : (int) $id;
    }

    public function delete(Generic $generic): void
    {
        $generic->delete();
    }

    /**
     * The soft-deleted row (if any) squatting on $name.
     *
     * A LIVE row cannot also hold it — `generics.name` is UNIQUE across live and
     * trashed rows alike — so anything this returns is by definition invisible to
     * the admin and safe to revive.
     */
    private function findTrashedByName(?string $name): ?Generic
    {
        if ($name === null || $name === '') {
            return null;
        }

        return Generic::onlyTrashed()->where('name', $name)->first();
    }

    /**
     * Run a write and turn MySQL's 1062 into a field error instead of a 500.
     *
     * Production, tenant `tenantncda`, 2026-07-20 10:34: "Duplicate entry 'test'
     * for key 'generics.generics_name_unique'" escaped GenericService::create()
     * as an unhandled QueryException and the admin got an HTTP 500 while adding
     * a generic. GenericForm now validates uniqueness up front, but that check is
     * TOCTOU — between its SELECT and this INSERT another admin can take the name
     * — and the service is callable without any form at all. So the DB error is
     * the last line of defence and must always surface as validation.
     */
    private function guardDuplicateName(callable $write, string $name): mixed
    {
        try {
            return $write();
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== self::ERR_DUPLICATE_ENTRY) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'name' => Generic::onlyTrashed()->where('name', $name)->exists()
                    ? "The name \"{$name}\" is still held by a deleted generic. Restore that record or choose another name."
                    : "The name \"{$name}\" is already taken by another generic.",
            ]);
        }
    }

    /**
     * @param  array<int,array{id:int,type:string}>  $indications
     */
    private function syncIndications(Generic $generic, array $indications): void
    {
        $payload = [];

        foreach ($indications as $row) {
            $type = $row['type'] ?? Generic::TYPE_INDICATION;

            if (! in_array($type, [Generic::TYPE_INDICATION, Generic::TYPE_CONTRA_INDICATION], true)) {
                $type = Generic::TYPE_INDICATION;
            }

            $payload[$row['id']] = ['type' => $type];
        }

        $generic->indications()->sync($payload);
    }

    private function normalize(array $data, ?Generic $existing): array
    {
        if (array_key_exists('name', $data) && (! $existing || $existing->name !== $data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $existing?->id);
        }

        return $data;
    }

    /**
     * withTrashed() is load-bearing: `generics.slug` is UNIQUE and MySQL's index
     * spans soft-deleted rows, so probing with the default (trashed-excluding)
     * scope hands back a slug that is already taken and the INSERT dies with 1062
     * on `generics_slug_unique`. Two different names can slug identically
     * ("Co-Trimoxazole" / "Co Trimoxazole"), so this is reachable even when the
     * name itself is free. Same one-word fix as UnitService::uniqueSlug().
     */
    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'generic';
        $slug = $base;
        $i = 1;

        while (Generic::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }
}
