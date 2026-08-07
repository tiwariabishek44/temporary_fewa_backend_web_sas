<?php
// app/Livewire/Admin/ProductListings/Detail.php
namespace App\Livewire\Admin\ProductListings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Detail extends Component
{
    use InteractsWithToasts;

    public ProductListing $product;

    public string $rejectReason = '';

    public string $unlistReason = '';

    public function mount(ProductListing $product): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.view')) {
            abort(403);
        }
        $this->product = $product->load(['images', 'businessListing', 'category']);
    }

    public function approve(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->product = $service->approve($this->product, auth('admin')->user())->load(['images', 'businessListing', 'category']);
        $this->toastSuccess(__('Product approved.'));
    }

    public function reject(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->validate(['rejectReason' => ['required', 'string', 'max:500']]);
        $this->product = $service->reject($this->product, auth('admin')->user(), $this->rejectReason)->load(['images', 'businessListing', 'category']);
        $this->rejectReason = '';
        $this->toastSuccess(__('Product rejected.'));
    }

    public function unlist(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->product = $service->unlist($this->product, auth('admin')->user(), $this->unlistReason ?: null)->load(['images', 'businessListing', 'category']);
        $this->unlistReason = '';
        $this->toastSuccess(__('Product unlisted.'));
    }

    public function relist(ProductListingService $service): void
    {
        $this->authorizeModerate();
        $this->product = $service->relist($this->product, auth('admin')->user())->load(['images', 'businessListing', 'category']);
        $this->toastSuccess(__('Product relisted.'));
    }

    public function render(): View
    {
        return view('livewire.admin.product-listings.detail')->layout('layouts.dashboard');
    }

    private function authorizeModerate(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.moderate')) {
            abort(403);
        }
    }
}
