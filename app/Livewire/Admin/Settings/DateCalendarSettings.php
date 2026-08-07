<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Support\Forms\CalendarSystem;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DateCalendarSettings extends Component
{
    use InteractsWithToasts;

    public string $defaultCalendar = CalendarSystem::AD;

    public string $bothRenderMode = 'toggle';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'settings.manage'), 403);

        $config = DateFieldCalendarConfig::fromSettings();
        $this->defaultCalendar = $config->defaultCalendar;
        $this->bothRenderMode = $config->bothRenderMode;
    }

    protected function rules(): array
    {
        return [
            'defaultCalendar' => ['required', 'string', 'in:'.implode(',', CalendarSystem::ALL)],
            'bothRenderMode' => ['required', 'string', 'in:'.implode(',', DateFieldCalendarConfig::RENDER_MODES)],
        ];
    }

    public function save(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'settings.manage'), 403);

        $this->validate();

        DateFieldCalendarConfig::save($this->defaultCalendar, $this->bothRenderMode);

        $this->toastSuccess(__('settings.date_calendar.saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.settings.date-calendar-settings');
    }
}
