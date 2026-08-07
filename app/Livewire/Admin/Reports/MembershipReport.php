<?php

namespace App\Livewire\Admin\Reports;

use App\Models\MembershipType;
use App\Support\Permissions\PermissionHelper;
use App\Support\Reports\MembershipReportQuery;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class MembershipReport extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public ?string $status = null;

    public ?int $membershipType = null;

    public ?string $renewalBucket = null;

    public ?string $invoiceBucket = null;

    public ?string $hasPayments = null;

    public string $rangePreset = 'all';

    public ?string $year = null;

    public ?string $month = null;

    public ?string $from = null;

    public ?string $to = null;

    protected int $perPage = 20;

    public bool $canExport = false;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'reports.membership.view'), 403);

        $this->canExport = PermissionHelper::adminCan($admin, 'reports.membership.export');
    }

    public function updating(string $property): void
    {
        if (in_array($property, [
            'search',
            'status',
            'membershipType',
            'renewalBucket',
            'invoiceBucket',
            'hasPayments',
            'rangePreset',
            'year',
            'month',
            'from',
            'to',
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

    public function updatedMembershipType($value): void
    {
        if ($value === '' || $value === null) {
            $this->membershipType = null;
        }
    }

    public function updatedYear($value): void
    {
        if ($value === '' || $value === null) {
            $this->year = null;
        }
    }

    public function updatedMonth($value): void
    {
        if ($value === '' || $value === null) {
            $this->month = null;
        }
    }

    public function clearFilters(): void
    {
        $this->reset([
            'search',
            'status',
            'membershipType',
            'renewalBucket',
            'invoiceBucket',
            'hasPayments',
            'rangePreset',
            'year',
            'month',
            'from',
            'to',
        ]);

        $this->rangePreset = 'all';
        $this->resetPage();
    }

    /**
     * OOM FIX — redirect to a streaming GET controller instead of returning the
     * file from this Livewire action (Livewire 3 base64-buffers a returned file
     * response into the AJAX payload). The `reports.membership.export` guard is
     * kept here for parity; the target route re-enforces the same permission.
     * Return type MUST be `mixed`: redirect() is rebound to Livewire's Redirector.
     */
    public function exportCsv(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.reports.membership.export.csv', $this->filters());
    }

    public function exportXlsx(): mixed
    {
        abort_unless($this->canExport, 403);

        return redirect()->route('admin.reports.membership.export.xlsx', $this->filters());
    }

    public function render(): View
    {
        $filters = $this->filters();
        $metrics = MembershipReportQuery::metrics();

        $members = MembershipReportQuery::members($filters)
            ->paginate($this->perPage);

        return view('livewire.admin.reports.membership-report', [
            'metrics' => $metrics,
            'members' => $members,
            'statusOptions' => $this->statusOptions(),
            'membershipTypes' => MembershipType::query()->ordered()->get(),
            'renewalBuckets' => $this->renewalBuckets(),
            'invoiceBuckets' => $this->invoiceBuckets(),
            'paymentOptions' => $this->paymentOptions(),
            'rangeOptions' => $this->rangeOptions(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'status' => $this->status,
            'membership_type' => $this->membershipType,
            'renewal_bucket' => $this->renewalBucket,
            'invoice_bucket' => $this->invoiceBucket,
            'has_payments' => $this->hasPayments,
            'range' => $this->rangePreset,
            'year' => $this->year,
            'month' => $this->month,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        return [
            null => __('reports.membership.filters.status_all'),
            'pending' => __('membership.status.pending'),
            'active' => __('membership.status.active'),
            'expired' => __('membership.status.expired'),
            'suspended' => __('membership.status.suspended'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function renewalBuckets(): array
    {
        return [
            null => __('reports.membership.filters.renewal_all'),
            'zero' => __('reports.membership.filters.renewal_none'),
            'one_plus' => __('reports.membership.filters.renewal_one_plus'),
            'two_plus' => __('reports.membership.filters.renewal_two_plus'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function invoiceBuckets(): array
    {
        return [
            null => __('reports.membership.filters.invoices_all'),
            'none' => __('reports.membership.filters.invoices_none'),
            'one_plus' => __('reports.membership.filters.invoices_one_plus'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function paymentOptions(): array
    {
        return [
            null => __('reports.membership.filters.payments_all'),
            'yes' => __('reports.membership.filters.payments_yes'),
            'no' => __('reports.membership.filters.payments_no'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function rangeOptions(): array
    {
        return [
            'all' => __('reports.membership.filters.range_all'),
            'this_month' => __('reports.membership.filters.range_this_month'),
            'this_year' => __('reports.membership.filters.range_this_year'),
            'last_30_days' => __('reports.membership.filters.range_last_30_days'),
            'last_90_days' => __('reports.membership.filters.range_last_90_days'),
            'custom' => __('reports.membership.filters.range_custom'),
        ];
    }
}
