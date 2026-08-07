<?php

namespace App\Livewire\Admin\Loans\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\LoanNotificationRule;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Admin CRUD for the loan reminder schedule.
 *
 * Each rule represents one notification trigger: when to fire relative to an
 * installment's due date (offset_days, signed) and optional recurrence
 * (recurring_every_days, e.g. fire again every 7 days after the initial
 * offset). LoanReminderService loads only active rules each run.
 */
class NotificationRuleManager extends Component
{
    use InteractsWithToasts;

    public ?int $editingId = null;

    public string $stageKey = '';

    public string $labelEn = '';

    public ?string $labelNe = null;

    // Layer B/C (dynamic i18n): KO slot, only rendered + validated when 'ko' is
    // an active language. Persists into the canonical `label` JSON column
    // (surfaced via the `label_ko` generated column). KO is always optional.
    public ?string $labelKo = null;

    public bool $koActive = false;

    public int $offsetDays = -3;

    public ?int $recurringEveryDays = null;

    public bool $isActive = true;

    public int $sortOrder = 100;

    public bool $showForm = false;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'loans.settings.manage'), 403);
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function newRule(): void
    {
        $this->resetForm();
        $this->sortOrder = ((int) LoanNotificationRule::query()->max('sort_order')) + 10;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $rule = LoanNotificationRule::query()->findOrFail($id);

        $this->editingId = $rule->id;
        $this->stageKey = $rule->stage_key;
        $this->labelEn = $rule->label_en;
        $this->labelNe = $rule->label_ne;
        $this->labelKo = $rule->label_ko;
        $this->offsetDays = (int) $rule->offset_days;
        $this->recurringEveryDays = $rule->recurring_every_days !== null ? (int) $rule->recurring_every_days : null;
        $this->isActive = (bool) $rule->is_active;
        $this->sortOrder = (int) $rule->sort_order;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $rules = [
            'stageKey' => [
                'required',
                'alpha_dash',
                'max:80',
                Rule::unique('loan_notification_rules', 'stage_key')->ignore($this->editingId),
            ],
            'labelEn' => ['required', 'string', 'max:160'],
            'labelNe' => ['nullable', 'string', 'max:160'],
            'offsetDays' => ['required', 'integer', 'min:-365', 'max:365'],
            'recurringEveryDays' => ['nullable', 'integer', 'min:1', 'max:365'],
            'isActive' => ['boolean'],
            'sortOrder' => ['integer', 'min:0'],
        ];

        // KO is always optional; validated only when the language is active.
        if ($this->koActive) {
            $rules['labelKo'] = ['nullable', 'string', 'max:160'];
        }

        $validated = $this->validate($rules);

        // Layer B (dynamic i18n): write the canonical `label` JSON map instead of
        // the (now read-only generated) `_en`/`_ne`/`_ko` columns. When KO is
        // inactive, preserve any stored KO value so toggling it off never wipes it.
        $labelKo = $this->koActive
            ? ($validated['labelKo'] ?? null)
            : ($this->editingId !== null
                ? (LoanNotificationRule::query()->find($this->editingId)?->translations('label')['ko'] ?? null)
                : null);

        LoanNotificationRule::query()->updateOrCreate(
            ['id' => $this->editingId],
            [
                'stage_key' => $validated['stageKey'],
                'label' => [
                    'en' => $validated['labelEn'],
                    'ne' => ($validated['labelNe'] ?? null) ?: null,
                    'ko' => $labelKo ?: null,
                ],
                'offset_days' => (int) $validated['offsetDays'],
                'recurring_every_days' => $validated['recurringEveryDays'] !== null ? (int) $validated['recurringEveryDays'] : null,
                'is_active' => (bool) $validated['isActive'],
                'sort_order' => (int) $validated['sortOrder'],
            ],
        );

        $this->toastSuccess(__('loans.settings.rules.saved'));
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $rule = LoanNotificationRule::query()->findOrFail($id);
        $rule->is_active = ! $rule->is_active;
        $rule->save();

        $this->toastSuccess(__('loans.settings.rules.status_updated'));
    }

    public function delete(int $id): void
    {
        $rule = LoanNotificationRule::query()->findOrFail($id);

        // Guard against deleting a live rule mid-day (which would silently drop
        // its reminders). Require deactivation first, mirroring the frequency
        // manager's in-use guard.
        if ($rule->is_active) {
            $this->toastWarning(__('loans.settings.rules.cannot_delete_active'));

            return;
        }

        $rule->delete();
        $this->toastSuccess(__('loans.settings.rules.deleted'));
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->stageKey = '';
        $this->labelEn = '';
        $this->labelNe = null;
        $this->labelKo = null;
        $this->offsetDays = -3;
        $this->recurringEveryDays = null;
        $this->isActive = true;
        $this->sortOrder = 100;
        $this->showForm = false;
        $this->resetErrorBag();
    }

    public function render(): View
    {
        return view('livewire.admin.loans.settings.notification-rule-manager', [
            'rules' => LoanNotificationRule::query()
                ->orderBy('offset_days')
                ->orderBy('sort_order')
                ->get(),
        ])->layout('layouts.dashboard', [
            'title' => __('loans.settings.rules.page_title'),
        ]);
    }
}
