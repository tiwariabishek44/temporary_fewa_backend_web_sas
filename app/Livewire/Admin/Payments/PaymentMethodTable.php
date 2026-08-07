<?php

namespace App\Livewire\Admin\Payments;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PaymentMethod;
use App\Support\Permissions\PermissionHelper;
use Livewire\Component;
use Livewire\WithPagination;

class PaymentMethodTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'payments.methods.manage'), 403);
    }

    public function updating(string $field): void
    {
        if (in_array($field, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function toggleActive(int $paymentMethodId): void
    {
        $method = PaymentMethod::query()->findOrFail($paymentMethodId);

        if ($method->is_default && $method->is_active) {
            $this->toastWarning(__('Default payment method cannot be disabled.'));

            return;
        }

        $method->is_active = ! $method->is_active;
        $method->save();

        $this->toastSuccess(__('Payment method status updated.'));
    }

    public function render()
    {
        $methods = PaymentMethod::query()
            ->when($this->search !== '', function ($query): void {
                $query->where('code', 'like', '%'.$this->search.'%')
                    ->orWhere('name_en', 'like', '%'.$this->search.'%')
                    ->orWhere('name_ne', 'like', '%'.$this->search.'%');
            })
            ->when($this->status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->paginate(10);

        return view('livewire.admin.payments.payment-method-table', [
            'methods' => $methods,
        ]);
    }
}
