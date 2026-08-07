<?php
// app/Livewire/Admin/ProductListings/Index.php
namespace App\Livewire\Admin\ProductListings;

use App\Models\ProductListing;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $status = 'pending';

    public string $search = '';

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'product_listings.view')) {
            abort(403);
        }
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = ProductListing::query()->with(['businessListing', 'category', 'primaryImage'])->search($this->search);

        if (in_array($this->status, ProductListing::ALL_STATUSES, true)) {
            $query->where('status', $this->status);
        }

        $products = $query->orderByDesc('submitted_at')->orderByDesc('id')->paginate(20);
        $pendingCount = ProductListing::query()->pending()->count();

        return view('livewire.admin.product-listings.index', [
            'products' => $products,
            'pendingCount' => $pendingCount,
        ])->layout('layouts.dashboard');
    }
}
