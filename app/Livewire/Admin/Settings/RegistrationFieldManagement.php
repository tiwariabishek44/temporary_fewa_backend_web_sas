<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\RegistrationField;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Forms\CalendarSystem;
use App\Support\Permissions\PermissionHelper;
use App\Support\Registration\FieldValidator;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Tenant-admin editor for the membership registration form fields.
 *
 * This is the tenant-scoped counterpart of the registration-field section of
 * the superadmin `Superadmin\Tenants\MemberTypesTab`. It runs inside the
 * AMBIENT tenant context (a tenant-admin request already has the tenant DB as
 * the default connection), so — unlike the superadmin version — there is NO
 * `Tenant $tenant` prop and NO `$tenant->run(...)` wrapping: every model query
 * hits the current (tenant) connection directly.
 *
 * ## Parity + i18n safety
 *
 * The pre-2026-06-12 tenant editor (retired in 7e28d1d5, moved to superadmin)
 * predates three schema changes and is NOT safe to revert:
 *   - 94a5e44e — `registration_fields` labels became hybrid JSON i18n
 *     (`label`/`placeholder`/`help_text` are canonical JSON columns with
 *     STORED-generated `_en`/`_ne` suffix columns);
 *   - d58dc2eb — a `file` field type was added;
 *   - e0a4abd4 — a cross-applicant file-field IDOR was closed.
 *
 * So this is a FRESH component that mirrors the current superadmin logic:
 *   - field create/update payloads are built by the shared
 *     {@see FieldValidator} — the exact validator + i18n mapping the superadmin
 *     editor uses — so labels always persist as valid hybrid JSON, never plain
 *     strings, and every field type (incl. `file`/`date`) is supported;
 *   - per-membership-type requirement assignment is written ONLY through
 *     {@see RegistrationFieldService::setForMembershipTypes} — the single writer
 *     of `for_membership_type_ids`; no second write path is introduced.
 *
 * ## Gating
 *
 * The whole `/admin/settings` page is behind `admin.permission:settings.manage`.
 * Because this component is also directly test-mountable (and to defend against
 * any future nesting change) the same permission is re-checked in `mount()` and
 * at the top of every mutating action.
 *
 * ## Two sub-tabs (see the `settings.registration_fields.tabs` lang block)
 *   - `fields`       — CRUD of field DEFINITIONS (code, type, labels,
 *                      placeholders, help text, per-type options).
 *   - `requirements` — the field × membership-type requirements matrix (toggle
 *                      which membership types must answer each field).
 */
class RegistrationFieldManagement extends Component
{
    use InteractsWithToasts;

    /** Active sub-tab: 'fields' | 'requirements'. */
    public string $activeTab = 'fields';

    /**
     * All tenant registration fields (active + inactive) for the definitions
     * list and the requirements matrix. Each row:
     * {id, code, field_type, label_en, label_ne, is_active, applies_to:int[]}.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $registrationFields = [];

    /**
     * All tenant membership types for the requirements-matrix columns.
     * Each row: {id, code, name_en, name_ne, is_active}.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $membershipTypes = [];

    /**
     * Working copy for the "create a new field" sub-form.
     *
     * @var array<string, mixed>
     */
    public array $newRegistrationField = [];

    /**
     * Id of the field currently being edited (null when not editing).
     */
    public ?int $editingFieldId = null;

    /**
     * Working copy for the "edit an existing field" sub-form.
     *
     * @var array<string, mixed>
     */
    public array $editingField = [];

    public function mount(): void
    {
        $this->guardManage();

        $this->newRegistrationField = $this->blankRegistrationField();
        $this->loadMembershipTypes();
        $this->loadRegistrationFields();
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['fields', 'requirements'], true) ? $tab : 'fields';
    }

    // ---- Create -----------------------------------------------------------

    /**
     * Keep the new-field option sub-repeater in sync with the chosen field type
     * (mirrors MemberTypesTab::updatedNewRegistrationFieldFieldType).
     */
    public function updatedNewRegistrationFieldFieldType(string $type): void
    {
        $this->newRegistrationField['options'] = $this->defaultOptionsForType($type);
    }

    /** Append a blank option to the new-field option sub-repeater. */
    public function addRegistrationFieldOption(): void
    {
        if (! is_array($this->newRegistrationField['options'] ?? null) || isset($this->newRegistrationField['options']['level'])) {
            $this->newRegistrationField['options'] = [];
        }

        $this->newRegistrationField['options'][] = ['value' => '', 'label_en' => '', 'label_ne' => ''];
    }

    public function removeRegistrationFieldOption(int $optionIndex): void
    {
        if (! isset($this->newRegistrationField['options'][$optionIndex])) {
            return;
        }

        unset($this->newRegistrationField['options'][$optionIndex]);
        $this->newRegistrationField['options'] = array_values($this->newRegistrationField['options']);
    }

    /**
     * Create a new registration field. Order is appended to the end (max+10).
     * All validation + the i18n label mapping run through the shared
     * FieldValidator, so a created field is byte-identical to one made in the
     * superadmin editor. New fields start unassigned; use the requirements
     * matrix to attach them to membership types.
     */
    public function createRegistrationField(): void
    {
        $this->guardManage();

        if (! $this->passesTypeSpecificPreChecks($this->newRegistrationField, 'newRegistrationField')) {
            return;
        }

        try {
            $payload = app(FieldValidator::class)->validate($this->newRegistrationField);
            $payload['order_index'] = (int) RegistrationField::query()->max('order_index') + 10;

            RegistrationField::query()->create($payload);
        } catch (ValidationException $e) {
            $this->mergeValidatorErrors($e, 'newRegistrationField');

            return;
        }

        $this->newRegistrationField = $this->blankRegistrationField();
        $this->loadRegistrationFields();
        $this->toastSuccess(__('settings.registration_fields.created'));
    }

    // ---- Edit -------------------------------------------------------------

    /**
     * Load an existing field definition into the edit sub-form.
     */
    public function editRegistrationField(int $fieldId): void
    {
        $this->guardManage();

        $field = RegistrationField::query()->find($fieldId);

        if ($field === null) {
            $this->toastError(__('settings.registration_fields.not_found'));

            return;
        }

        $this->editingFieldId = $field->id;
        $this->editingField = [
            'id' => $field->id,
            'code' => $field->code,
            'field_type' => $field->field_type,
            'label_en' => (string) $field->label_en,
            'label_ne' => $field->label_ne,
            'placeholder_en' => $field->placeholder_en,
            'placeholder_ne' => $field->placeholder_ne,
            'help_text_en' => $field->help_text_en,
            'help_text_ne' => $field->help_text_ne,
            'options' => $this->normalizeLoadedOptions($field->field_type, $field->options),
            'validation_rules' => $field->validation_rules ?? [],
            'is_active' => (bool) $field->is_active,
        ];
    }

    public function updatedEditingFieldFieldType(string $type): void
    {
        $this->editingField['options'] = $this->defaultOptionsForType($type);
    }

    public function addEditingFieldOption(): void
    {
        if (! is_array($this->editingField['options'] ?? null) || isset($this->editingField['options']['level'])) {
            $this->editingField['options'] = [];
        }

        $this->editingField['options'][] = ['value' => '', 'label_en' => '', 'label_ne' => ''];
    }

    public function removeEditingFieldOption(int $optionIndex): void
    {
        if (! isset($this->editingField['options'][$optionIndex])) {
            return;
        }

        unset($this->editingField['options'][$optionIndex]);
        $this->editingField['options'] = array_values($this->editingField['options']);
    }

    public function cancelEditRegistrationField(): void
    {
        $this->editingFieldId = null;
        $this->editingField = [];
        $this->resetValidation();
    }

    /**
     * Persist edits to the field being edited. Validation + i18n label mapping
     * go through the same FieldValidator as create (the `id` is carried so the
     * code-uniqueness rule ignores this row).
     */
    public function updateRegistrationField(): void
    {
        $this->guardManage();

        if ($this->editingFieldId === null) {
            return;
        }

        if (! $this->passesTypeSpecificPreChecks($this->editingField, 'editingField')) {
            return;
        }

        try {
            $field = RegistrationField::query()->findOrFail($this->editingFieldId);

            $working = $this->editingField;
            $working['id'] = $field->id;

            $payload = app(FieldValidator::class)->validate($working);

            $field->update($payload);
        } catch (ValidationException $e) {
            $this->mergeValidatorErrors($e, 'editingField');

            return;
        }

        $this->cancelEditRegistrationField();
        $this->loadRegistrationFields();
        $this->toastSuccess(__('settings.registration_fields.saved'));
    }

    // ---- Activate / delete ------------------------------------------------

    public function toggleRegistrationFieldActive(int $fieldId): void
    {
        $this->guardManage();

        $field = RegistrationField::query()->find($fieldId);

        if ($field === null) {
            return;
        }

        $field->update(['is_active' => ! $field->is_active]);

        $this->loadRegistrationFields();
        $this->toastSuccess(__('settings.registration_fields.toggled'));
    }

    /**
     * Delete a field definition. Blocked when the field already has submitted
     * answers (deactivate instead) so historical submissions are never orphaned.
     */
    public function deleteRegistrationField(int $fieldId): void
    {
        $this->guardManage();

        $field = RegistrationField::query()->find($fieldId);

        if ($field === null) {
            return;
        }

        if ($field->requestFieldValues()->exists()) {
            $this->toastError(__('settings.registration_fields.delete_blocked'));

            return;
        }

        if ($this->editingFieldId === $field->id) {
            $this->cancelEditRegistrationField();
        }

        $field->delete();
        $this->loadRegistrationFields();
        $this->toastSuccess(__('settings.registration_fields.deleted'));
    }

    // ---- Requirements matrix ---------------------------------------------

    /**
     * Toggle whether a field is required for a given membership type. Reads the
     * field's current `for_membership_type_ids`, adds/removes this membership
     * type, and delegates the write to the single-writer service — which dedupes
     * but preserves every OTHER type's assignment on this field. Only the given
     * membership type's requirement for this field changes.
     */
    public function toggleRegistrationField(int $fieldId, int $membershipTypeId): void
    {
        $this->guardManage();

        if ($membershipTypeId <= 0) {
            return;
        }

        $field = RegistrationField::query()->find($fieldId);

        if ($field === null) {
            return;
        }

        $ids = array_map('intval', $field->for_membership_type_ids ?? []);

        if (in_array($membershipTypeId, $ids, true)) {
            $ids = array_values(array_filter($ids, fn (int $id): bool => $id !== $membershipTypeId));
        } else {
            $ids[] = $membershipTypeId;
        }

        app(RegistrationFieldService::class)->setForMembershipTypes($field, $ids);

        $this->loadRegistrationFields();
    }

    // ---- Loaders ----------------------------------------------------------

    private function loadRegistrationFields(): void
    {
        $this->registrationFields = app(RegistrationFieldService::class)
            ->fields(includeInactive: true)
            ->map(fn (RegistrationField $field): array => [
                'id' => $field->id,
                'code' => $field->code,
                'field_type' => $field->field_type,
                'label_en' => $field->label_en,
                'label_ne' => $field->label_ne,
                'is_active' => (bool) $field->is_active,
                'applies_to' => array_map('intval', $field->for_membership_type_ids ?? []),
            ])
            ->values()
            ->all();
    }

    private function loadMembershipTypes(): void
    {
        $this->membershipTypes = app(RegistrationFieldService::class)
            ->membershipTypes(includeInactive: true)
            ->map(fn ($type): array => [
                'id' => $type->id,
                'code' => $type->code,
                'name_en' => $type->name_en,
                'name_ne' => $type->name_ne,
                'is_active' => (bool) $type->is_active,
            ])
            ->values()
            ->all();
    }

    // ---- Helpers ----------------------------------------------------------

    /**
     * Default `options` payload for a freshly selected field type. Mirrors
     * MemberTypesTab::updatedNewRegistrationFieldFieldType.
     *
     * @return array<string, mixed>
     */
    private function defaultOptionsForType(string $type): array
    {
        return match (true) {
            $type === RegistrationField::TYPE_LOCATION => ['level' => RegistrationField::LOCATION_LEVEL_DISTRICT],
            $type === RegistrationField::TYPE_DATE => ['allowed_calendars' => []],
            $type === RegistrationField::TYPE_FILE => [
                'accept' => FieldValidator::DEFAULT_FILE_ACCEPT,
                'max_kb' => FieldValidator::DEFAULT_FILE_MAX_KB,
                'multiple' => false,
            ],
            default => [],
        };
    }

    /**
     * Coerce a persisted `options` value into the shape the edit form expects
     * for the given field type, so the sub-repeaters never trip on a missing key.
     *
     * @param  mixed  $options
     * @return array<string, mixed>|array<int, array<string, mixed>>
     */
    private function normalizeLoadedOptions(string $type, $options): array
    {
        if ($type === RegistrationField::TYPE_LOCATION) {
            return ['level' => (is_array($options) ? ($options['level'] ?? null) : null) ?: RegistrationField::LOCATION_LEVEL_DISTRICT];
        }

        if ($type === RegistrationField::TYPE_DATE) {
            $calendars = is_array($options) && is_array($options['allowed_calendars'] ?? null)
                ? array_values($options['allowed_calendars'])
                : [];

            return ['allowed_calendars' => $calendars];
        }

        if ($type === RegistrationField::TYPE_FILE) {
            $options = is_array($options) ? $options : [];

            return [
                'accept' => is_array($options['accept'] ?? null) ? array_values($options['accept']) : FieldValidator::DEFAULT_FILE_ACCEPT,
                'max_kb' => isset($options['max_kb']) ? (int) $options['max_kb'] : FieldValidator::DEFAULT_FILE_MAX_KB,
                'multiple' => (bool) ($options['multiple'] ?? false),
            ];
        }

        if (in_array($type, [RegistrationField::TYPE_SELECT, RegistrationField::TYPE_RADIO, RegistrationField::TYPE_CHECKBOX], true)) {
            return is_array($options) ? array_values($options) : [];
        }

        return [];
    }

    /**
     * Type-specific inline pre-checks (date calendars, file accept) that produce
     * a friendlier, options.*-keyed message than the raw FieldValidator would.
     * Mirrors MemberTypesTab::createRegistrationField.
     *
     * @param  array<string, mixed>  $field
     */
    private function passesTypeSpecificPreChecks(array $field, string $bagPrefix): bool
    {
        $type = $field['field_type'] ?? '';

        if ($type === RegistrationField::TYPE_DATE) {
            $calendars = $field['options']['allowed_calendars'] ?? [];
            $invalid = array_diff((array) $calendars, CalendarSystem::ALL);
            if (! empty($invalid)) {
                $this->addError($bagPrefix.'.options.allowed_calendars', __('settings.registration_fields.validation.allowed_calendars', ['list' => implode(', ', CalendarSystem::ALL)]));

                return false;
            }
        }

        if ($type === RegistrationField::TYPE_FILE) {
            $accept = array_filter((array) ($field['options']['accept'] ?? []));
            if (empty($accept)) {
                $this->addError($bagPrefix.'.options.accept', __('settings.registration_fields.validation.accept_required'));

                return false;
            }
        }

        return true;
    }

    /**
     * Re-key the validator's `field.*` messages under the sub-form prefix so the
     * form's `@error` directives surface them inline.
     */
    private function mergeValidatorErrors(ValidationException $e, string $bagPrefix): void
    {
        $bag = $this->getErrorBag();

        foreach ($e->errors() as $key => $messages) {
            foreach ((array) $messages as $message) {
                $bag->add($bagPrefix.'.'.$key, $message);
            }
        }

        $this->setErrorBag($bag);
    }

    /**
     * @return array<string, mixed>
     */
    private function blankRegistrationField(): array
    {
        return [
            'id' => null,
            'code' => '',
            'field_type' => RegistrationField::TYPE_TEXT,
            'label_en' => '',
            'label_ne' => null,
            'placeholder_en' => null,
            'placeholder_ne' => null,
            'help_text_en' => null,
            'help_text_ne' => null,
            'options' => [],
            'validation_rules' => [],
            'is_active' => true,
        ];
    }

    private function guardManage(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'settings.manage'), 403);
    }

    public function render(): View
    {
        return view('livewire.admin.settings.registration-field-management', [
            'fieldTypes' => RegistrationField::FIELD_TYPES,
        ]);
    }
}
