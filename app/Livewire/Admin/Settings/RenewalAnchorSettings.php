<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Support\Calendar\RenewalAnchor;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Admin editor for the global renewal-date anchor policy. Mirrors the pattern of
 * DateCalendarSettings: hydrate from the RenewalAnchor value object on mount,
 * validate, then delegate persistence back to RenewalAnchor::save().
 *
 * Anchor changes apply to NEW terms/renewals only; existing terms are never
 * re-anchored.
 */
class RenewalAnchorSettings extends Component
{
    use InteractsWithToasts;

    public string $policy = RenewalAnchor::POLICY_ROLLING;

    public ?int $fixedMonth = null;

    public ?int $fixedDay = null;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'settings.manage'), 403);

        $anchor = RenewalAnchor::fromSettings();
        $this->policy = $anchor->policy;
        $this->fixedMonth = $anchor->month;
        $this->fixedDay = $anchor->day;
    }

    protected function rules(): array
    {
        $isFixed = $this->policy === RenewalAnchor::POLICY_FIXED_DATE;

        return [
            'policy' => ['required', 'string', 'in:'.implode(',', RenewalAnchor::POLICIES)],
            'fixedMonth' => [$isFixed ? 'required' : 'nullable', 'integer', 'min:1', 'max:12'],
            'fixedDay' => [$isFixed ? 'required' : 'nullable', 'integer', 'min:1', 'max:31'],
        ];
    }

    public function save(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'settings.manage'), 403);

        $this->validate();

        RenewalAnchor::save($this->policy, $this->fixedMonth, $this->fixedDay);

        // Reflect the normalized/cleared values back into the form.
        $anchor = RenewalAnchor::fromSettings();
        $this->policy = $anchor->policy;
        $this->fixedMonth = $anchor->month;
        $this->fixedDay = $anchor->day;

        $this->toastSuccess(__('settings.renewal_anchor.saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.settings.renewal-anchor-settings');
    }
}
