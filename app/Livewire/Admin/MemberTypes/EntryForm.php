<?php

namespace App\Livewire\Admin\MemberTypes;

use App\Livewire\Concerns\AutoAssignsOrderIndex;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Support\Cache\MemberTypeCache;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mews\Purifier\Facades\Purifier;

/**
 * Schema-driven create/edit form for a curated member type's entries.
 *
 * The set of controls is derived entirely from `$memberType->field_schema`:
 * each field's `type` drives the rendered control, the validation rule, and how
 * its value is sanitized/stored under the field's slug in `member_type_entries.values`.
 * A dedicated PRIMARY photo (cropped 1:1) is stored on `photo_path`, separate
 * from any schema `image` field.
 */
class EntryForm extends Component
{
    use AutoAssignsOrderIndex;
    use InteractsWithToasts;
    use WithFileUploads;

    public MemberType $memberType;

    public ?MemberTypeEntry $entry = null;

    /**
     * Entry field values keyed by schema field slug.
     *
     * @var array<string, mixed>
     */
    public array $values = [];

    public ?TemporaryUploadedFile $photo = null;

    public string $publishStatus = 'draft';

    public bool $isActive = true;

    public int $orderIndex = 0;

    public function mount(MemberType $memberType, ?MemberTypeEntry $entry = null): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'member_types.manage_entries'),
            403
        );

        $this->memberType = $memberType;

        // Initialise every schema slug so wire:model bindings have a key.
        foreach ($this->schema() as $field) {
            $this->values[$field['slug']] = null;
        }

        if ($entry?->exists) {
            $this->entry = $entry;

            foreach ($this->schema() as $field) {
                $slug = $field['slug'];
                $this->values[$slug] = $entry->values[$slug] ?? null;
            }

            $this->publishStatus = $entry->publish_status ?? 'draft';
            $this->isActive = (bool) $entry->is_active;
            $this->orderIndex = $entry->order_index ?? 0;
        }
    }

    public function save(): mixed
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'member_types.manage_entries'),
            403
        );

        $validated = $this->validate($this->buildRules());

        if (
            $this->publishStatus === 'published'
            && ! PermissionHelper::adminCan(auth('admin')->user(), 'member_types.publish')
        ) {
            $this->addError('publishStatus', __('member-types.entries.publish_forbidden'));

            return null;
        }

        $payload = [
            'member_type_id' => $this->memberType->id,
            'values' => $this->assembleValues($validated['values'] ?? []),
            'publish_status' => $this->publishStatus,
            'is_active' => $this->isActive,
            'published_at' => $this->publishStatus === 'published'
                ? ($this->entry?->published_at ?? now())
                : null,
        ];

        if (! $this->entry?->exists) {
            $payload['order_index'] = $this->nextOrderIndex(
                MemberTypeEntry::class,
                scopeColumn: 'member_type_id',
                scopeValue: $this->memberType->id,
            );
        }

        if ($this->photo) {
            if ($this->entry?->photo_path) {
                Storage::disk('public')->delete($this->entry->photo_path);
            }

            $payload['photo_path'] = $this->photo->store(
                'member-type-entries/'.$this->memberType->id,
                'public'
            );
        }

        if ($this->entry?->exists) {
            $payload['updated_by'] = auth('admin')->id();
        } else {
            $payload['created_by'] = auth('admin')->id();
            $payload['updated_by'] = auth('admin')->id();
        }

        $entry = MemberTypeEntry::query()->updateOrCreate(
            ['id' => $this->entry?->id],
            $payload
        );

        // Model booted() already flushes, but mirror the Board pattern explicitly.
        MemberTypeCache::flush();

        $this->entry = $entry->fresh();
        $this->photo = null;
        $this->orderIndex = $this->entry->order_index;

        $this->toastSuccess(__('member-types.entries.saved'));

        return $this->redirect(route('admin.membership.index', [
            'tab' => 'types',
            'selectedMemberTypeId' => $this->memberType->id,
        ]), navigate: true);
    }

    public function removePhoto(): void
    {
        if (! $this->entry?->photo_path) {
            return;
        }

        Storage::disk('public')->delete($this->entry->photo_path);
        $this->entry->update(['photo_path' => null]);
        $this->entry = $this->entry->fresh();
        $this->photo = null;

        MemberTypeCache::flush();

        $this->toastSuccess(__('member-types.entries.photo_removed'));
    }

    public function delete(): mixed
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'member_types.manage_entries'),
            403
        );

        if (! $this->entry?->exists) {
            return null;
        }

        // Public props can be mutated via crafted Livewire requests; ensure the
        // bound entry actually belongs to the mounted member type before deleting.
        abort_unless($this->entry->member_type_id === $this->memberType->id, 403);

        if ($this->entry->photo_path) {
            Storage::disk('public')->delete($this->entry->photo_path);
        }

        $this->entry->delete();
        $this->entry = null;

        MemberTypeCache::flush();

        $this->toastSuccess(__('member-types.entries.deleted'));

        return $this->redirect(route('admin.membership.index', [
            'tab' => 'types',
            'selectedMemberTypeId' => $this->memberType->id,
        ]), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.member-types.entry-form', [
            'fields' => $this->schema(),
            'isEdit' => (bool) $this->entry?->exists,
        ])->layout('layouts.dashboard', [
            'title' => $this->entry?->exists
                ? __('member-types.entries.edit_title', ['type' => $this->typeLabel()])
                : __('member-types.entries.add_title', ['type' => $this->typeLabel()]),
        ]);
    }

    /**
     * The curated type's field schema as a list of field definitions.
     *
     * @return array<int, array<string, mixed>>
     */
    private function schema(): array
    {
        $schema = $this->memberType->field_schema ?? [];

        return is_array($schema) ? array_values($schema) : [];
    }

    private function typeLabel(): string
    {
        if (app()->getLocale() === 'ne' && filled($this->memberType->name_ne)) {
            return $this->memberType->name_ne;
        }

        return $this->memberType->name_en;
    }

    /**
     * Build validation rules dynamically from the field schema.
     *
     * @return array<string, mixed>
     */
    private function buildRules(): array
    {
        $rules = [
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'publishStatus' => ['required', Rule::in(['draft', 'published', 'archived'])],
            'isActive' => ['boolean'],
        ];

        foreach ($this->schema() as $field) {
            $rules['values.'.$field['slug']] = $this->ruleForField($field);
        }

        return $rules;
    }

    /**
     * Validation rules for a single schema field, derived from its type.
     *
     * @param  array<string, mixed>  $field
     * @return array<int, mixed>
     */
    private function ruleForField(array $field): array
    {
        $rules = [$field['required'] ?? false ? 'required' : 'nullable'];

        switch ($field['type'] ?? 'text') {
            case 'number':
                $rules[] = 'numeric';
                break;
            case 'date':
                $rules[] = 'date';
                break;
            case 'url':
                $rules[] = 'url';
                $rules[] = 'max:2048';
                break;
            case 'select':
                $values = array_map(
                    static fn (array $o): string => (string) ($o['value'] ?? ''),
                    is_array($field['options'] ?? null) ? $field['options'] : []
                );
                $rules[] = Rule::in($values);
                break;
            case 'image':
                // Secondary image stored as a path string in values.
                $rules[] = 'string';
                $rules[] = 'max:2048';
                break;
            case 'richtext':
            case 'textarea':
            case 'text':
            default:
                $rules[] = 'string';
                if (($field['type'] ?? 'text') === 'text') {
                    $rules[] = 'max:1000';
                }
                break;
        }

        return $rules;
    }

    /**
     * Assemble the persisted `values` array: only schema slugs, sanitized
     * per type (richtext/textarea through Purifier), nulls coerced.
     *
     * @param  array<string, mixed>  $validatedValues
     * @return array<string, mixed>
     */
    private function assembleValues(array $validatedValues): array
    {
        $out = [];

        foreach ($this->schema() as $field) {
            $slug = $field['slug'];
            $value = $validatedValues[$slug] ?? ($this->values[$slug] ?? null);

            if ($value === null || $value === '') {
                $out[$slug] = null;

                continue;
            }

            $type = $field['type'] ?? 'text';

            if ($type === 'richtext') {
                $value = Purifier::clean((string) $value, 'richtext');
            } elseif ($type === 'textarea') {
                $value = Purifier::clean((string) $value);
            }

            $out[$slug] = $value;
        }

        return $out;
    }
}
