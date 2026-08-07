<?php
// app/Livewire/Public/ProductListings/Index.php
namespace App\Livewire\Public\ProductListings;

use App\Models\ProductCategory;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $product_category_id = null;

    public function mount(): void
    {
        if (! ProductListingSettings::isPublicEnabled()) {
            abort(404);
        }
    }

    public function render(): View
    {
        if (! ProductListingSettings::isPublicEnabled()) {
            abort(404);
        }

        $query = ProductListing::query()
            ->active()
            ->with(['primaryImage', 'businessListing', 'category'])
            ->search($this->search);

        if ($this->product_category_id !== null) {
            $query->where('product_category_id', $this->product_category_id);
        }

        return view('livewire.public.product-listings.index', [
            'products' => $query->orderByDesc('approved_at')->orderByDesc('id')->paginate(20),
            'categories' => ProductCategory::query()->active()->orderBy('sort_order')->get(),
        ])->layout('layouts.public');
    }
}
