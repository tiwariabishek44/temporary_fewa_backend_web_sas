<?php

namespace App\Livewire\Admin\PriceList;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\File;
use App\Models\PriceCategory;
use App\Models\PriceItem;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class PriceGridPage extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;
    use WithPagination;

    public ?int $categoryFilter = null;

    public string $search = '';

    /** @var array<int, array<string, mixed>> */
    public array $editing = [];

    /**
     * Pending per-item image uploads, keyed by price item id.
     *
     * @var array<int, TemporaryUploadedFile|null>
     */
    public array $imageUploads = [];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.view')) {
            abort(403);
        }
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
        $this->editing = [];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->editing = [];
    }

    public function startEditing(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        $item = PriceItem::findOrFail($id);

        $this->editing[$id] = [
            'price_stockist' => $item->price_stockist,
            'price_distributor' => $item->price_distributor,
            'price_wholesale' => $item->price_wholesale,
            'price_retail' => $item->price_retail,
            'price_mrp' => $item->price_mrp,
        ];
    }

    public function cancelEditing(int $id): void
    {
        unset($this->editing[$id]);
    }

    public function saveRow(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        $priceRules = ['nullable', 'numeric', 'min:0', 'max:9999999999.99'];

        $this->validateOnly('editing.'.$id.'.price_stockist', ['editing.'.$id.'.price_stockist' => $priceRules]);
        $this->validateOnly('editing.'.$id.'.price_distributor', ['editing.'.$id.'.price_distributor' => $priceRules]);
        $this->validateOnly('editing.'.$id.'.price_wholesale', ['editing.'.$id.'.price_wholesale' => $priceRules]);
        $this->validateOnly('editing.'.$id.'.price_retail', ['editing.'.$id.'.price_retail' => $priceRules]);
        $this->validateOnly('editing.'.$id.'.price_mrp', ['editing.'.$id.'.price_mrp' => $priceRules]);

        $row = $this->editing[$id] ?? [];

        $item = PriceItem::findOrFail($id);
        $item->update([
            'price_stockist' => $row['price_stockist'] !== '' && $row['price_stockist'] !== null ? $row['price_stockist'] : null,
            'price_distributor' => $row['price_distributor'] !== '' && $row['price_distributor'] !== null ? $row['price_distributor'] : null,
            'price_wholesale' => $row['price_wholesale'] !== '' && $row['price_wholesale'] !== null ? $row['price_wholesale'] : null,
            'price_retail' => $row['price_retail'] !== '' && $row['price_retail'] !== null ? $row['price_retail'] : null,
            'price_mrp' => $row['price_mrp'] !== '' && $row['price_mrp'] !== null ? $row['price_mrp'] : null,
        ]);

        unset($this->editing[$id]);
        $this->toastSuccess(__('price_list.item_saved'));
    }

    public function saveBulk(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        foreach (array_keys($this->editing) as $id) {
            $this->saveRow((int) $id);
        }
    }

    public function addItem(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        // Layer B (dynamic i18n): write the canonical `name` JSON base instead of
        // the (now read-only generated) `name_en` column. The grid has no name
        // editor — the placeholder name is set once here and edited via import.
        $item = PriceItem::create([
            'price_category_id' => $this->categoryFilter,
            'name' => ['en' => __('price_list.new_item')],
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->editing[$item->id] = [
            'price_stockist' => null,
            'price_distributor' => null,
            'price_wholesale' => null,
            'price_retail' => null,
            'price_mrp' => null,
        ];

        $this->toastSuccess(__('price_list.item_added'));
    }

    public function toggleActive(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        $item = PriceItem::findOrFail($id);
        $item->update(['is_active' => ! $item->is_active]);

        $this->toastSuccess(__('price_list.item_saved'));
    }

    public function deleteItem(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        PriceItem::findOrFail($id)->delete();

        unset($this->editing[$id]);
        $this->toastSuccess(__('price_list.item_deleted'));
    }

    public function uploadImage(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        $this->validate([
            'imageUploads.'.$id => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [], [
            'imageUploads.'.$id => __('price_list.col_image'),
        ]);

        $item = PriceItem::findOrFail($id);
        $previousFileId = $item->image_file_id;

        /** @var File $file */
        $file = app(FileUploader::class)->store($this->imageUploads[$id], collection: 'price-list');

        $item->update(['image_file_id' => $file->id]);

        $this->cleanupFile($previousFileId, $file->id);

        unset($this->imageUploads[$id]);
        $this->toastSuccess(__('price_list.image_saved'));
    }

    public function removeImage(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        $item = PriceItem::findOrFail($id);
        $previousFileId = $item->image_file_id;

        $item->update(['image_file_id' => null]);

        $this->cleanupFile($previousFileId, null);

        unset($this->imageUploads[$id]);
        $this->toastSuccess(__('price_list.image_removed'));
    }

    public function moveUp(int $id): void
    {
        $this->swapItemOrder($id, -1);
    }

    public function moveDown(int $id): void
    {
        $this->swapItemOrder($id, 1);
    }

    public function render(): View
    {
        $query = PriceItem::query()
            ->with(['category', 'image'])
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($this->categoryFilter) {
            $query->where('price_category_id', $this->categoryFilter);
        }

        if ($this->search !== '') {
            $q = '%'.$this->search.'%';
            $query->where(function ($sq) use ($q): void {
                $sq->where('name_en', 'like', $q)
                    ->orWhere('name_ne', 'like', $q)
                    ->orWhere('brand', 'like', $q);
            });
        }

        $items = $query->paginate(25);

        $categories = PriceCategory::query()
            ->active()
            ->ordered()
            ->get();

        return view('livewire.admin.price-list.price-grid-page', [
            'items' => $items,
            'categories' => $categories,
        ])->layout('layouts.dashboard');
    }

    /**
     * Delete a now-orphaned image File (disk + row) unless another price item
     * still references it, or it's the freshly attached file.
     */
    private function cleanupFile(?int $previousFileId, ?int $newFileId): void
    {
        if (! $previousFileId || $previousFileId === $newFileId) {
            return;
        }

        $stillReferenced = PriceItem::query()
            ->where('image_file_id', $previousFileId)
            ->exists();

        if ($stillReferenced) {
            return;
        }

        $file = File::query()->find($previousFileId);

        if (! $file) {
            return;
        }

        if (Storage::disk($file->disk)->exists($file->path)) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $file->delete();
    }

    /**
     * Swap the sort_order of $id with its neighbour in $direction
     * (-1 = up, +1 = down). No-op at the list boundaries.
     */
    private function swapItemOrder(int $id, int $direction): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.manage')) {
            abort(403);
        }

        $query = PriceItem::query()
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($this->categoryFilter) {
            $query->where('price_category_id', $this->categoryFilter);
        }

        $items = $query->get(['id', 'sort_order']);

        $index = $items->search(fn ($i) => $i->id === $id);
        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;
        if ($swapIndex < 0 || $swapIndex >= $items->count()) {
            return;
        }

        $current = $items[$index];
        $neighbour = $items[$swapIndex];

        $currentOrder = (int) $current->sort_order;
        $neighbourOrder = (int) $neighbour->sort_order;

        if ($currentOrder === $neighbourOrder) {
            $base = $currentOrder * 2;
            $currentOrder = $base;
            $neighbourOrder = $base + 1;
            if ($direction < 0) {
                [$currentOrder, $neighbourOrder] = [$neighbourOrder, $currentOrder];
            }
        }

        PriceItem::query()->whereKey($current->id)->update(['sort_order' => $neighbourOrder]);
        PriceItem::query()->whereKey($neighbour->id)->update(['sort_order' => $currentOrder]);
    }
}
