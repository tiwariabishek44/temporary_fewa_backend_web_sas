<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\DocumentType;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\RegistrationField;
use App\Models\Tenant;
use App\Services\Documents\RequirementService;
use App\Services\MemberTypes\MemberTypeService;
use App\Services\Registration\RegistrationFieldService;
use App\Support\Documents\RequirementValidator;
use App\Support\Forms\CalendarSystem;
use App\Support\MemberTypes\FieldSchemaValidator;
use App\Support\Registration\FieldValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Superadmin child tab: list + CRUD member TYPES (identity only) for one tenant.
 *
 * All tenant data lives in the tenant DB; every read/write is wrapped in
 * `$this->tenant->run(...)` with a try/catch(\Throwable) that flashes
 * `member_types_error` on failure (mirrors TenantDetail::loadThemeTab). The
 * actual persistence is delegated to MemberTypeService, which runs in the
 * already-initialized tenant connection.
 *
 * When the type's mode is CURATED, the form also exposes a per-entry field-schema
 * builder (add/edit/reorder/remove fields, with a sub-repeater of options for
 * select fields). The working copy lives in $fieldSchema and is validated +
 * normalized by FieldSchemaValidator before being written to
 * member_types.field_schema. Registration-mode types do NOT use field_schema
 * (it is nulled on save).
 *
 * For a SAVED registration type that already has a backing membership type, the
 * form additionally exposes two intake-config sections: assign/unassign +
 * create registration_fields (RegistrationFieldService) and assign/unassign +
 * create document_types (RequirementService). Both are gated on the type being
 * saved with a membership_type_id; the services stay the single writers of each
 * table's for_membership_type_ids.
 *
 * Registration mode can either LINK an existing membership_type via the dropdown
 * (membershipSource=link) or CREATE a new backing membership_type inline
 * (membershipSource=create) from the mt_* fields. The membership_type creation
 * and the "types-aware" settings flip (membership.has_types /
 * membership.default_type_id) are both delegated to MemberTypeService so the
 * service stays the single writer.
 *
 * Out of scope here (later tasks): registration field/document management.
 */
class MemberTypesTab extends Component
{
    /** Registration backing-type sources. */
    public const SOURCE_LINK = 'link';

    public const SOURCE_CREATE = 'create';

    public Tenant $tenant;

    /** @var array<int, array<string, mixed>> */
    public array $types = [];

    /** @var array<int, array{id: int, label: string}> */
    public array $membershipTypeOptions = [];

    // ---- Create/edit form state -------------------------------------------
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name_en = '';

    public string $name_ne = '';

    public string $mode = MemberType::MODE_CURATED;

    /**
     * For registration mode: whether the backing membership type is an existing
     * one (`link`) or a brand-new one created inline (`create`). Ignored in
     * curated mode.
     */
    public string $membershipSource = self::SOURCE_LINK;

    public ?int $membershipTypeId = null;

    // ---- Inline "create new" membership-type fields (registration mode) -----
    // Mirror the columns TypeForm exposes, plus period_months (which TypeForm
    // omits — DB default 12). Only consumed when membershipSource === 'create'.
    public string $mt_code_numeric = '';

    public string $mt_name_en = '';

    public string $mt_name_ne = '';

    public float $mt_default_renewal_charge = 0.0;

    public ?float $mt_registration_fee = null;

    public int $mt_period_months = 12;

    public string $mt_payment_mode = 'paid';

    public bool $mt_auto_approve = false;

    public bool $mt_is_lifetime = false;

    public ?string $icon = null;

    public ?string $color_token = null;

    public ?int $order_index = null;

    public bool $is_active = true;

    public bool $public_visible = true;

    public string $description_en = '';

    public string $description_ne = '';

    /**
     * Working copy of the CURATED type's per-entry field schema. Each row is
     * `{slug, label_en, label_ne, type, required, public_visible, order, options}`.
     * `options` is an array of `{value, label_en, label_ne}` for select fields,
     * null otherwise. Loaded from the type's field_schema on edit, reset to []
     * on new, validated/normalized by FieldSchemaValidator on save.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $fieldSchema = [];

    /**
     * All tenant registration_fields, each flagged with whether it currently
     * applies to the membership type backing the registration member type being
     * edited. Loaded only for saved registration types (see editType +
     * loadRegistrationFields); empty otherwise.
     *
     * Each row: {id, code, field_type, label_en, label_ne, is_active, applies}.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $registrationFields = [];

    /**
     * Working copy for the "create a new registration field" sub-form. Mirrors
     * RegistrationFieldManagement::blankField (minus for_membership_type_ids —
     * the new field is auto-assigned to the current type on create).
     *
     * @var array<string, mixed>
     */
    public array $newRegistrationField = [];

    /**
     * All tenant document_types, each flagged with whether it currently applies
     * to the membership type backing the registration member type being edited.
     * Loaded only for saved registration types (see editType +
     * loadRequiredDocuments); empty otherwise.
     *
     * Each row: {id, code, name_en, name_ne, allowed_mime, max_size_kb,
     * is_active, applies}.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $requiredDocuments = [];

    /**
     * Working copy for the "create a new document type" sub-form. Mirrors
     * DocumentManagement::blankDocument (minus for_membership_type_ids — the new
     * document is auto-assigned to the current type on create). allowed_mime is
     * a comma-separated STRING here (mapped to/from the array column).
     *
     * @var array<string, mixed>
     */
    public array $newDocument = [];

    public function mount(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->loadTypes();
    }

    /**
     * Hydrate the type list + the membership-type dropdown options from the
     * tenant DB. Flashes an error and leaves state empty if the tenant DB is
     * unreachable (mirrors loadThemeTab).
     */
    public function loadTypes(): void
    {
        try {
            [$types, $membershipTypes] = $this->tenant->run(function (): array {
                return [
                    MemberType::ordered()->get()->toArray(),
                    MembershipType::query()
                        ->orderBy('order_index')
                        ->orderBy('name_en')
                        ->get(['id', 'name_en'])
                        ->map(fn (MembershipType $t): array => ['id' => $t->id, 'label' => $t->name_en])
                        ->all(),
                ];
            });

            $this->types = $types;
            $this->membershipTypeOptions = $membershipTypes;
        } catch (\Throwable $e) {
            $this->types = [];
            $this->membershipTypeOptions = [];
            session()->flash('member_types_error', 'Could not access tenant database: '.$e->getMessage());
        }
    }

    public function startCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    // ---- Curated field-schema builder -------------------------------------
    //
    // These methods mutate the in-memory $fieldSchema working copy only; nothing
    // is persisted until saveType() validates + writes member_types.field_schema.
    // The pattern mirrors BusinessDirectory\FieldsConfig's option repeater:
    // array_values() re-keys after removals so Livewire's diffing doesn't leave
    // gaps, and `order` is kept in sync with array position.

    /**
     * Append a blank field row. `order` is set to the next position; it is also
     * re-derived from array position on save, so it's purely a display hint here.
     */
    public function addField(): void
    {
        $this->fieldSchema[] = [
            'slug' => '',
            'label_en' => '',
            'label_ne' => '',
            'type' => FieldSchemaValidator::TYPES[0],
            'required' => false,
            'public_visible' => true,
            'order' => count($this->fieldSchema),
            'options' => null,
        ];
    }

    public function removeField(int $index): void
    {
        unset($this->fieldSchema[$index]);
        $this->fieldSchema = array_values($this->fieldSchema);
        $this->resyncFieldOrder();
    }

    public function moveFieldUp(int $index): void
    {
        $this->swapField($index, $index - 1);
    }

    public function moveFieldDown(int $index): void
    {
        $this->swapField($index, $index + 1);
    }

    /**
     * Persist an explicit drag-and-drop ordering of the working copy. Receives
     * the field row indexes in their new visual order and rebuilds $fieldSchema
     * accordingly (mirrors FieldsConfig::reorder, but on the in-memory array
     * rather than DB rows). Unknown/duplicate indexes are ignored.
     *
     * @param  array<int, int|string>  $orderedIndexes
     */
    public function reorderFields(array $orderedIndexes): void
    {
        $reordered = [];
        $seen = [];

        foreach ($orderedIndexes as $idx) {
            $idx = (int) $idx;
            if (isset($this->fieldSchema[$idx]) && ! isset($seen[$idx])) {
                $reordered[] = $this->fieldSchema[$idx];
                $seen[$idx] = true;
            }
        }

        // Append any rows the client didn't account for, so nothing is dropped.
        foreach ($this->fieldSchema as $idx => $field) {
            if (! isset($seen[$idx])) {
                $reordered[] = $field;
            }
        }

        $this->fieldSchema = $reordered;
        $this->resyncFieldOrder();
    }

    /** Append a blank option to a select field's option sub-repeater. */
    public function addFieldOption(int $fieldIndex): void
    {
        if (! isset($this->fieldSchema[$fieldIndex])) {
            return;
        }

        if (! is_array($this->fieldSchema[$fieldIndex]['options'] ?? null)) {
            $this->fieldSchema[$fieldIndex]['options'] = [];
        }

        $this->fieldSchema[$fieldIndex]['options'][] = [
            'value' => '',
            'label_en' => '',
            'label_ne' => '',
        ];
    }

    public function removeFieldOption(int $fieldIndex, int $optionIndex): void
    {
        if (! isset($this->fieldSchema[$fieldIndex]['options'][$optionIndex])) {
            return;
        }

        unset($this->fieldSchema[$fieldIndex]['options'][$optionIndex]);
        $this->fieldSchema[$fieldIndex]['options'] = array_values($this->fieldSchema[$fieldIndex]['options']);
    }

    /**
     * Swap two field rows by index. No-op at the list boundaries or on an
     * unknown index.
     */
    private function swapField(int $a, int $b): void
    {
        if (! isset($this->fieldSchema[$a], $this->fieldSchema[$b])) {
            return;
        }

        [$this->fieldSchema[$a], $this->fieldSchema[$b]] = [$this->fieldSchema[$b], $this->fieldSchema[$a]];
        $this->resyncFieldOrder();
    }

    /** Re-stamp each field's `order` to match its array position. */
    private function resyncFieldOrder(): void
    {
        foreach ($this->fieldSchema as $i => $field) {
            $this->fieldSchema[$i]['order'] = $i;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:255'],
            'name_ne' => ['nullable', 'string', 'max:255'],
            'mode' => ['required', Rule::in([MemberType::MODE_CURATED, MemberType::MODE_REGISTRATION])],
            'icon' => ['nullable', Rule::in(MemberType::ICONS)],
            'color_token' => ['nullable', Rule::in(MemberType::COLORS)],
            'order_index' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'public_visible' => ['boolean'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_ne' => ['nullable', 'string', 'max:2000'],
            // Registration backing-type source toggle (only meaningful in
            // registration mode; curated mode ignores it).
            'membershipSource' => [
                Rule::requiredIf(fn (): bool => $this->mode === MemberType::MODE_REGISTRATION),
                Rule::in([self::SOURCE_LINK, self::SOURCE_CREATE]),
            ],
            // "Link existing" needs a chosen membership type id; "create new"
            // does not (membershipTypeId is resolved from the created row).
            'membershipTypeId' => [
                Rule::requiredIf(fn (): bool => $this->mode === MemberType::MODE_REGISTRATION
                    && $this->membershipSource === self::SOURCE_LINK),
                'nullable',
                'integer',
            ],
            // "Create new" membership-type fields. The 2-digit format matches
            // TypeForm; cross-tenant uniqueness is enforced in saveType() inside
            // the tenant connection (membership_types lives in the tenant DB, so
            // a central Rule::unique can't see it).
            'mt_code_numeric' => [
                Rule::requiredIf(fn (): bool => $this->isCreatingMembershipType()),
                'nullable',
                'string',
                'size:2',
                'regex:/^[0-9]{2}$/',
            ],
            'mt_name_en' => [
                Rule::requiredIf(fn (): bool => $this->isCreatingMembershipType()),
                'nullable',
                'string',
                'max:120',
            ],
            'mt_name_ne' => ['nullable', 'string', 'max:120'],
            'mt_default_renewal_charge' => ['nullable', 'numeric', 'min:0'],
            'mt_registration_fee' => ['nullable', 'numeric', 'min:0'],
            'mt_period_months' => ['nullable', 'integer', 'min:0'],
            'mt_payment_mode' => ['nullable', Rule::in(['free', 'paid', 'mixed'])],
            'mt_auto_approve' => ['boolean'],
            'mt_is_lifetime' => ['boolean'],
        ];
    }

    /**
     * True when the form is set to mint a new backing membership type for a
     * registration member type (drives the conditional `mt_*` validation).
     */
    private function isCreatingMembershipType(): bool
    {
        return $this->mode === MemberType::MODE_REGISTRATION
            && $this->membershipSource === self::SOURCE_CREATE;
    }

    public function saveType(): void
    {
        $data = $this->validate();

        // Curated types carry a per-entry field schema; registration types do
        // not (field_schema is nulled for them). Validate + normalize the working
        // copy BEFORE the tenant round-trip so a bad schema surfaces inline and
        // nothing is written. FieldSchemaValidator throws with fieldSchema.*-keyed
        // messages that map straight to the @error directives in the view.
        $fieldSchema = null;
        if ($this->mode === MemberType::MODE_CURATED) {
            try {
                $fieldSchema = app(FieldSchemaValidator::class)->validate($this->fieldSchema);
            } catch (ValidationException $e) {
                $this->setErrorBag(
                    $this->getErrorBag()->merge($e->validator->errors())
                );

                return;
            }

            // Keep the working copy in its normalized form so the UI reflects the
            // re-sequenced order / cleaned options after a successful validate.
            $this->fieldSchema = $fieldSchema;
        }

        // Registration-mode pre-checks run inside the tenant connection because
        // membership_types lives in the tenant DB (a central exists/unique rule
        // can't see it). Link mode verifies the chosen id exists; create mode
        // verifies the new code_numeric is unique within this tenant.
        if ($this->mode === MemberType::MODE_REGISTRATION) {
            if ($this->membershipSource === self::SOURCE_LINK) {
                $valid = $this->tenant->run(
                    fn (): bool => MembershipType::whereKey($this->membershipTypeId)->exists()
                );

                if (! $valid) {
                    $this->addError('membershipTypeId', 'Selected membership type does not exist.');

                    return;
                }
            } else {
                $codeTaken = $this->tenant->run(
                    fn (): bool => MembershipType::where('code_numeric', $this->mt_code_numeric)->exists()
                );

                if ($codeTaken) {
                    $this->addError('mt_code_numeric', 'This membership type code is already in use.');

                    return;
                }
            }
        }

        $isRegistration = $data['mode'] === MemberType::MODE_REGISTRATION;

        $attrs = [
            'name_en' => $data['name_en'],
            'name_ne' => $data['name_ne'] ?: null,
            'mode' => $data['mode'],
            'icon' => $data['icon'] ?: null,
            'color_token' => $data['color_token'] ?: null,
            'is_active' => $this->is_active,
            'public_visible' => $this->public_visible,
            'description_en' => $data['description_en'] ?: null,
            'description_ne' => $data['description_ne'] ?: null,
            // Curated → normalized schema (possibly []); registration → null.
            'field_schema' => $data['mode'] === MemberType::MODE_CURATED ? $fieldSchema : null,
            'updated_by' => auth('superadmin')->id(),
        ];

        if ($this->order_index !== null) {
            $attrs['order_index'] = $this->order_index;
        }

        // Backing membership-type descriptor for the service. Link mode carries
        // the chosen id; create mode carries the mt_* columns. Resolved (and any
        // new membership_type created) inside the tenant connection below.
        $membershipDescriptor = [
            'source' => $this->membershipSource,
            'id' => $this->membershipTypeId,
            'code_numeric' => $this->mt_code_numeric,
            // Default the membership type's English name from the member type's
            // name when the operator left it blank.
            'name_en' => $this->mt_name_en !== '' ? $this->mt_name_en : $data['name_en'],
            'name_ne' => $this->mt_name_ne ?: null,
            'default_renewal_charge' => $this->mt_default_renewal_charge,
            'registration_fee' => $this->mt_registration_fee,
            'period_months' => $this->mt_period_months,
            'payment_mode' => $this->mt_payment_mode,
            'auto_approve' => $this->mt_auto_approve,
            'is_lifetime' => $this->mt_is_lifetime,
        ];

        try {
            $editingId = $this->editingId;
            $actorId = auth('superadmin')->id();
            $this->tenant->run(function () use ($attrs, $editingId, $isRegistration, $membershipDescriptor, $actorId): void {
                // Atomic on the tenant connection: for the registration "create
                // new" path this couples three writes — minting the backing
                // MembershipType, creating/updating the MemberType, and the
                // types-aware AppSetting flip. Without the transaction a failure
                // in the later writes would leave an orphaned MembershipType.
                // DB::transaction() here uses the active (tenant) connection
                // because we are already inside $this->tenant->run(...).
                DB::transaction(function () use ($attrs, $editingId, $isRegistration, $membershipDescriptor, $actorId): void {
                    $service = app(MemberTypeService::class);

                    if ($isRegistration) {
                        // Create-or-link the backing membership type (single writer),
                        // then point the member type at it.
                        $attrs['membership_type_id'] = $service->resolveMembershipTypeId($membershipDescriptor);
                    } else {
                        $attrs['membership_type_id'] = null;
                    }

                    if ($editingId !== null) {
                        $type = MemberType::findOrFail($editingId);
                        $service->update($type, $attrs);
                    } else {
                        $attrs['created_by'] = $actorId;
                        $type = $service->create($attrs);
                    }

                    // Once a registration member type is backed by a membership type,
                    // ensure the membership "types-aware" settings are switched on
                    // (has_types=true; default_type_id set if currently unset).
                    //
                    // Actor is null here: app_settings.updated_by is FK-constrained to
                    // the tenant admin_users table, and a superadmin has no row there —
                    // passing the superadmin id would trip the FK. The member_types
                    // audit columns (created_by/updated_by) have no such FK, so they
                    // still record the acting superadmin via $attrs above.
                    if ($isRegistration && $type->membership_type_id !== null) {
                        $service->applyTypesAwareSettings((int) $type->membership_type_id, null);
                    }
                });
            });
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not save member type: '.$e->getMessage());

            return;
        }

        $wasEditing = $this->editingId !== null;
        $this->resetForm();
        $this->loadTypes();
        session()->flash('message', $wasEditing ? 'Member type updated.' : 'Member type created.');
    }

    public function editType(int $id): void
    {
        try {
            $type = $this->tenant->run(fn () => MemberType::find($id));
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        if ($type === null) {
            session()->flash('member_types_error', 'Member type not found.');

            return;
        }

        $this->editingId = $type->id;
        $this->name_en = (string) $type->name_en;
        $this->name_ne = (string) ($type->name_ne ?? '');
        $this->mode = $type->mode;
        $this->membershipTypeId = $type->membership_type_id;
        // Editing always starts in "link" mode — the backing membership type
        // already exists; switching to "create" would mint a redundant one.
        $this->membershipSource = self::SOURCE_LINK;
        $this->resetMembershipTypeFields();
        $this->icon = $type->icon;
        $this->color_token = $type->color_token;
        $this->order_index = $type->order_index;
        $this->is_active = (bool) $type->is_active;
        $this->public_visible = (bool) $type->public_visible;
        $this->description_en = (string) ($type->description_en ?? '');
        $this->description_ne = (string) ($type->description_ne ?? '');
        // Load the curated field schema into the working copy. Registration types
        // store null here; either way an empty array is a safe starting point.
        $this->fieldSchema = $this->normalizeLoadedSchema($type->field_schema);

        // Registration fields are managed here only for saved registration types
        // that already have a backing membership type. loadRegistrationFields()
        // is a no-op (clears state) when those preconditions aren't met.
        $this->newRegistrationField = $this->blankRegistrationField();
        $this->loadRegistrationFields();

        // Required documents follow the same gating + load pattern as registration
        // fields (saved registration type with a backing membership type only).
        $this->newDocument = $this->blankDocument();
        $this->loadRequiredDocuments();

        $this->showForm = true;
    }

    /**
     * Coerce a persisted field_schema (which may be null, or missing keys on
     * legacy rows) into the shape the builder expects, so the view never trips
     * on an absent key.
     *
     * @param  mixed  $schema
     * @return array<int, array<string, mixed>>
     */
    private function normalizeLoadedSchema($schema): array
    {
        if (! is_array($schema)) {
            return [];
        }

        $rows = [];
        foreach (array_values($schema) as $i => $field) {
            $field = is_array($field) ? $field : [];
            $type = (string) ($field['type'] ?? FieldSchemaValidator::TYPES[0]);
            $options = ($type === 'select' && is_array($field['options'] ?? null))
                ? array_values($field['options'])
                : null;

            $rows[] = [
                'slug' => (string) ($field['slug'] ?? ''),
                'label_en' => (string) ($field['label_en'] ?? ''),
                'label_ne' => (string) ($field['label_ne'] ?? ''),
                'type' => $type,
                'required' => (bool) ($field['required'] ?? false),
                'public_visible' => (bool) ($field['public_visible'] ?? false),
                'order' => $i,
                'options' => $options,
            ];
        }

        return $rows;
    }

    public function deleteType(int $id): void
    {
        try {
            $this->tenant->run(function () use ($id): void {
                $type = MemberType::findOrFail($id);
                app(MemberTypeService::class)->delete($type);
            });
        } catch (\RuntimeException $e) {
            session()->flash('member_types_error', $e->getMessage());

            return;
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not delete member type: '.$e->getMessage());

            return;
        }

        if ($this->editingId === $id) {
            $this->resetForm();
        }
        $this->loadTypes();
        session()->flash('message', 'Member type deleted.');
    }

    public function moveUp(int $id): void
    {
        $this->swapOrder($id, -1);
    }

    public function moveDown(int $id): void
    {
        $this->swapOrder($id, 1);
    }

    /**
     * Move a row one slot up (-1) or down (+1) and persist the full order as a
     * batch renumber (10, 20, 30, …) so order_index stays gap-free.
     */
    private function swapOrder(int $id, int $direction): void
    {
        $ids = array_column($this->types, 'id');
        $index = array_search($id, $ids, true);

        if ($index === false) {
            return;
        }

        $target = $index + $direction;
        if ($target < 0 || $target >= count($ids)) {
            return;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        try {
            $this->tenant->run(fn () => app(MemberTypeService::class)->reorder($ids));
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not reorder member types: '.$e->getMessage());

            return;
        }

        $this->loadTypes();
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->showForm = false;
        $this->name_en = '';
        $this->name_ne = '';
        $this->mode = MemberType::MODE_CURATED;
        $this->membershipSource = self::SOURCE_LINK;
        $this->membershipTypeId = null;
        $this->resetMembershipTypeFields();
        $this->icon = null;
        $this->color_token = null;
        $this->order_index = null;
        $this->is_active = true;
        $this->public_visible = true;
        $this->description_en = '';
        $this->description_ne = '';
        $this->fieldSchema = [];
        $this->registrationFields = [];
        $this->newRegistrationField = $this->blankRegistrationField();
        $this->requiredDocuments = [];
        $this->newDocument = $this->blankDocument();
        $this->resetValidation();
    }

    /** Reset the inline "create new" membership-type fields to their defaults. */
    private function resetMembershipTypeFields(): void
    {
        $this->mt_code_numeric = '';
        $this->mt_name_en = '';
        $this->mt_name_ne = '';
        $this->mt_default_renewal_charge = 0.0;
        $this->mt_registration_fee = null;
        $this->mt_period_months = 12;
        $this->mt_payment_mode = 'paid';
        $this->mt_auto_approve = false;
        $this->mt_is_lifetime = false;
    }

    // ---- Registration-field management (saved registration types only) ------
    //
    // For a registration member type that already has a backing membership type,
    // the superadmin can assign/unassign existing registration_fields to it and
    // mint new ones assigned to it. All persistence is delegated to
    // RegistrationFieldService (the single writer for for_membership_type_ids),
    // mirroring the to-be-retired tenant-admin RegistrationFieldManagement.

    /**
     * True only when editing a SAVED registration member type that already has a
     * backing membership type. Gates the whole registration-field section: during
     * create, for curated types, or before a membership type exists, it is false
     * and every registration-field action is a guarded no-op.
     */
    #[Computed]
    public function canManageRegistrationFields(): bool
    {
        return $this->editingId !== null
            && $this->mode === MemberType::MODE_REGISTRATION
            && $this->membershipTypeId !== null;
    }

    /**
     * Toggle a registration field's assignment to this type's membership type.
     * Reads the field's current for_membership_type_ids, adds/removes this id,
     * and delegates the write to RegistrationFieldService::setForMembershipTypes
     * — which dedupes but otherwise preserves every OTHER type's assignment.
     */
    public function toggleRegistrationField(int $fieldId): void
    {
        if (! $this->canManageRegistrationFields()) {
            return;
        }

        $membershipTypeId = (int) $this->membershipTypeId;

        try {
            $this->tenant->run(function () use ($fieldId, $membershipTypeId): void {
                /** @var RegistrationField $field */
                $field = RegistrationField::query()->findOrFail($fieldId);

                $ids = array_map('intval', $field->for_membership_type_ids ?? []);

                if (in_array($membershipTypeId, $ids, true)) {
                    $ids = array_values(array_filter($ids, fn (int $id): bool => $id !== $membershipTypeId));
                } else {
                    $ids[] = $membershipTypeId;
                }

                app(RegistrationFieldService::class)->setForMembershipTypes($field, $ids);
            });
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not update registration field assignment: '.$e->getMessage());

            return;
        }

        $this->loadRegistrationFields();
    }

    /**
     * Create a new registration field and immediately assign it to this type's
     * membership type. Mirrors RegistrationFieldManagement::createField:
     * order_index = max+10, then setForMembershipTypes. Validation runs inside
     * the tenant connection because the code-uniqueness rule queries the tenant
     * registration_fields table. On a validation failure the messages are merged
     * into the error bag keyed `newRegistrationField.*` for inline display.
     */
    public function createRegistrationField(): void
    {
        if (! $this->canManageRegistrationFields()) {
            return;
        }

        $membershipTypeId = (int) $this->membershipTypeId;
        $newField = $this->newRegistrationField;

        // Validate allowed_calendars for date fields before the tenant round-trip.
        if (($newField['field_type'] ?? '') === RegistrationField::TYPE_DATE) {
            $calendars = $newField['options']['allowed_calendars'] ?? [];
            $invalid = array_diff((array) $calendars, CalendarSystem::ALL);
            if (! empty($invalid)) {
                $this->addError('newRegistrationField.options.allowed_calendars', 'Allowed calendars must be one of: '.implode(', ', CalendarSystem::ALL).'.');

                return;
            }
        }

        // A file field needs at least one accepted mime type. FieldValidator also
        // rejects an empty accept list, but surface it inline here for parity with
        // the date check (and a friendlier, options.accept-keyed message).
        if (($newField['field_type'] ?? '') === RegistrationField::TYPE_FILE) {
            $accept = array_filter((array) ($newField['options']['accept'] ?? []));
            if (empty($accept)) {
                $this->addError('newRegistrationField.options.accept', 'Select at least one accepted file type.');

                return;
            }
        }

        try {
            $this->tenant->run(function () use ($newField, $membershipTypeId): void {
                $payload = app(FieldValidator::class)->validate($newField);
                $payload['order_index'] = (int) RegistrationField::query()->max('order_index') + 10;

                $field = RegistrationField::query()->create($payload);
                app(RegistrationFieldService::class)->setForMembershipTypes($field, [$membershipTypeId]);
            });
        } catch (ValidationException $e) {
            // Re-key the validator's field.* messages under newRegistrationField.*
            // so the sub-form's @error directives surface them inline.
            $bag = $this->getErrorBag();
            foreach ($e->errors() as $key => $messages) {
                foreach ((array) $messages as $message) {
                    $bag->add('newRegistrationField.'.$key, $message);
                }
            }
            $this->setErrorBag($bag);

            return;
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not create registration field: '.$e->getMessage());

            return;
        }

        $this->newRegistrationField = $this->blankRegistrationField();
        $this->loadRegistrationFields();
        session()->flash('message', 'Registration field created.');
    }

    /**
     * Keep the new-field option sub-repeater in sync with the chosen field type
     * (mirrors RegistrationFieldManagement::updatedNewFieldFieldType).
     */
    public function updatedNewRegistrationFieldFieldType(string $type): void
    {
        if ($type === RegistrationField::TYPE_LOCATION) {
            $this->newRegistrationField['options'] = ['level' => RegistrationField::LOCATION_LEVEL_DISTRICT];
        } elseif (in_array($type, [RegistrationField::TYPE_SELECT, RegistrationField::TYPE_RADIO, RegistrationField::TYPE_CHECKBOX], true)) {
            if (! is_array($this->newRegistrationField['options'] ?? null) || isset($this->newRegistrationField['options']['level'])) {
                $this->newRegistrationField['options'] = [];
            }
        } elseif ($type === RegistrationField::TYPE_DATE) {
            $this->newRegistrationField['options'] = ['allowed_calendars' => []];
        } elseif ($type === RegistrationField::TYPE_FILE) {
            $this->newRegistrationField['options'] = [
                'accept' => FieldValidator::DEFAULT_FILE_ACCEPT,
                'max_kb' => FieldValidator::DEFAULT_FILE_MAX_KB,
                'multiple' => false,
            ];
        } else {
            $this->newRegistrationField['options'] = [];
        }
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
     * Hydrate $registrationFields with ALL tenant registration_fields, each
     * flagged with whether it currently applies to this type's membership type.
     * Clears the list (no-op) unless editing a saved registration type.
     */
    private function loadRegistrationFields(): void
    {
        if (! $this->canManageRegistrationFields()) {
            $this->registrationFields = [];

            return;
        }

        $membershipTypeId = (int) $this->membershipTypeId;

        try {
            $this->registrationFields = $this->tenant->run(function () use ($membershipTypeId): array {
                return app(RegistrationFieldService::class)
                    ->fields(includeInactive: true)
                    ->map(fn (RegistrationField $field): array => [
                        'id' => $field->id,
                        'code' => $field->code,
                        'field_type' => $field->field_type,
                        'label_en' => $field->label_en,
                        'label_ne' => $field->label_ne,
                        'is_active' => (bool) $field->is_active,
                        'applies' => $field->appliesTo($membershipTypeId),
                    ])
                    ->values()
                    ->all();
            });
        } catch (\Throwable $e) {
            $this->registrationFields = [];
            session()->flash('member_types_error', 'Could not load registration fields: '.$e->getMessage());
        }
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

    // ---- Required-document management (saved registration types only) -------
    //
    // For a registration member type that already has a backing membership type,
    // the superadmin can assign/unassign existing document_types to it and mint
    // new ones assigned to it. All assignment is delegated to RequirementService
    // (the single writer for for_membership_type_ids), mirroring the to-be-retired
    // tenant-admin DocumentManagement and the registration-field section above.

    /**
     * True only when editing a SAVED registration member type that already has a
     * backing membership type. Gates the whole required-document section: during
     * create, for curated types, or before a membership type exists, it is false
     * and every document action is a guarded no-op.
     */
    #[Computed]
    public function canManageRequiredDocuments(): bool
    {
        return $this->editingId !== null
            && $this->mode === MemberType::MODE_REGISTRATION
            && $this->membershipTypeId !== null;
    }

    /**
     * Toggle a document type's assignment to this type's membership type. Reads
     * the document's current for_membership_type_ids, adds/removes this id, and
     * delegates the write to RequirementService::setForMembershipTypes — which
     * dedupes but otherwise preserves every OTHER type's assignment.
     */
    public function toggleRequiredDocument(int $documentId): void
    {
        if (! $this->canManageRequiredDocuments()) {
            return;
        }

        $membershipTypeId = (int) $this->membershipTypeId;

        try {
            $this->tenant->run(function () use ($documentId, $membershipTypeId): void {
                /** @var DocumentType $document */
                $document = DocumentType::query()->findOrFail($documentId);

                $ids = array_map('intval', $document->for_membership_type_ids ?? []);

                if (in_array($membershipTypeId, $ids, true)) {
                    $ids = array_values(array_filter($ids, fn (int $id): bool => $id !== $membershipTypeId));
                } else {
                    $ids[] = $membershipTypeId;
                }

                app(RequirementService::class)->setForMembershipTypes($document, $ids);
            });
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not update required-document assignment: '.$e->getMessage());

            return;
        }

        $this->loadRequiredDocuments();
    }

    /**
     * Create a new document type and immediately assign it to this type's
     * membership type. Mirrors DocumentManagement::createDocument: order_index =
     * max+10, then setForMembershipTypes (preserving any ids the validator's
     * payload already carries — here just this membership type). Validation runs
     * inside the tenant connection because the code-uniqueness rule queries the
     * tenant document_types table. On a validation failure the messages are
     * merged into the error bag keyed `newDocument.*` for inline display.
     */
    public function createRequiredDocument(): void
    {
        if (! $this->canManageRequiredDocuments()) {
            return;
        }

        $membershipTypeId = (int) $this->membershipTypeId;
        $newDocument = $this->newDocument;

        try {
            $this->tenant->run(function () use ($newDocument, $membershipTypeId): void {
                $payload = app(RequirementValidator::class)->validate($newDocument);
                $payload['order_index'] = (int) DocumentType::query()->max('order_index') + 10;

                $document = DocumentType::query()->create($payload);
                app(RequirementService::class)->setForMembershipTypes($document, [$membershipTypeId]);
            });
        } catch (ValidationException $e) {
            // Re-key the validator's bare field messages under newDocument.* so
            // the sub-form's @error directives surface them inline.
            $bag = $this->getErrorBag();
            foreach ($e->errors() as $key => $messages) {
                foreach ((array) $messages as $message) {
                    $bag->add('newDocument.'.$key, $message);
                }
            }
            $this->setErrorBag($bag);

            return;
        } catch (\Throwable $e) {
            session()->flash('member_types_error', 'Could not create document type: '.$e->getMessage());

            return;
        }

        $this->newDocument = $this->blankDocument();
        $this->loadRequiredDocuments();
        session()->flash('message', 'Document type created.');
    }

    /**
     * Hydrate $requiredDocuments with ALL tenant document_types, each flagged
     * with whether it currently applies to this type's membership type. Clears
     * the list (no-op) unless editing a saved registration type.
     */
    private function loadRequiredDocuments(): void
    {
        if (! $this->canManageRequiredDocuments()) {
            $this->requiredDocuments = [];

            return;
        }

        $membershipTypeId = (int) $this->membershipTypeId;

        try {
            $this->requiredDocuments = $this->tenant->run(function () use ($membershipTypeId): array {
                return app(RequirementService::class)
                    ->documentTypes(includeInactive: true)
                    ->map(fn (DocumentType $document): array => [
                        'id' => $document->id,
                        'code' => $document->code,
                        'name_en' => $document->name_en,
                        'name_ne' => $document->name_ne,
                        'allowed_mime' => implode(', ', $document->allowed_mime ?? []),
                        'max_size_kb' => $document->max_size_kb,
                        'is_active' => (bool) $document->is_active,
                        'applies' => $document->appliesTo($membershipTypeId),
                    ])
                    ->values()
                    ->all();
            });
        } catch (\Throwable $e) {
            $this->requiredDocuments = [];
            session()->flash('member_types_error', 'Could not load required documents: '.$e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function blankDocument(): array
    {
        return [
            'id' => null,
            'code' => '',
            'name_en' => '',
            'name_ne' => null,
            'description_en' => null,
            'description_ne' => null,
            'allowed_mime' => 'image/jpeg,image/png,application/pdf',
            'max_size_kb' => 2048,
            'is_active' => true,
        ];
    }

    public function render()
    {
        return view('livewire.superadmin.tenants.member-types-tab', [
            'icons' => MemberType::ICONS,
            'colors' => MemberType::COLORS,
            'modeCurated' => MemberType::MODE_CURATED,
            'modeRegistration' => MemberType::MODE_REGISTRATION,
            'fieldTypes' => FieldSchemaValidator::TYPES,
            'registrationFieldTypes' => RegistrationField::FIELD_TYPES,
        ]);
    }
}
