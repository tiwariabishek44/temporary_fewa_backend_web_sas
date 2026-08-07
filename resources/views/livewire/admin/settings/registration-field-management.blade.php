<div class="space-y-6" wire:key="registration-field-management">
    <div>
        <h2 class="text-lg font-semibold text-text">{{ __('settings.registration_fields.heading') }}</h2>
        <p class="text-sm text-text-muted">{{ __('settings.registration_fields.subheading') }}</p>
    </div>

    {{-- Sub-tab navigation --}}
    <nav class="border-b border-border">
        <div class="flex flex-wrap gap-0 -mb-px">
            <button type="button" wire:click="setTab('fields')"
                class="px-5 py-3 text-sm font-medium border-b-2 transition-colors
                    {{ $activeTab === 'fields' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:border-border hover:text-text' }}">
                {{ __('settings.registration_fields.tabs.fields') }}
            </button>
            <button type="button" wire:click="setTab('requirements')"
                class="px-5 py-3 text-sm font-medium border-b-2 transition-colors
                    {{ $activeTab === 'requirements' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:border-border hover:text-text' }}">
                {{ __('settings.registration_fields.tabs.requirements') }}
            </button>
        </div>
    </nav>

    {{-- ─────────────────────────── FIELD DEFINITIONS ─────────────────────────── --}}
    @if ($activeTab === 'fields')
        <div class="space-y-4">
            @forelse ($registrationFields as $field)
                <div wire:key="field-def-{{ $field['id'] }}" class="border border-border bg-white p-6 shadow-sm space-y-4">
                    @if ($editingFieldId === $field['id'])
                        {{-- Inline edit form --}}
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('settings.registration_fields.labels.editing_field', ['code' => $field['code']]) }}
                        </h3>
                        @include('livewire.admin.settings.partials.registration-field-form', [
                            'prefix' => 'editingField',
                            'model' => $editingField,
                            'fieldTypes' => $fieldTypes,
                            'addOption' => 'addEditingFieldOption',
                            'removeOption' => 'removeEditingFieldOption',
                            'submit' => 'updateRegistrationField',
                            'submitLabel' => __('settings.registration_fields.actions.update_field'),
                            'cancel' => 'cancelEditRegistrationField',
                        ])
                    @else
                        {{-- Summary row --}}
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-semibold text-text">
                                    {{ $field['label_en'] ?: __('settings.registration_fields.labels.unnamed_field') }}
                                </h3>
                                <p class="mt-1 text-xs uppercase tracking-wide text-text-muted">
                                    {{ __('settings.registration_fields.labels.code') }}: {{ $field['code'] }}
                                    <span class="ml-2 bg-brand-primary/10 px-2 py-0.5 text-xs font-semibold text-brand-primary">
                                        {{ $field['field_type'] }}
                                    </span>
                                    @unless ($field['is_active'])
                                        <span class="ml-2 bg-danger/10 px-2 py-0.5 text-xs font-semibold text-danger">
                                            {{ __('settings.registration_fields.labels.inactive') }}
                                        </span>
                                    @endunless
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="editRegistrationField({{ $field['id'] }})" class="btn-ghost text-xs">
                                    {{ __('settings.registration_fields.actions.edit') }}
                                </button>
                                <button type="button" wire:click="toggleRegistrationFieldActive({{ $field['id'] }})" class="btn-ghost text-xs">
                                    {{ $field['is_active'] ? __('settings.registration_fields.actions.deactivate') : __('settings.registration_fields.actions.activate') }}
                                </button>
                                <button type="button"
                                    wire:click="deleteRegistrationField({{ $field['id'] }})"
                                    wire:confirm="{{ __('settings.registration_fields.confirm_delete') }}"
                                    class="btn-link text-xs text-danger">
                                    {{ __('settings.registration_fields.actions.delete') }}
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <div class="border border-dashed border-border bg-surface px-4 py-6 text-center text-sm text-text-muted">
                    {{ __('settings.registration_fields.labels.no_fields') }}
                </div>
            @endforelse

            {{-- Create new field --}}
            <div class="border border-dashed border-border bg-surface p-6 shadow-inner">
                <h3 class="text-base font-semibold text-text">{{ __('settings.registration_fields.labels.add_new') }}</h3>
                <div class="mt-4">
                    @include('livewire.admin.settings.partials.registration-field-form', [
                        'prefix' => 'newRegistrationField',
                        'model' => $newRegistrationField,
                        'fieldTypes' => $fieldTypes,
                        'addOption' => 'addRegistrationFieldOption',
                        'removeOption' => 'removeRegistrationFieldOption',
                        'submit' => 'createRegistrationField',
                        'submitLabel' => __('settings.registration_fields.actions.add_field'),
                    ])
                </div>
            </div>
        </div>
    @endif

    {{-- ─────────────────────────── REQUIREMENTS MATRIX ─────────────────────────── --}}
    @if ($activeTab === 'requirements')
        <div class="space-y-3">
            <p class="text-sm text-text-muted">{{ __('settings.registration_fields.help.for_membership_types') }}</p>

            @if (empty($membershipTypes))
                <div class="border border-dashed border-border bg-surface px-4 py-6 text-center text-sm text-text-muted">
                    {{ __('settings.registration_fields.labels.no_membership_types') }}
                </div>
            @elseif (empty($registrationFields))
                <div class="border border-dashed border-border bg-surface px-4 py-6 text-center text-sm text-text-muted">
                    {{ __('settings.registration_fields.labels.no_fields') }}
                </div>
            @else
                <div class="overflow-x-auto border border-border">
                    <table class="w-full min-w-max border-collapse text-sm">
                        <thead>
                            <tr class="bg-surface">
                                <th class="sticky left-0 z-10 border-b border-r border-border bg-surface px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                                    {{ __('settings.registration_fields.matrix.field') }}
                                </th>
                                @foreach ($membershipTypes as $type)
                                    <th class="border-b border-border px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ $type['name_en'] }}
                                        @if ($type['name_ne'])
                                            <span class="block font-normal normal-case text-text-muted">{{ $type['name_ne'] }}</span>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($registrationFields as $field)
                                <tr wire:key="matrix-row-{{ $field['id'] }}" class="border-b border-border">
                                    <th scope="row" class="sticky left-0 z-10 border-r border-border bg-white px-4 py-3 text-left font-medium text-text">
                                        {{ $field['label_en'] ?: $field['code'] }}
                                        <span class="ml-1 text-xs font-normal text-text-muted">({{ $field['field_type'] }})</span>
                                        @unless ($field['is_active'])
                                            <span class="ml-1 text-xs font-semibold text-danger">· {{ __('settings.registration_fields.labels.inactive') }}</span>
                                        @endunless
                                    </th>
                                    @foreach ($membershipTypes as $type)
                                        <td class="px-4 py-3 text-center">
                                            <input type="checkbox"
                                                wire:key="matrix-{{ $field['id'] }}-{{ $type['id'] }}"
                                                wire:click="toggleRegistrationField({{ $field['id'] }}, {{ $type['id'] }})"
                                                @checked(in_array($type['id'], $field['applies_to'], true))
                                                class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
