<?php
// app/Livewire/User/ProductListings/Index.php
namespace App\Livewire\User\ProductListings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BusinessListing;
use App\Models\ProductCategory;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductImageStore;
use App\Services\ProductListings\ProductListingService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public BusinessListing $business;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public ?string $description = null;

    public ?string $price = null;

    public bool $is_negotiable = false;

    public bool $is_available = true;

    public ?int $product_category_id = null;

    /** @var array<int, \Illuminate\Http\UploadedFile> */
    public array $newImages = [];

    public function mount(): void
    {
        $business = BusinessListing::query()->where('user_id', auth('web')->id())->active()->first();
        if ($business === null) {
            abort(403);
        }
        $this->business = $business;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'is_negotiable' => ['boolean'],
            'is_available' => ['boolean'],
            'product_category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'newImages' => ['array', 'max:6'],
            'newImages.*' => ['image', 'max:5120'],
        ];
    }

    public function openCreate(): void
    {
        $this->reset(['editingId', 'name', 'description', 'price', 'is_negotiable', 'is_available', 'product_category_id', 'newImages']);
        $this->is_available = true;
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $product = ProductListing::query()->forBusiness($this->business->id)->findOrFail($id);
        $this->authorize('update', $product);
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->description = $product->description;
        $this->price = $product->price !== null ? (string) $product->price : null;
        $this->is_negotiable = (bool) $product->is_negotiable;
        $this->is_available = (bool) $product->is_available;
        $this->product_category_id = $product->product_category_id;
        $this->newImages = [];
        $this->showForm = true;
    }

    public function save(ProductListingService $service): void
    {
        $this->validate();
        $attributes = [
            'name' => $this->name,
            'description' => $this->description ?: null,
            'price' => $this->price !== null && $this->price !== '' ? (float) $this->price : null,
            'is_negotiable' => $this->is_negotiable,
            'is_available' => $this->is_available,
            'product_category_id' => $this->product_category_id,
        ];

        if ($this->editingId !== null) {
            $product = ProductListing::query()->forBusiness($this->business->id)->findOrFail($this->editingId);
            $this->authorize('update', $product);
            $service->updateByOwner($product, $attributes, $this->newImages);
        } else {
            $service->submit($this->business, $attributes, $this->newImages);
        }

        $this->showForm = false;
        $this->reset(['editingId', 'name', 'description', 'price', 'is_negotiable', 'is_available', 'product_category_id', 'newImages']);
        $this->toastSuccess(__('Product saved.'));
    }

    public function delete(int $id): void
    {
        $product = ProductListing::query()->forBusiness($this->business->id)->findOrFail($id);
        $this->authorize('delete', $product);
        ProductImageStore::deleteAll($product);
        $product->images()->delete();
        $product->delete();
        $this->toastSuccess(__('Product deleted.'));
    }

    public function render(): View
    {
        $products = ProductListing::query()->forBusiness($this->business->id)->with('primaryImage')->orderByDesc('id')->get();
        $categories = ProductCategory::query()->active()->orderBy('sort_order')->get();

        return view('livewire.user.product-listings.index', [
            'products' => $products,
            'categories' => $categories,
        ])->layout('layouts.dashboard');
    }
}
