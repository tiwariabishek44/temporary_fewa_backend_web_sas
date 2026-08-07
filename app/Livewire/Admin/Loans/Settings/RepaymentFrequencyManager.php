<?php

namespace App\Livewire\Admin\Loans\Settings;

use App\Models\LoanRepaymentFrequency;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Admin CRUD for the loan repayment frequency catalog.
 *
 * Single-page manager: list + inline create/edit form, mirroring how other
 * simple lookup tables are managed in the admin panel. A frequency is just a
 * (unit, count) pair plus a display label; it's referenced by Loan rows but
 * the loan also snapshots interval_unit/interval_count, so soft-deleting a
 * frequency does not break historical loans.
 */
class RepaymentFrequencyManager extends Component
{
    use InteractsWithToasts;

    public ?int $editingId = null;

    public string $name = '';

    public string $intervalUnit = LoanRepaymentFrequency::UNIT_MONTHS;

    public int $intervalCount = 1;

    public bool $isActive = true;

    public int $sortOrder = 100;

    public bool $showForm = false;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'loans.settings.manage'), 403);
    }

    public function newFrequency(): void
    {
        $this->resetForm();
        $this->sortOrder = ((int) LoanRepaymentFrequency::query()->max('sort_order')) + 10;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $frequency = LoanRepaymentFrequency::query()->findOrFail($id);

        $this->editingId = $frequency->id;
        $this->name = $frequency->name;
        $this->intervalUnit = $frequency->interval_unit;
        $this->intervalCount = (int) $frequency->interval_count;
        $this->isActive = (bool) $frequency->is_active;
        $this->sortOrder = (int) $frequency->sort_order;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'intervalUnit' => ['required', Rule::in(LoanRepaymentFrequency::UNITS)],
            'intervalCount' => ['required', 'integer', 'min:1', 'max:365'],
            'isActive' => ['boolean'],
            'sortOrder' => ['integer', 'min:0'],
        ]);

        // Enforce unique (interval_unit, interval_count) — the DB has a unique
        // constraint, but surface the error cleanly before it hits the driver.
        $duplicate = LoanRepaymentFrequency::query()
            ->where('interval_unit', $validated['intervalUnit'])
            ->where('interval_count', $validated['intervalCount'])
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))
            ->exists();

        if ($duplicate) {
            $this->addError('intervalCount', __('loans.settings.frequencies.duplicate_pair'));

            return;
        }

        LoanRepaymentFrequency::query()->updateOrCreate(
            ['id' => $this->editingId],
            [
                'name' => $validated['name'],
                'interval_unit' => $validated['intervalUnit'],
                'interval_count' => $validated['intervalCount'],
                'is_active' => (bool) $validated['isActive'],
                'sort_order' => (int) $validated['sortOrder'],
            ],
        );

        $this->toastSuccess(__('loans.settings.frequencies.saved'));
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $frequency = LoanRepaymentFrequency::query()->findOrFail($id);
        $frequency->is_active = ! $frequency->is_active;
        $frequency->save();

        $this->toastSuccess(__('loans.settings.frequencies.status_updated'));
    }

    public function delete(int $id): void
    {
        $frequency = LoanRepaymentFrequency::query()->findOrFail($id);

        if ($frequency->loans()->exists()) {
            $this->toastWarning(__('loans.settings.frequencies.cannot_delete_in_use'));

            return;
        }

        $frequency->delete();

        $this->toastSuccess(__('loans.settings.frequencies.deleted'));
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->intervalUnit = LoanRepaymentFrequency::UNIT_MONTHS;
        $this->intervalCount = 1;
        $this->isActive = true;
        $this->sortOrder = 100;
        $this->showForm = false;
        $this->resetErrorBag();
    }

    public function render(): View
    {
        return view('livewire.admin.loans.settings.repayment-frequency-manager', [
            'frequencies' => LoanRepaymentFrequency::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'unitOptions' => [
                LoanRepaymentFrequency::UNIT_DAYS => __('loans.settings.frequencies.unit_days'),
                LoanRepaymentFrequency::UNIT_WEEKS => __('loans.settings.frequencies.unit_weeks'),
                LoanRepaymentFrequency::UNIT_MONTHS => __('loans.settings.frequencies.unit_months'),
            ],
        ])->layout('layouts.dashboard', [
            'title' => __('loans.settings.frequencies.page_title'),
        ]);
    }
}
