<?php

namespace App\Livewire\Admin\MemberTypes;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Support\Cache\MemberTypeCache;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Schema-driven list of a curated member type's entries.
 *
 * All queries are scoped to the bound `$memberType`. Columns are derived from
 * the type's `public_visible` schema fields plus the primary photo + status +
 * order. Reordering swaps `order_index` only within this member type.
 */
class EntryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public MemberType $memberType;

    public string $search = '';

    public ?string $status = null;

    public ?string $visibility = null;

    public bool $hasLoadError = false;

    protected $paginationTheme = 'tailwind';

    public function mount(MemberType $memberType): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'member_types.manage_entries'),
            403
        );

        $this->memberType = $memberType;
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'visibility'], true)) {
            $this->resetPage();
        }
    }

    public function toggleActive(int $entryId): void
    {
        $entry = $this->scopedQuery()->findOrFail($entryId);
        $entry->forceFill([
            'is_active' => ! $entry->is_active,
            'updated_by' => auth('admin')->id(),
        ])->save();

        MemberTypeCache::flush();

        $this->toastSuccess(__('member-types.entries.toggled'));
    }

    public function changeStatus(int $entryId, string $publishStatus): void
    {
        if (! in_array($publishStatus, ['draft', 'published', 'archived'], true)) {
            return;
        }

        if (
            $publishStatus === 'published'
            && ! PermissionHelper::adminCan(auth('admin')->user(), 'member_types.publish')
        ) {
            $this->toastWarning(__('member-types.entries.publish_forbidden'));

            return;
        }

        $entry = $this->scopedQuery()->findOrFail($entryId);
        $entry->forceFill([
            'publish_status' => $publishStatus,
            'published_at' => $publishStatus === 'published' ? now() : null,
            'updated_by' => auth('admin')->id(),
        ])->save();

        MemberTypeCache::flush();

        $this->toastSuccess(__('member-types.entries.status_updated'));
    }

    public function deleteEntry(int $entryId): void
    {
        $entry = $this->scopedQuery()->findOrFail($entryId);

        if ($entry->photo_path) {
            Storage::disk('public')->delete($entry->photo_path);
        }

        $entry->delete();

        MemberTypeCache::flush();

        $this->resetPage();

        $this->toastSuccess(__('member-types.entries.deleted'));
    }

    public function moveUp(int $entryId): void
    {
        $this->reorder($entryId, -1);
    }

    public function moveDown(int $entryId): void
    {
        $this->reorder($entryId, 1);
    }

    private function reorder(int $entryId, int $direction): void
    {
        // Scope strictly to this member type so swaps never cross types.
        $entries = $this->scopedQuery()
            ->orderBy('order_index')
            ->orderBy('id')
            ->get(['id', 'order_index']);

        $index = $entries->search(fn (MemberTypeEntry $e) => $e->id === $entryId);
        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;
        if ($swapIndex < 0 || $swapIndex >= $entries->count()) {
            return;
        }

        $currentOrder = $entries[$index]->order_index;
        $swapOrder = $entries[$swapIndex]->order_index;

        // Distinct values guarantee a clean swap; equal values get a
        // deterministic re-spread so subsequent moves behave.
        if ($currentOrder === $swapOrder) {
            $base = $currentOrder * 2;
            $currentOrder = $base;
            $swapOrder = $base + 1;
            if ($direction < 0) {
                [$currentOrder, $swapOrder] = [$swapOrder, $currentOrder];
            }
        }

        $entries[$index]->forceFill([
            'order_index' => $swapOrder,
            'updated_by' => auth('admin')->id(),
        ])->save();
        $entries[$swapIndex]->forceFill([
            'order_index' => $currentOrder,
            'updated_by' => auth('admin')->id(),
        ])->save();

        MemberTypeCache::flush();
    }

    public function render(): View
    {
        $this->hasLoadError = false;

        $primarySlug = $this->primaryFieldSlug();

        try {
            $entries = $this->scopedQuery()
                ->when($this->search !== '' && $primarySlug !== null, function ($query) use ($primarySlug): void {
                    $query->where('values->'.$primarySlug, 'like', '%'.$this->search.'%');
                })
                ->when($this->status, fn ($query) => $query->where('publish_status', $this->status))
                ->when($this->visibility === 'active', fn ($query) => $query->where('is_active', true))
                ->when($this->visibility === 'inactive', fn ($query) => $query->where('is_active', false))
                ->orderBy('order_index')
                ->orderBy('id')
                ->paginate(12);
        } catch (Throwable $e) {
            Log::error('MemberTypes EntryTable load failed', ['exception' => $e]);
            $this->hasLoadError = true;
            $entries = new LengthAwarePaginator([], 0, 12);
        }

        return view('livewire.admin.member-types.entry-table', [
            'entries' => $entries,
            'columns' => $this->columns(),
            'primarySlug' => $primarySlug,
        ])->layout('layouts.dashboard', [
            'title' => __('member-types.entries.title', ['type' => $this->typeLabel()]),
        ]);
    }

    private function scopedQuery()
    {
        return MemberTypeEntry::query()->where('member_type_id', $this->memberType->id);
    }

    /**
     * The schema fields shown as table columns (public_visible only).
     *
     * @return array<int, array<string, mixed>>
     */
    private function columns(): array
    {
        return array_values(array_filter(
            $this->schema(),
            static fn (array $field): bool => (bool) ($field['public_visible'] ?? false)
        ));
    }

    /**
     * The slug used for the name/search column: first public_visible text/textarea
     * field, falling back to the first schema field.
     */
    private function primaryFieldSlug(): ?string
    {
        $schema = $this->schema();

        foreach ($schema as $field) {
            if (
                ($field['public_visible'] ?? false)
                && in_array($field['type'] ?? '', ['text', 'textarea'], true)
            ) {
                return $field['slug'];
            }
        }

        return $schema[0]['slug'] ?? null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function schema(): array
    {
        $schema = $this->memberType->field_schema ?? [];

        return is_array($schema) ? array_values($schema) : [];
    }

    private function typeLabel(): string
    {
        if (app()->getLocale() === 'ne' && filled($this->memberType->name_ne)) {
            return $this->memberType->name_ne;
        }

        return $this->memberType->name_en;
    }
}
