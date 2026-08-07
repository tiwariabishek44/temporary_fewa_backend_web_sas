<?php

namespace App\Services\Accounting;

use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Models\AccountingCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Category CRUD with system-row protection.
 *
 * System rows (is_system = true) cannot be deleted and cannot have their
 * slug or is_system flag changed — only their display fields (name_en,
 * name_ne, color, icon, is_active, order_index) are mutable.
 */
class CategoryService
{
    use GeneratesUniqueSlugs;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AccountingCategory
    {
        $this->assertCreatePayload($data);

        $slug = isset($data['slug']) && $data['slug'] !== ''
            ? Str::slug($data['slug'])
            : $this->generateUniqueSlug($data['name_en'], AccountingCategory::class);

        // Cap depth at 1: a parent may not itself have a parent.
        if (! empty($data['parent_id'])) {
            $parent = AccountingCategory::query()->findOrFail($data['parent_id']);
            if ($parent->parent_id !== null) {
                throw new InvalidArgumentException('Category nesting is limited to one level.');
            }
            if ($parent->type !== $data['type']) {
                throw new InvalidArgumentException('Parent category type does not match.');
            }
        }

        // Layer B (dynamic i18n): the `_en`/`_ne`/`_ko` suffix keys are routed by
        // HasTranslatableJson into the canonical `name` JSON column (the suffix
        // columns are now read-only generated columns).
        return AccountingCategory::query()->create([
            'type' => $data['type'],
            'name_en' => $data['name_en'],
            'name_ne' => $data['name_ne'] ?? null,
            'name_ko' => $data['name_ko'] ?? null,
            'slug' => $slug,
            'parent_id' => $data['parent_id'] ?? null,
            'color' => $data['color'] ?? null,
            'icon' => $data['icon'] ?? null,
            'order_index' => $data['order_index'] ?? 100,
            'is_active' => $data['is_active'] ?? true,
            'is_system' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AccountingCategory $category, array $data): AccountingCategory
    {
        // `name_ko` is only present when the KO language is active (see
        // CategoryManager). Omitting it leaves the stored KO value untouched —
        // HasTranslatableJson merges the suffix key into the `name` JSON base.
        $allowed = ['name_en', 'name_ne', 'name_ko', 'color', 'icon', 'order_index', 'is_active'];

        // Non-system rows additionally allow slug + parent + type changes.
        if (! $category->is_system) {
            $allowed = array_merge($allowed, ['slug', 'parent_id', 'type']);
        }

        $payload = array_intersect_key($data, array_flip($allowed));

        if (isset($payload['slug']) && $payload['slug'] !== '') {
            $payload['slug'] = Str::slug($payload['slug']);
        }

        if (! empty($payload['parent_id']) && $payload['parent_id'] !== $category->id) {
            $parent = AccountingCategory::query()->findOrFail($payload['parent_id']);
            if ($parent->parent_id !== null) {
                throw new InvalidArgumentException('Category nesting is limited to one level.');
            }
        }

        $category->fill($payload)->save();

        return $category->fresh();
    }

    /**
     * Reorder a set of categories within a given type.
     *
     * @param  array<int>  $idsInOrder
     */
    public function reorder(string $type, array $idsInOrder): void
    {
        DB::transaction(function () use ($type, $idsInOrder): void {
            foreach (array_values($idsInOrder) as $index => $id) {
                AccountingCategory::query()
                    ->where('id', $id)
                    ->where('type', $type)
                    ->update(['order_index' => ($index + 1) * 10]);
            }
        });
    }

    public function delete(AccountingCategory $category): void
    {
        if ($category->is_system) {
            throw new InvalidArgumentException('System categories cannot be deleted; deactivate them instead.');
        }

        if ($category->transactions()->exists()) {
            throw new InvalidArgumentException('Cannot delete a category that has transactions.');
        }

        if ($category->children()->exists()) {
            throw new InvalidArgumentException('Cannot delete a category with child categories.');
        }

        $category->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertCreatePayload(array $data): void
    {
        foreach (['type', 'name_en'] as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                throw new InvalidArgumentException("Missing required field: {$key}");
            }
        }

        if (! in_array($data['type'], [AccountingCategory::TYPE_INCOME, AccountingCategory::TYPE_EXPENSE], true)) {
            throw new InvalidArgumentException('Invalid category type.');
        }
    }
}
