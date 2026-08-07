<?php

namespace App\Livewire\Admin\Accounting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountingTransaction;
use App\Models\AppSetting;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings as SettingsFacade;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

/**
 * Single-page settings form: fiscal year start, mirror toggle, dashboard
 * chart range, expense receipt threshold. Backfill action is provided
 * inline; runs the artisan command synchronously and reports the result.
 */
class Settings extends Component
{
    use InteractsWithToasts;

    public int $fiscal_year_start_month = 7;

    public bool $include_membership_income = true;

    public int $dashboard_chart_months = 12;

    public bool $require_receipt_enabled = false;

    public int $receipt_threshold_npr = 0;

    public ?string $backfillReport = null;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $this->fiscal_year_start_month = (int) SettingsFacade::get('accounting.fiscal_year_start_month', 7);
        $this->include_membership_income = (bool) SettingsFacade::get('accounting.include_membership_income', true);
        $this->dashboard_chart_months = (int) SettingsFacade::get('accounting.dashboard_chart_months', 12);

        $threshold = (int) SettingsFacade::get('accounting.receipt_threshold_npr', 0);
        $this->receipt_threshold_npr = max(0, $threshold);
        $this->require_receipt_enabled = $this->receipt_threshold_npr > 0;
    }

    public function save(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $this->validate([
            'fiscal_year_start_month' => 'required|integer|min:1|max:12',
            'include_membership_income' => 'boolean',
            'dashboard_chart_months' => 'required|integer|in:3,6,12,24',
            'require_receipt_enabled' => 'boolean',
            'receipt_threshold_npr' => 'integer|min:0|max:99999999',
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'accounting.fiscal_year_start_month'],
            ['value_int' => $this->fiscal_year_start_month, 'value_string' => null, 'value_bool' => null, 'value_json' => null]
        );

        AppSetting::query()->updateOrCreate(
            ['key' => 'accounting.include_membership_income'],
            ['value_bool' => $this->include_membership_income, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );

        AppSetting::query()->updateOrCreate(
            ['key' => 'accounting.dashboard_chart_months'],
            ['value_int' => $this->dashboard_chart_months, 'value_string' => null, 'value_bool' => null, 'value_json' => null]
        );

        $effectiveThreshold = $this->require_receipt_enabled ? $this->receipt_threshold_npr : 0;
        AppSetting::query()->updateOrCreate(
            ['key' => 'accounting.receipt_threshold_npr'],
            ['value_int' => $effectiveThreshold, 'value_string' => null, 'value_bool' => null, 'value_json' => null]
        );

        SettingsFacade::flushCache();

        $this->toastSuccess(__('accounting.settings.saved'));
    }

    public function rerunBackfill(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        try {
            $params = [];
            if (function_exists('tenant') && tenant() !== null) {
                $params['--tenant'] = (string) tenant()->getTenantKey();
            }

            $exit = Artisan::call('accounting:backfill-membership-income', $params);
            $this->backfillReport = trim((string) Artisan::output());
            if ($exit !== 0) {
                $this->toastWarning('Backfill returned non-zero exit code.');

                return;
            }
        } catch (\Throwable $e) {
            $this->toastError($e->getMessage());

            return;
        }

        $this->toastSuccess(__('accounting.settings.backfill_complete'));
    }

    public function render(): View
    {
        return view('livewire.admin.accounting.settings', [
            'mirroredCount' => AccountingTransaction::query()
                ->where('source', AccountingTransaction::SOURCE_MEMBERSHIP_PAYMENT)
                ->whereNull('voided_at')
                ->count(),
            'monthOptions' => $this->monthOptions(),
            'chartMonthOptions' => [3 => '3', 6 => '6', 12 => '12', 24 => '24'],
        ])->layout('layouts.dashboard', ['title' => __('accounting.settings.title')]);
    }

    /**
     * @return array<int, string>
     */
    private function monthOptions(): array
    {
        return [
            1 => 'January (Magh / Falgun)',
            2 => 'February (Falgun / Chaitra)',
            3 => 'March (Chaitra / Baishakh)',
            4 => 'April (Baishakh / Jeth)',
            5 => 'May (Jeth / Asar)',
            6 => 'June (Asar / Shrawan)',
            7 => 'July (Shrawan / Bhadra)',
            8 => 'August (Bhadra / Ashwin)',
            9 => 'September (Ashwin / Kartik)',
            10 => 'October (Kartik / Mangsir)',
            11 => 'November (Mangsir / Push)',
            12 => 'December (Push / Magh)',
        ];
    }
}
