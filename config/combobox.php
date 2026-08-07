<?php

use App\Models\Company;
use App\Models\Generic;
use App\Models\Therapeutic;
use App\Services\Medicines\CompanyService;
use App\Services\Medicines\GenericService;

/*
|--------------------------------------------------------------------------
| Combobox sources
|--------------------------------------------------------------------------
|
| Registry for <x-admin.combobox source="..."> (see
| resources/views/components/admin/combobox.blade.php).
|
| The `source` key travels through Livewire state, which the browser can
| tamper with — so a combobox may ONLY ever touch a model named here. Never
| accept a model class-string from the component's public props.
|
| Each source:
|   model          Eloquent model queried for options.
|   label_column   Column rendered as the option label (and matched on create).
|   search_columns Columns the typed term is LIKE-matched against.
|   scope          Extra where() constraints applied to every query.
|   order_by       Column the option list is ordered by.
|   limit          Max options in the dropdown.
|   guard          Auth guard whose user must hold `permission` (default: admin).
|   permission     Permission required to search AND create. null = no gate.
|   create         null → not creatable. Otherwise:
|                    service    optional class with `create(array $data): Model`
|                               (use it when slug/uniqueness logic lives there).
|                    attributes extra attributes merged into the new row.
|
| Adding a source is append-only — Wave-1 tracks add `medicine_unit`,
| `business_category`, … here rather than editing the component.
*/

return [

    'sources' => [

        'medicine_company' => [
            'model' => Company::class,
            'label_column' => 'name',
            'search_columns' => ['name'],
            'scope' => ['is_active' => true],
            'order_by' => 'name',
            'limit' => 15,
            'guard' => 'admin',
            'permission' => 'medicines.manage',
            'create' => [
                'service' => CompanyService::class,
                'attributes' => ['is_active' => true],
            ],
        ],

        'medicine_generic' => [
            'model' => Generic::class,
            'label_column' => 'name',
            'search_columns' => ['name'],
            'scope' => ['is_active' => true],
            'order_by' => 'name',
            'limit' => 15,
            'guard' => 'admin',
            'permission' => 'medicines.manage',
            'create' => [
                'service' => GenericService::class,
                'attributes' => ['is_active' => true],
            ],
        ],

        // No `create`, unlike the two sources above: `therapeutics.systemic_id`
        // is a required FK with no default (see
        // 2026_05_15_120200_create_therapeutics_table.php), and the combobox's
        // generic create flow only ever collects `label_column` + these static
        // `attributes` — it has no way to prompt for a systemic. Wiring
        // TherapeuticService::create() through here would 500 (1364 "Field
        // 'systemic_id' doesn't have a default value") on the very first
        // "+ Create new" click. Confirmed against DimsImporterTest et al.:
        // Company/Generic have no such second required FK, which is why they
        // ARE creatable through this component unmodified.
        'medicine_therapeutic' => [
            'model' => Therapeutic::class,
            'label_column' => 'name',
            'search_columns' => ['name'],
            'scope' => ['is_active' => true],
            'order_by' => 'name',
            'limit' => 15,
            'guard' => 'admin',
            'permission' => 'medicines.manage',
            'create' => null,
        ],

    ],

];
