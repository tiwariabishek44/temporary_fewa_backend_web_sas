<?php

namespace App\Livewire\Admin\Services;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceService;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ServiceForm extends Component
{
    use InteractsWithToasts;

    public ?int $service_category_id = null;

    /** @var array<string, mixed> */
    public array $custom_fields = [];

    #[Locked]
    public ?int $serviceId = null;

    public function mount(?int $serviceId = null): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.manage')) {
            abort(403);
        }

        $calendarConfig = DateFieldCalendarConfig::fromSettings();

        $definitions = ServiceFieldDefinition::query()->get();

        if ($serviceId !== null) {
            $model = Service::find($serviceId);
            if ($model === null) {
                abort(404);
            }
            $this->serviceId = $model->id;
            $this->service_category_id = $model->service_category_id;

            $stored = $model->custom_fields ?? [];

            // Transform stored date values into the structured Livewire buffer shape.
            // Remove raw __bs sibling keys so they are not treated as standalone fields.
            foreach ($definitions as $def) {
                if ($def->type !== 'date') {
                    continue;
                }
                $bsKey = $def->key.'__bs';
                $bs = $stored[$bsKey] ?? null;
                $stored[$def->key] = [
                    'calendar' => $bs !== null ? 'bs' : 'ad',
                    'date'     => is_string($stored[$def->key] ?? null) ? $stored[$def->key] : '',
                    'bs'       => is_array($bs) ? $bs : ['y' => '', 'm' => '', 'd' => ''],
                ];
                unset($stored[$bsKey]);
            }

            $this->custom_fields = $stored;
        } else {
            // For create, seed empty structured value per date field.
            $fields = [];
            foreach ($definitions as $def) {
                if ($def->type === 'date') {
                    $fields[$def->key] = [
                        'calendar' => $calendarConfig->defaultCalendar,
                        'date'     => '',
                        'bs'       => ['y' => '', 'm' => '', 'd' => ''],
                    ];
                }
            }
            $this->custom_fields = $fields;
        }
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.manage')) {
            abort(403);
        }

        $this->service_category_id = $this->service_category_id ?: null;

        $rules = app(ServiceService::class)->rules();

        $this->validate($rules);

        $existing = $this->serviceId !== null ? Service::find($this->serviceId) : null;

        app(ServiceService::class)->save([
            'service_category_id' => $this->service_category_id,
            'custom_fields' => $this->custom_fields,
        ], $existing);

        $this->toastSuccess(__('services.service_saved'));

        $this->redirect(route('admin.services.manage'), navigate: true);
    }

    public function delete(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.manage')) {
            abort(403);
        }

        if ($this->serviceId === null) {
            return;
        }

        $model = Service::find($this->serviceId);
        if ($model === null) {
            return;
        }

        $model->delete();

        $this->toastSuccess(__('services.service_deleted'));

        $this->redirect(route('admin.services.manage'), navigate: true);
    }

    public function render(): View
    {
        $definitions = ServiceFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.services.service-form', [
            'definitions'    => $definitions,
            'categories'     => $categories,
            'calendarConfig' => DateFieldCalendarConfig::fromSettings(),
        ])->layout('layouts.dashboard');
    }
}
