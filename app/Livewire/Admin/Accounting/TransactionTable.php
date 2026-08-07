<?php

namespace App\Livewire\Admin\Accounting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountingCategory;
use App\Models\PaymentMethod;
use App\Services\Accounting\AccountingReportQuery;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Paginated transactions list — supports filter strip + CSV/XLSX export.
 *
 * Mirrors FinancialReport's filter DSL but renders accounting-specific
 * income/expense rows. Mirrored rows display a badge and only expose a
 * "view source payment" link.
 */
class TransactionTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $type = 'all';

    public ?int $category_id = null;

    public string $rangePreset = 'this_month';

    public ?string $from = null;

    public ?string $to = null;

    public ?int $payment_method_id = null;

    public bool $includeMirrored = true;

    public string $search = '';

    public bool $canExport = false;

    public bool $canCreate = false;

    protected int $perPage = 25;

    /** @var array<int, string> */
    protected $queryString = [
        'type',
        'category_id',
        'rangePreset',
        'from',
        'to',
        'payment_method_id',
        'includeMirrored',
        'search',
    ];

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.view'), 403);

        $this->canExport = PermissionHelper::adminCan($admin, 'accounting.export');
        $this->canCreate = PermissionHelper::adminCan($admin, 'accounting.create');
    }

    public function updating(string $property): void
    {
        if (in_array($property, [
            'type', 'category_id', 'rangePreset', 'from', 'to',
            'payment_method_id', 'includeMirrored', 'search',
        ], true)) {
            $this->resetPage();
        }
    }

    public function updatedRangePreset(): void
    {
        if ($this->rangePreset !== 'custom') {
            $this->from = null;
            $this->to = null;
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['type', 'category_id', 'rangePreset', 'from', 'to', 'payment_method_id', 'search']);
        $this->type = 'all';
        $this->rangePreset = 'this_month';
        $this->includeMirrored = true;
        $this->resetPage();
    }

    /**
     * OOM FIX — redirect to a streaming GET controller instead of returning the
     * file from this Livewire action (Livewire 3 base64-buffers a returned file
     * response into the AJAX payload). The `accounting.export` guard is kept here
     * for parity; the target route re-enforces the same permission + module gate.
     * Return type MUST be `mixed`: redirect() is rebound to Livewire's Redirector.
     */
    public function exportCsv(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.accounting.export.transactions.csv', $this->exportParams());
    }

    public function exportXlsx(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.accounting.export.transactions.xlsx', $this->exportParams());
    }

    /**
     * RAW filter props for the export routes. The controller reconstructs the same
     * shape as filters() (mapping type 'all' → null, coercing include_mirrored),
     * so the RAW values are passed here — not the already-transformed filters().
     *
     * @return array<string, mixed>
     */
    private function exportParams(): array
    {
        return [
            'type' => $this->type,
            'category_id' => $this->category_id,
            'range' => $this->rangePreset,
            'from' => $this->from,
            'to' => $this->to,
            'payment_method_id' => $this->payment_method_id,
            'include_mirrored' => (int) $this->includeMirrored,
            'search' => $this->search,
        ];
    }

    public function render(): View
    {
        $filters = $this->filters();
        $query = app(AccountingReportQuery::class);

        $transactions = $query->transactions($filters)->paginate($this->perPage);
        $metrics = $query->metrics($filters);

        return view('livewire.admin.accounting.transaction-table', [
            'transactions' => $transactions,
            'metrics' => $metrics,
            'categories' => AccountingCategory::query()->active()->ordered()->get(),
            'paymentMethods' => PaymentMethod::query()->orderBy('name_en')->get(),
        ])->layout('layouts.dashboard', ['title' => __('accounting.transactions.title')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'type' => $this->type === 'all' ? null : $this->type,
            'category_id' => $this->category_id,
            'range' => $this->rangePreset,
            'from' => $this->from,
            'to' => $this->to,
            'payment_method_id' => $this->payment_method_id,
            'include_mirrored' => $this->includeMirrored,
            'search' => $this->search,
        ];
    }
}
