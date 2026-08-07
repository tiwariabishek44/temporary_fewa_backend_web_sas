<?php

namespace App\Livewire\Admin\Remittance;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use App\Services\Remittance\RemittanceService;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Edits the page-header singleton (scope=page). One row per tenant (id=1),
 * holding the intro title/subtitle/address/note shown above the provider grid.
 */
class RemittancePageForm extends Component
{
    use InteractsWithToasts;

    /** @var array<string, mixed> */
    public array $custom_fields = [];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage')) {
            abort(403);
        }

        $page = RemittancePage::singleton();
        $stored = $page->custom_fields ?? [];

        $calendarConfig = DateFieldCalendarConfig::fromSettings();

        foreach ($this->definitions() as $def) {
            if ($def->type !== 'date') {
                continue;
            }
            $bsKey = $def->key.'__bs';
            $bs = $stored[$bsKey] ?? null;
            $stored[$def->key] = [
                'calendar' => $bs !== null ? 'bs' : 'ad',
                'date' => is_string($stored[$def->key] ?? null) ? $stored[$def->key] : '',
                'bs' => is_array($bs) ? $bs : ['y' => '', 'm' => '', 'd' => ''],
            ];
            unset($stored[$bsKey]);

            if (($stored[$def->key]['date'] ?? '') === '' && ! is_array($bs)) {
                $stored[$def->key]['calendar'] = $calendarConfig->defaultCalendar;
            }
        }

        $this->custom_fields = $stored;
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage')) {
            abort(403);
        }

        $this->validate(app(RemittanceService::class)->pageRules());

        app(RemittanceService::class)->savePage(['custom_fields' => $this->custom_fields]);

        $this->toastSuccess(__('remittance.page_saved'));

        $this->redirect(route('admin.remittance.index'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.remittance.remittance-page-form', [
            'definitions' => $this->definitions(),
            'calendarConfig' => DateFieldCalendarConfig::fromSettings(),
        ])->layout('layouts.dashboard');
    }

    /** @return \Illuminate\Support\Collection<int, RemittanceFieldDefinition> */
    private function definitions()
    {
        return RemittanceFieldDefinition::query()
            ->where('scope', 'page')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
