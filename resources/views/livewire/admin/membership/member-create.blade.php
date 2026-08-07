<div class="space-y-6">
    <a href="{{ route('admin.members.index') }}"
        class="inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline">
        ← {{ __('membership.admin.members.back_to_list') }}
    </a>

    <form wire:submit.prevent="save" class="space-y-6 border border-border bg-white p-6 shadow-sm">
        <div></div>

        {{-- Account fields (registration basics) --}}
        <section class="grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.name_label') }}
                    <span class="text-status-danger">*</span>
                </label>
                <input type="text" wire:model.defer="name"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('name')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.email_label') }}
                </label>
                <input type="email" wire:model.defer="email"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('email')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.phone_label') }}
                    <span class="text-status-danger">*</span>
                </label>
                <input type="text" wire:model.defer="phone"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('phone')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </section>

        {{-- Membership type & term settings --}}
        <section class="grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.form.membership_type') }}
                    <span class="text-status-danger">*</span>
                </label>
                <x-admin.select wire:model="membershipTypeId"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($membershipTypes as $type)
                        <option value="{{ $type->id }}">{{ $type->localized('name') }}</option>
                    @endforeach
                </x-admin.select>
                @error('membershipTypeId')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.form.term_status') }}
                </label>
                <x-admin.select wire:model.defer="termStatus"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($termStatusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
                @error('termStatus')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.form.term_start') }}
                    <span class="text-status-danger">*</span>
                </label>
                @php
                    $termStartCalendarConfig = \App\Support\Forms\DateFieldCalendarConfig::fromSettings();
                @endphp
                <x-forms.composite-date
                    :wire-model="'termStart'"
                    :allowed="\App\Support\Forms\CalendarSystem::ALL"
                    :mode="$termStartCalendarConfig->bothRenderMode"
                    :default="$termStartCalendarConfig->defaultCalendar"
                    :required="true"
                    :locale="app()->getLocale()" />
                @error('termStart')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </section>

        {{-- Password --}}
        <section class="grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.form.password') }}
                    <span class="text-status-danger">*</span>
                </label>
                <input type="password" wire:model.defer="password"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    autocomplete="new-password">
                @error('password')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <p class="text-xs text-text-muted">
                    {{ __('membership.admin.members.form.password_hint') }}
                </p>
            </div>
            <div class="space-y-2">
                <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('membership.admin.members.form.password_confirmation') }}
                    <span class="text-status-danger">*</span>
                </label>
                <input type="password" wire:model.defer="password_confirmation"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    autocomplete="new-password">
                @error('password_confirmation')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </section>

        {{-- Address block — ADDITIVE, gated on config + membership type. The schema
             drives the fields; no country logic in this view. --}}
        @php $addressKinds = $this->addressKinds(); @endphp
        @if (! empty($addressKinds))
            <section class="space-y-4">
                <h2 class="text-lg font-semibold text-text">{{ __('address.kinds.permanent') }} / {{ __('address.kinds.temporary') }}</h2>

                <div class="space-y-6">
                    @foreach ($addressKinds as $addressKind)
                        @php $picker = $this->addressPickerFor($addressKind); @endphp
                        <x-address.picker
                            :kind="$addressKind"
                            :fields="$picker['fields']"
                            :searchable="$picker['searchable']"
                            :countries="$picker['countries']"
                            :values="$picker['values']"
                            :required="$picker['required']" />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Dynamic membership fields --}}
        @if (count($registrationFields) > 0)
            <section class="space-y-4">
                <h2 class="text-lg font-semibold text-text">{{ __('membership.admin.members.create_fields_title') }}</h2>

                <div class="grid gap-4 md:grid-cols-2">
                    @php $locale = app()->getLocale(); @endphp
                    @foreach ($registrationFields as $field)
                        @php
                            $fieldCode = $field['code'];
                            $isRequired = $field['requirement'] === 'required';
                            // Locale-aware label/placeholder/help text — same
                            // `ne ?: en` fallback convention as the public
                            // registration wizard (registration-wizard.blade.php)
                            // so admin-created members see identical bilingual
                            // behaviour to self-registered ones.
                            $label = $locale === 'ne' ? ($field['label_ne'] ?: $field['label_en']) : $field['label_en'];
                            $placeholder = $locale === 'ne' ? ($field['placeholder_ne'] ?? '') : ($field['placeholder_en'] ?? '');
                            $helpText = $locale === 'ne' ? ($field['help_text_ne'] ?? null) : ($field['help_text_en'] ?? null);
                            $fieldType = $field['field_type'];
                            $options = $field['options'] ?? [];
                        @endphp

                        <div class="space-y-2">
                            <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ $label }}
                                @if ($isRequired)
                                    <span class="text-status-danger">*</span>
                                @endif
                            </label>

                            @if ($fieldType === 'text')
                                <input type="text" wire:model.defer="fieldValues.{{ $fieldCode }}"
                                    placeholder="{{ $placeholder }}"
                                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @elseif ($fieldType === 'number')
                                <input type="number" wire:model.defer="fieldValues.{{ $fieldCode }}"
                                    placeholder="{{ $placeholder }}"
                                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @elseif ($fieldType === 'email')
                                <input type="email" wire:model.defer="fieldValues.{{ $fieldCode }}"
                                    placeholder="{{ $placeholder }}"
                                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @elseif ($fieldType === 'phone')
                                <input type="tel" wire:model.defer="fieldValues.{{ $fieldCode }}"
                                    placeholder="{{ $placeholder }}"
                                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @elseif ($fieldType === 'date')
                                @php
                                    // Same normalize() call the public registration
                                    // wizard uses for this exact field shape
                                    // (registration-wizard.blade.php) — $options here
                                    // is 'options' ?? [] from the @php block above,
                                    // and $termStartCalendarConfig is the same
                                    // tenant-wide config object termStart renders with.
                                    $fieldDateAllowed = \App\Support\Forms\CalendarSystem::normalize(
                                        $options['allowed_calendars'] ?? null,
                                        $termStartCalendarConfig->defaultCalendar
                                    );
                                @endphp
                                <x-forms.composite-date
                                    :wire-model="'fieldValues.'.$fieldCode"
                                    :allowed="$fieldDateAllowed"
                                    :mode="$termStartCalendarConfig->bothRenderMode"
                                    :default="$termStartCalendarConfig->defaultCalendar"
                                    :required="$isRequired"
                                    :locale="$locale" />
                            @elseif ($fieldType === 'select')
                                <x-admin.select wire:model.defer="fieldValues.{{ $fieldCode }}"
                                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    <option value="">{{ $placeholder ?: __('profile_completion.select_option') }}</option>
                                    @foreach ($options as $option)
                                        <option value="{{ $option['value'] }}">{{ $locale === 'ne' ? ($option['label_ne'] ?? $option['label_en'] ?? $option['value']) : ($option['label_en'] ?? $option['value']) }}</option>
                                    @endforeach
                                </x-admin.select>
                            @elseif ($fieldType === 'radio')
                                <div class="flex flex-wrap gap-4">
                                    @foreach ($options as $option)
                                        <label class="inline-flex items-center gap-2 text-sm">
                                            <input type="radio" wire:model.defer="fieldValues.{{ $fieldCode }}"
                                                value="{{ $option['value'] }}"
                                                class="border-border text-brand-primary focus:ring-brand-primary/40">
                                            {{ $locale === 'ne' ? ($option['label_ne'] ?? $option['label_en'] ?? $option['value']) : ($option['label_en'] ?? $option['value']) }}
                                        </label>
                                    @endforeach
                                </div>
                            @elseif ($fieldType === 'checkbox')
                                <div class="flex flex-wrap gap-4">
                                    @foreach ($options as $option)
                                        <label class="inline-flex items-center gap-2 text-sm">
                                            <input type="checkbox" wire:model.defer="fieldValues.{{ $fieldCode }}"
                                                value="{{ $option['value'] }}"
                                                class="border-border text-brand-primary focus:ring-brand-primary/40">
                                            {{ $locale === 'ne' ? ($option['label_ne'] ?? $option['label_en'] ?? $option['value']) : ($option['label_en'] ?? $option['value']) }}
                                        </label>
                                    @endforeach
                                </div>
                            @elseif ($fieldType === 'file')
                                @php
                                    $isMultiple = (bool) ($options['multiple'] ?? false);
                                    $acceptAttr = ! empty($options['accept']) ? implode(',', $options['accept']) : null;
                                    $uploadedIds = $isMultiple
                                        ? array_filter((array) ($fieldValues[$fieldCode] ?? []))
                                        : array_filter([$fieldValues[$fieldCode] ?? null]);
                                @endphp

                                <input type="file" wire:model="fieldFiles.{{ $fieldCode }}"
                                    @if ($acceptAttr) accept="{{ $acceptAttr }}" @endif
                                    @if ($isMultiple) multiple @endif
                                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

                                <div wire:loading wire:target="fieldFiles.{{ $fieldCode }}" class="text-xs text-text-muted">
                                    {{ __('membership.admin.members.file_field.uploading') }}
                                </div>

                                @if (! empty($uploadedIds))
                                    <ul class="space-y-1">
                                        @foreach ($uploadedIds as $uploadedId)
                                            <li class="flex items-center justify-between gap-2 border border-border bg-surface px-3 py-1.5 text-xs text-text">
                                                <span class="truncate">
                                                    {{ __('membership.admin.members.file_field.uploaded') }} (#{{ $uploadedId }})
                                                </span>
                                                <button type="button"
                                                    wire:click="removeFieldFile('{{ $fieldCode }}')"
                                                    class="font-semibold text-status-danger hover:underline">
                                                    {{ __('membership.admin.members.file_field.remove') }}
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                @error('fieldFiles.' . $fieldCode)
                                    <p class="text-xs text-status-danger">{{ $message }}</p>
                                @enderror
                            @elseif ($fieldType === 'location')
                                <x-registration.location-field
                                    :field-code="$fieldCode"
                                    :level="$options['level'] ?? 'district'"
                                    :current-province-id="$fieldValues[$fieldCode]['province_id'] ?? null"
                                    :current-district-id="$fieldValues[$fieldCode]['district_id'] ?? null"
                                />
                            @endif

                            @if ($helpText)
                                <p class="text-xs text-text-muted">{{ $helpText }}</p>
                            @endif

                            @error('fields.' . $fieldCode)
                                <p class="text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Documents --}}
        <section class="space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ __('membership.admin.members.create_documents_title') }}</h2>
            <p class="text-sm text-text-muted">{{ __('membership.admin.members.create_documents_help') }}</p>

            <div class="grid gap-4 md:grid-cols-2">
                @forelse ($requirements as $requirement)
                    <div class="space-y-2 border border-border p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-text">{{ app()->getLocale() === 'ne' ? ($requirement['name_ne'] ?: $requirement['name_en']) : $requirement['name_en'] }}</span>
                            @if ($requirement['requirement'] === 'required')
                                <span class=" bg-danger/10 px-2 py-0.5 text-xs font-semibold text-danger">
                                    {{ __('membership.admin.members.create_required_badge') }}
                                </span>
                            @endif
                        </div>
                        <input type="file" wire:model="documents.{{ $requirement['document_type_id'] }}"
                            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('documents.' . $requirement['document_type_id'])
                            <p class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>
                @empty
                    <p class=" border border-dashed border-border bg-surface px-3 py-2 text-sm text-text-muted">
                        {{ __('membership.admin.members.create_no_documents') }}
                    </p>
                @endforelse
            </div>
        </section>

        <div class="flex items-center justify-end gap-3">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove>{{ __('membership.admin.members.create_submit') }}</span>
                <span wire:loading>{{ __('membership.admin.members.create_submitting') }}</span>
            </button>
        </div>

        <div wire:loading.flex wire:target="save,documents"
            class=" border border-dashed border-brand-primary/40 bg-brand-primary/5 px-3 py-2 text-xs text-brand-primary">
            {{ __('membership.admin.members.create_processing') }}
        </div>
    </form>
</div>
