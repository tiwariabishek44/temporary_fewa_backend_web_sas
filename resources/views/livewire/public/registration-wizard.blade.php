@php
    $locale = app()->getLocale();

    // Step model drives both the desktop stepper and the mobile progress bar.
    $wizardSteps = [
        1 => __('profile_completion.steps.type'),
        2 => __('registration.steps.account'),
        3 => __('profile_completion.steps.details'),
        4 => __('profile_completion.steps.documents'),
        5 => __('profile_completion.steps.review'),
        6 => __('registration.steps.payment'),
    ];
    $totalSteps = count($wizardSteps);
    $currentLabel = $wizardSteps[$currentStep] ?? '';
    // Track-fill / mobile bar width: 0% on step 1 → 100% on the last step.
    $progressPct = $totalSteps > 1 ? (($currentStep - 1) / ($totalSteps - 1)) * 100 : 0;
@endphp

{{-- Rendered inside the shared public layout (nav + footer). The section wrapper
     mirrors the login page (auth/login.blade.php): a padded section + centered
     container so the wizard reads as part of the system, not a stripped-down
     standalone page. Width tracks the step: review (5) gets a wider canvas for
     its grouped summary; every other step stays in a comfortable reading column. --}}
{{-- pb-28 on mobile reserves clearance for the wizard's fixed bottom action bar
     (the shared public mobile bottom-nav is suppressed on this route); the bar
     is static from sm up, so normal padding resumes there. --}}
<section class="px-4 pb-28 pt-12 sm:px-6 sm:py-16">
<div class="mx-auto {{ $currentStep === 5 ? 'max-w-3xl' : 'max-w-2xl' }}">

    <div class="mb-7 text-center">
        <h1 class="font-display text-2xl font-semibold tracking-tight text-text sm:text-3xl">{{ __('registration.heading') }}</h1>
    </div>

    {{-- ───────────────── Progress stepper (desktop) ───────────────── --}}
    <nav class="mb-7 hidden sm:block" aria-label="{{ __('registration.heading') }}">
        <ol class="flex items-start">
            @foreach ($wizardSteps as $step => $label)
                @php
                    $isDone = $currentStep > $step;
                    $isActive = $currentStep === $step;
                @endphp
                <li class="flex flex-1 flex-col items-center {{ $loop->first ? 'items-start' : '' }} {{ $loop->last ? 'items-end' : '' }}">
                    <div class="flex w-full items-center">
                        {{-- Connector before (filled once the step is reached) --}}
                        @if (! $loop->first)
                            <span class="h-0.5 flex-1 rounded-full transition-colors duration-300 {{ $isDone || $isActive ? 'bg-brand-primary' : 'bg-border' }}"></span>
                        @else
                            <span class="flex-1"></span>
                        @endif

                        {{-- Node. Completed steps are clickable to jump back
                             (goToStep only allows earlier steps server-side, so
                             forward jumps are a no-op even if clicked). Active /
                             upcoming nodes are inert. The active node "pops" each
                             time it changes via the step-keyed wrapper below. --}}
                        @if ($isDone)
                            <button type="button"
                                    wire:click="goToStep({{ $step }})"
                                    aria-label="{{ $label }} — {{ __('registration.steps.completed') }} ({{ __('registration.actions.back_previous') }})"
                                    class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-full bg-brand-primary text-sm font-semibold text-white transition-all duration-300 hover:bg-brand-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/40 focus-visible:ring-offset-2 focus-visible:ring-offset-surface">
                                <i class="ph-bold ph-check text-base" aria-hidden="true"></i>
                            </button>
                        @else
                            <span wire:key="node-{{ $step }}-{{ $isActive ? 'on' : 'off' }}"
                                @class([
                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold transition-all duration-300',
                                'wz-node-pop bg-brand-primary text-white ring-4 ring-brand-primary/20' => $isActive,
                                'border border-border bg-surface text-text-muted' => ! $isActive,
                            ])
                            @if ($isActive) aria-current="step" @endif>
                                {{ $step }}
                            </span>
                        @endif

                        {{-- Connector after --}}
                        @if (! $loop->last)
                            <span class="h-0.5 flex-1 rounded-full transition-colors duration-300 {{ $isDone ? 'bg-brand-primary' : 'bg-border' }}"></span>
                        @else
                            <span class="flex-1"></span>
                        @endif
                    </div>
                    <span class="mt-2 text-center text-xs {{ $isActive ? 'font-semibold text-brand-primary' : ($isDone ? 'font-medium text-text' : 'text-text-muted') }}">
                        {{ $label }}
                    </span>
                </li>
            @endforeach
        </ol>
    </nav>

    {{-- ───────────────── Progress stepper (mobile) ───────────────── --}}
    <div class="mb-6 sm:hidden">
        <div class="mb-2 flex items-baseline justify-between">
            <span class="text-sm font-semibold text-brand-primary">
                {{ __('registration.steps.step_of', ['current' => $currentStep, 'total' => $totalSteps]) }}
            </span>
            <span class="text-sm font-medium text-text">{{ $currentLabel }}</span>
        </div>
        <div class="h-1.5 w-full overflow-hidden rounded-full bg-border" role="progressbar" aria-valuenow="{{ $currentStep }}" aria-valuemin="1" aria-valuemax="{{ $totalSteps }}">
            <span class="block h-full rounded-full bg-brand-primary transition-[width] duration-300 ease-out" style="width: {{ max(8, $progressPct) }}%"></span>
        </div>
    </div>

    {{-- Alpine controller for the card: autofocus first control on each step,
         Enter-to-advance, and focus/scroll/shake the first invalid field after a
         failed Continue/Submit (driven by the `wizard-validation-failed` event
         dispatched from the component). All motion respects prefers-reduced-motion
         via the layout's global reduce block. --}}
    {{-- Card matches the system convention (see auth/login.blade.php):
         rounded-2xl + border-border + bg-surface-alt + the soft brand-tinted
         shadow, so the wizard card is visually identical to login/other cards. --}}
    <div class="rounded-2xl border border-border bg-surface-alt p-6 shadow-lg shadow-brand-primary/10 sm:p-8"
         x-data="registrationWizard()"
         x-on:wizard-validation-failed.window="focusError($event.detail)">

        {{-- Step panel. The wire:key is bound to the current step so Livewire
             swaps the wrapper element on every step change, which re-fires the
             wz-step-enter animation (subtle fade + slight rise). --}}
        <div wire:key="wizard-step-{{ $currentStep }}"
             class="wz-step-enter"
             x-init="onStepRendered()">

        {{-- ───────────────── Step 1: Membership Type ───────────────── --}}
        @if ($currentStep === 1)
            <div class="space-y-5">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.select_type') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('registration.type.intro') }}</p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($membershipTypes as $t)
                        @php
                            $typeName = $locale === 'ne' ? ($t['name_ne'] ?: $t['name_en']) : $t['name_en'];
                            $charge = (float) $t['default_renewal_charge'];
                        @endphp
                        <label class="group relative flex cursor-pointer items-start gap-3 rounded-2xl border border-border bg-surface p-4 shadow-sm transition-all duration-150 hover:border-brand-primary/50 has-[:checked]:border-brand-primary has-[:checked]:bg-brand-primary/5 has-[:checked]:ring-1 has-[:checked]:ring-brand-primary/30">
                            <input type="radio" wire:model.live="membershipTypeId" value="{{ $t['id'] }}" class="peer sr-only" @if ($loop->first) data-wz-autofocus @endif>
                            {{-- Custom radio indicator --}}
                            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-border bg-surface transition-colors peer-checked:border-brand-primary peer-checked:bg-brand-primary">
                                <i class="ph-bold ph-check text-[11px] text-white opacity-0 transition-opacity peer-checked:opacity-100" aria-hidden="true"></i>
                            </span>
                            <span class="min-w-0">
                                <span class="block font-medium text-text">{{ $typeName }}</span>
                                <span class="mt-0.5 block text-sm {{ $charge > 0 ? 'font-medium text-brand-primary' : 'text-status-success' }}">
                                    {{ $charge > 0 ? 'NPR '.number_format($charge, 2) : __('registration.type.free') }}
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('membershipTypeId') <p class="wz-error">{{ $message }}</p> @enderror

                @include('livewire.public.partials.wizard-actions', [
                    'showBack' => false,
                    'continueAction' => 'selectType',
                    'continueLabel' => __('registration.actions.continue_next'),
                ])
            </div>
        @endif

        {{-- ───────────────── Step 2: Account Details ───────────────── --}}
        @if ($currentStep === 2)
            <div class="space-y-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-text">{{ __('registration.steps.account') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('registration.account.intro') }}</p>
                </div>

                {{-- Inline, on-blur validation: each field validates when the
                     user leaves it (wire:model.blur → updated()). Valid fields
                     get a soft success border + trailing check; invalid fields
                     get the danger border + a message underneath. The on-Continue
                     validate() in saveAccount() stays authoritative. --}}
                <div class="grid gap-x-4 gap-y-5 sm:grid-cols-2"
                     x-on:keydown.enter.prevent="$wire.saveAccount()">
                    {{-- Full Name --}}
                    <div class="sm:col-span-2">
                        <label class="wz-label" for="wz-name">{{ $locale === 'ne' ? __('registration.labels.full_name_ne') : __('registration.labels.full_name_en') }} <span class="text-status-danger" aria-hidden="true">*</span></label>
                        <div class="relative">
                            <input id="wz-name" type="text" wire:model.blur="name" data-wz-autofocus
                                   autocomplete="name"
                                   class="wz-input @error('name') wz-input--error @elseif($name) wz-input--valid @enderror @if($name)pr-9 @endif">
                            @if ($name) @unless($errors->has('name')) <i class="ph-bold ph-check pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-status-success" aria-hidden="true"></i> @endunless @endif
                        </div>
                        @error('name') <p class="wz-error">{{ $message }}</p> @enderror
                    </div>

                    {{-- Email --}}
                    <div>
                        <label class="wz-label" for="wz-email">{{ $locale === 'ne' ? __('registration.labels.email_ne') : __('registration.labels.email_en') }} <span class="text-status-danger" aria-hidden="true">*</span></label>
                        <div class="relative">
                            <input id="wz-email" type="email" wire:model.blur="email" autocomplete="email"
                                   class="wz-input @error('email') wz-input--error @elseif($email) wz-input--valid @enderror @if($email)pr-9 @endif">
                            <span wire:loading.flex wire:target="email" class="absolute right-3 top-1/2 -translate-y-1/2 items-center text-text-muted"><i class="ph ph-circle-notch animate-spin" aria-hidden="true"></i></span>
                            @if ($email) @unless($errors->has('email')) <i wire:loading.remove wire:target="email" class="ph-bold ph-check pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-status-success" aria-hidden="true"></i> @endunless @endif
                        </div>
                        @error('email') <p class="wz-error">{{ $message }}</p> @enderror
                    </div>

                    {{-- Phone --}}
                    <div>
                        <label class="wz-label" for="wz-phone">{{ $locale === 'ne' ? __('registration.labels.phone_ne') : __('registration.labels.phone_en') }} <span class="text-status-danger" aria-hidden="true">*</span></label>
                        <div class="relative">
                            <input id="wz-phone" type="tel" wire:model.blur="phone" autocomplete="tel" inputmode="tel"
                                   class="wz-input @error('phone') wz-input--error @elseif($phone) wz-input--valid @enderror @if($phone)pr-9 @endif">
                            @if ($phone) @unless($errors->has('phone')) <i class="ph-bold ph-check pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-status-success" aria-hidden="true"></i> @endunless @endif
                        </div>
                        @error('phone') <p class="wz-error">{{ $message }}</p> @enderror
                    </div>

                    {{-- Password (single field with show/hide eye toggle) --}}
                    <div class="sm:col-span-2" x-data="{ show: false }">
                        <label class="wz-label" for="wz-password">{{ $locale === 'ne' ? __('registration.labels.password_ne') : __('registration.labels.password_en') }} <span class="text-status-danger" aria-hidden="true">*</span></label>
                        <div class="relative">
                            <input id="wz-password"
                                   :type="show ? 'text' : 'password'"
                                   type="password"
                                   wire:model.blur="password"
                                   autocomplete="new-password"
                                   class="wz-input pr-11 @error('password') wz-input--error @enderror">
                            {{-- Accessible show/hide toggle. Alpine ships with Livewire on this
                                 page, so x-data is available here. --}}
                            <button type="button"
                                    @click="show = !show"
                                    :aria-label="show ? '{{ __('registration.actions.hide_password') }}' : '{{ __('registration.actions.show_password') }}'"
                                    :aria-pressed="show.toString()"
                                    tabindex="0"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 flex h-8 w-8 items-center justify-center rounded-md text-text-muted transition-colors hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/40">
                                <i class="ph-bold ph-eye text-lg" x-show="!show" aria-hidden="true"></i>
                                <i class="ph-bold ph-eye-slash text-lg" x-show="show" x-cloak aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password') <p class="wz-error">{{ $message }}</p> @else <p class="wz-help">{{ __('registration.validation.password_min') }}</p> @enderror
                    </div>
                </div>

                @include('livewire.public.partials.wizard-actions', [
                    'showBack' => true,
                    'backAction' => 'goToStep(1)',
                    'continueAction' => 'saveAccount',
                    'continueLabel' => __('registration.actions.continue_next'),
                ])
            </div>
        @endif

        {{-- ───────────────── Step 3: Dynamic Details ───────────────── --}}
        @if ($currentStep === 3)
            @php $addressKinds = $this->addressKinds(); @endphp
            <div class="space-y-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.fill_details') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('registration.details.intro') }}</p>
                </div>

                @if (empty($fields) && empty($addressKinds))
                    <p class="rounded-lg border border-border bg-surface-alt px-4 py-6 text-center text-sm text-text-muted">{{ __('profile_completion.no_fields') }}</p>
                @else
                    {{-- Enter in any single-line text field advances the step (Enter
                         inside selects/textareas is left to the browser). --}}
                    <div class="grid gap-x-4 gap-y-5 sm:grid-cols-2"
                         x-on:keydown.enter="if ($event.target.tagName === 'INPUT' && $event.target.type !== 'file') { $event.preventDefault(); $wire.saveFields(); }">
                        {{-- ONE ordered sequence: the tenant's dynamic fields and the
                             address pickers, interleaved by `order_index`.

                             The address block used to be a slab ABOVE this grid, so the
                             form asked a member for their country before it asked their
                             father's name — reported by the owner as "index is mismatch".
                             addressOrderedItems() anchors each kind on the order_index of
                             the legacy address registration field it supersedes, so the
                             picker lands exactly where the TENANT put the address in
                             their own form. See WithAddressCapture::addressOrderedItems().

                             For a tenant without address capture this yields the same
                             fields in the same order — the grid is byte-identical. --}}
                        @foreach ($this->addressOrderedItems($fields) as $item)
                            @if ($item['type'] === 'address')
                                @php $picker = $this->addressPickerFor($item['kind']); @endphp
                                <div class="sm:col-span-2">
                                    <x-address.picker
                                        :kind="$item['kind']"
                                        :fields="$picker['fields']"
                                        :searchable="$picker['searchable']"
                                        :countries="$picker['countries']"
                                        :values="$picker['values']"
                                        :required="$picker['required']" />
                                </div>
                                @continue
                            @endif

                            @php
                                $field = $item['field'];
                                $code = $field['code'];
                                $label = $locale === 'ne' ? ($field['label_ne'] ?: $field['label_en']) : $field['label_en'];
                                $help = $locale === 'ne' ? ($field['help_text_ne'] ?? null) : ($field['help_text_en'] ?? null);
                                $placeholder = $locale === 'ne' ? ($field['placeholder_ne'] ?? '') : ($field['placeholder_en'] ?? '');
                                $isRequired = ($field['requirement'] ?? null) === 'required';
                                $isWide = in_array($field['field_type'], ['checkbox', 'radio', 'location', 'file'], true);
                                $hasError = $errors->has('fieldValues.'.$code) || $errors->has('fieldFiles.'.$code);
                            @endphp

                            <div class="space-y-1 {{ $isWide ? 'sm:col-span-2' : '' }}">
                                <label class="wz-label">
                                    {{ $label }}
                                    @if ($isRequired)
                                        <span class="text-status-danger" aria-hidden="true">*</span>
                                    @endif
                                </label>

                                @switch($field['field_type'])
                                    @case('text')
                                    @case('number')
                                    @case('email')
                                    @case('phone')
                                        <input type="{{ $field['field_type'] === 'phone' ? 'tel' : $field['field_type'] }}"
                                               wire:model.defer="fieldValues.{{ $code }}"
                                               placeholder="{{ $placeholder }}"
                                               @if ($loop->first) data-wz-autofocus @endif
                                               class="wz-input {{ $hasError ? 'wz-input--error' : '' }}">
                                        @break

                                    @case('date')
                                        @php
                                            $dateAllowed = \App\Support\Forms\CalendarSystem::normalize(
                                                $field['options']['allowed_calendars'] ?? null,
                                                $calendarConfig->defaultCalendar
                                            );
                                            // The stored value is the structured date array
                                            // (['calendar','date','bs'=>[...]]). Always hand the
                                            // composite-date a string|null $value and an array|null
                                            // $valueBs — never the raw array as $value — so the
                                            // component's preg_match() can never receive an array
                                            // (the prod 500). The component is also defensive, but
                                            // keep the caller correct as the first line of defence.
                                            $dateValue = $fieldValues[$code] ?? null;
                                            if (is_array($dateValue)) {
                                                $preDate = (isset($dateValue['date']) && is_string($dateValue['date']) && $dateValue['date'] !== '')
                                                    ? $dateValue['date']
                                                    : null;
                                                $preBs   = (isset($dateValue['bs']) && is_array($dateValue['bs'])) ? $dateValue['bs'] : null;
                                            } else {
                                                $preDate = (is_string($dateValue) && $dateValue !== '') ? $dateValue : null;
                                                $preBs   = null;
                                            }
                                        @endphp
                                        <x-forms.composite-date
                                            :wire-model="'fieldValues.'.$code"
                                            :allowed="$dateAllowed"
                                            :mode="$calendarConfig->bothRenderMode"
                                            :default="$calendarConfig->defaultCalendar"
                                            :required="$isRequired"
                                            :value="$preDate"
                                            :value-bs="$preBs"
                                            :locale="app()->getLocale()" />
                                        @break

                                    @case('select')
                                        <div class="relative">
                                            <select wire:model.defer="fieldValues.{{ $code }}" class="wz-select {{ $hasError ? 'wz-input--error' : '' }}">
                                                <option value="">{{ __('profile_completion.select_option') }}</option>
                                                @foreach ($field['options'] ?? [] as $option)
                                                    <option value="{{ $option['value'] }}">
                                                        {{ $locale === 'ne' ? ($option['label_ne'] ?? $option['label_en'] ?? $option['value']) : ($option['label_en'] ?? $option['value']) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <i class="ph ph-caret-down pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-text-muted" aria-hidden="true"></i>
                                        </div>
                                        @break

                                    @case('radio')
                                        <div class="flex flex-wrap gap-x-5 gap-y-2 pt-1">
                                            @foreach ($field['options'] ?? [] as $option)
                                                <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-text">
                                                    <input type="radio"
                                                           wire:model.defer="fieldValues.{{ $code }}"
                                                           value="{{ $option['value'] }}"
                                                           class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                                    {{ $locale === 'ne' ? ($option['label_ne'] ?? $option['label_en'] ?? $option['value']) : ($option['label_en'] ?? $option['value']) }}
                                                </label>
                                            @endforeach
                                        </div>
                                        @break

                                    @case('checkbox')
                                        <div class="flex flex-wrap gap-x-5 gap-y-2 pt-1">
                                            @foreach ($field['options'] ?? [] as $option)
                                                <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-text">
                                                    <input type="checkbox"
                                                           wire:model.defer="fieldValues.{{ $code }}"
                                                           value="{{ $option['value'] }}"
                                                           class="h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary/40">
                                                    {{ $locale === 'ne' ? ($option['label_ne'] ?? $option['label_en'] ?? $option['value']) : ($option['label_en'] ?? $option['value']) }}
                                                </label>
                                            @endforeach
                                        </div>
                                        @break

                                    @case('location')
                                        <x-registration.location-field
                                            :field-code="$field['code']"
                                            :level="$field['options']['level'] ?? 'district'"
                                            :wire-key-prefix="'fieldValues.'.$field['code']"
                                            :current-province-id="$fieldValues[$field['code']]['province_id'] ?? null"
                                            :current-district-id="$fieldValues[$field['code']]['district_id'] ?? null"
                                        />
                                        @break

                                    @case('file')
                                        @php
                                            // Per-field upload config. accept[] is a list of MIME
                                            // strings; map to the native input `accept` attribute so
                                            // the OS picker pre-filters. The hard gate is server-side
                                            // (updatedFieldFiles validates mimetypes + max_kb).
                                            $multiple = (bool) ($field['options']['multiple'] ?? false);
                                            $accept = implode(',', array_filter((array) ($field['options']['accept'] ?? [])));
                                            $maxKb = (int) ($field['options']['max_kb'] ?? 0);
                                            // Pre-build the hint line (accepted types · max size) here so
                                            // the blade avoids back-to-back inline @if/@endif inside the
                                            // @switch, which the Blade compiler mis-pairs.
                                            $acceptHint = $accept !== '' ? str_replace(['image/', 'application/'], '', $accept) : __('registration.file.any_type');
                                            if ($maxKb > 0) {
                                                $acceptHint .= ' · '.__('registration.file.max_size', ['size' => $maxKb]);
                                            }
                                            // The stored answer is a files.id (single) or array of ids.
                                            // Resolve to File models so we can show original filenames.
                                            $answer = $fieldValues[$code] ?? null;
                                            $fileIds = is_array($answer) ? array_values(array_filter($answer)) : (filled($answer) ? [$answer] : []);
                                            $uploadedFiles = ! empty($fileIds)
                                                ? \App\Models\File::whereIn('id', $fileIds)->get()->keyBy('id')
                                                : collect();
                                        @endphp

                                        <div class="space-y-2">
                                            @if ($uploadedFiles->isNotEmpty())
                                                <ul class="space-y-1.5">
                                                    @foreach ($fileIds as $i => $fid)
                                                        @php $uf = $uploadedFiles->get($fid); @endphp
                                                        <li class="flex items-center justify-between gap-3 rounded-lg border border-border bg-surface px-3 py-2">
                                                            <span class="inline-flex min-w-0 items-center gap-2 text-sm text-text">
                                                                <i class="ph ph-file-text shrink-0 text-base text-brand-primary" aria-hidden="true"></i>
                                                                <span class="truncate">{{ $uf?->original_name ?? __('registration.file.uploaded') }}</span>
                                                            </span>
                                                            <button type="button"
                                                                    wire:click="removeFieldFile('{{ $code }}', {{ (int) $fid }})"
                                                                    class="shrink-0 text-xs font-medium text-status-danger underline-offset-2 transition-colors hover:underline">
                                                                {{ __('registration.file.remove') }}
                                                            </button>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif

                                            {{-- Upload dropzone. The whole label is clickable; the
                                                 native file input is visually hidden but keeps
                                                 wire:model intact so Livewire uploads it, firing
                                                 updatedFieldFiles() to validate + store + set the id. --}}
                                            <label class="group relative flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed {{ $hasError ? 'border-status-danger/60' : 'border-border' }} px-4 py-6 text-center transition-colors hover:border-brand-primary/60 hover:bg-brand-primary/5 has-[:focus]:border-brand-primary">
                                                <input type="file"
                                                       wire:model="fieldFiles.{{ $code }}"
                                                       @if ($accept) accept="{{ $accept }}" @endif
                                                       @if ($multiple) multiple @endif
                                                       class="sr-only">

                                                <div wire:loading.remove wire:target="fieldFiles.{{ $code }}" class="flex flex-col items-center gap-2">
                                                    <i class="ph ph-upload-simple text-2xl text-text-muted transition-colors group-hover:text-brand-primary" aria-hidden="true"></i>
                                                    <span class="text-sm font-medium text-text">
                                                        {{ $uploadedFiles->isNotEmpty() && $multiple ? __('registration.file.add_another') : __('registration.file.click_to_upload') }}
                                                    </span>
                                                    <span class="text-xs text-text-muted">{{ $acceptHint }}</span>
                                                </div>

                                                <div wire:loading.flex wire:target="fieldFiles.{{ $code }}" class="flex-col items-center gap-2">
                                                    <i class="ph ph-circle-notch animate-spin text-2xl text-brand-primary" aria-hidden="true"></i>
                                                    <span class="text-sm text-text-muted">{{ __('registration.file.uploading') }}</span>
                                                </div>
                                            </label>
                                        </div>

                                        @error('fieldFiles.'.$code)
                                            <p class="wz-error">{{ $message }}</p>
                                        @enderror
                                        @break
                                @endswitch

                                @if ($help)
                                    <p class="wz-help">{{ $help }}</p>
                                @endif

                                @error('fieldValues.'.$code)
                                    <p class="wz-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                @endif

                @include('livewire.public.partials.wizard-actions', [
                    'showBack' => true,
                    'backAction' => 'goToStep(2)',
                    'continueAction' => 'saveFields',
                    'continueLabel' => __('registration.actions.continue_next'),
                ])
            </div>
        @endif

        {{-- ───────────────── Step 4: Documents ───────────────── --}}
        @if ($currentStep === 4)
            <div class="space-y-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.documents_step') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('registration.documents.intro') }}</p>
                </div>

                @if (empty($documentRequirements))
                    <p class="rounded-lg border border-border bg-surface-alt px-4 py-6 text-center text-sm text-text-muted">{{ __('profile_completion.no_documents') }}</p>
                @else
                    <div class="space-y-4">
                        @foreach ($documentRequirements as $req)
                            @php
                                $docId = $req['document_type_id'];
                                $docName = $locale === 'ne' ? ($req['name_ne'] ?: $req['name_en']) : $req['name_en'];
                                $docDesc = $locale === 'ne' ? ($req['description_ne'] ?? null) : ($req['description_en'] ?? null);
                                $isRequired = ($req['requirement'] ?? null) === 'required';
                                $hasFile = isset($documentFiles[$docId]) && $documentFiles[$docId];
                            @endphp

                            <div class="rounded-xl border border-border p-4">
                                <div class="mb-3 flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-text">{{ $docName }}</p>
                                        @if ($docDesc)
                                            <p class="mt-0.5 text-xs text-text-muted">{{ $docDesc }}</p>
                                        @endif
                                    </div>
                                    @if ($isRequired)
                                        <span class="shrink-0 rounded-full bg-status-danger/10 px-2.5 py-0.5 text-xs font-semibold text-status-danger">{{ __('registration.documents.required') }}</span>
                                    @else
                                        <span class="shrink-0 rounded-full bg-surface-alt px-2.5 py-0.5 text-xs font-semibold text-text-muted">{{ __('registration.documents.optional') }}</span>
                                    @endif
                                </div>

                                {{-- Upload dropzone: the whole label is clickable; the native
                                     file input is visually hidden but keeps wire:model intact. --}}
                                <label class="group relative flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border px-4 py-6 text-center transition-colors hover:border-brand-primary/60 hover:bg-brand-primary/5 has-[:focus]:border-brand-primary">
                                    <input type="file"
                                           wire:model="documentFiles.{{ $docId }}"
                                           class="sr-only">

                                    <div wire:loading.remove wire:target="documentFiles.{{ $docId }}" class="flex flex-col items-center gap-2">
                                        @if ($hasFile)
                                            <i class="ph ph-file-text text-2xl text-brand-primary" aria-hidden="true"></i>
                                            <span class="text-sm font-medium text-text">{{ $documentFiles[$docId]->getClientOriginalName() }}</span>
                                            <span class="text-xs font-medium text-brand-primary">{{ __('registration.documents.change_file') }}</span>
                                        @else
                                            <i class="ph ph-upload-simple text-2xl text-text-muted transition-colors group-hover:text-brand-primary" aria-hidden="true"></i>
                                            <span class="text-sm font-medium text-text">{{ __('registration.documents.click_to_upload', ['name' => $docName]) }}</span>
                                            <span class="text-xs text-text-muted">
                                                {{ __('registration.documents.allowed_hint') }}@if (! empty($req['max_size_kb'])) &middot; {{ __('registration.documents.max_size', ['size' => $req['max_size_kb']]) }}@endif
                                            </span>
                                        @endif
                                    </div>

                                    <div wire:loading.flex wire:target="documentFiles.{{ $docId }}" class="flex-col items-center gap-2">
                                        <i class="ph ph-circle-notch animate-spin text-2xl text-brand-primary" aria-hidden="true"></i>
                                        <span class="text-sm text-text-muted">{{ __('registration.documents.uploading') }}</span>
                                    </div>
                                </label>

                                @error('documentFiles.'.$docId)
                                    <p class="wz-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                @endif

                @include('livewire.public.partials.wizard-actions', [
                    'showBack' => true,
                    'backAction' => 'previousStep',
                    'continueAction' => 'saveDocuments',
                    'continueLabel' => __('registration.actions.continue_next'),
                    'loadingOnContinue' => true,
                ])
            </div>
        @endif

        {{-- ───────────────── Step 5: Review & Submit ───────────────── --}}
        @if ($currentStep === 5)
            @php $selectedType = collect($membershipTypes)->firstWhere('id', $membershipTypeId); @endphp
            <div class="space-y-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.review_step') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('registration.review.intro') }}</p>
                </div>

                {{-- Membership Type --}}
                <section class="rounded-xl border border-border">
                    <h3 class="border-b border-border px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('profile_completion.steps.type') }}</h3>
                    <div class="px-4 py-3">
                        <p class="text-sm font-medium text-text">{{ $selectedType ? ($locale === 'ne' ? ($selectedType['name_ne'] ?: $selectedType['name_en']) : $selectedType['name_en']) : '-' }}</p>
                    </div>
                </section>

                {{-- Account --}}
                <section class="rounded-xl border border-border">
                    <h3 class="border-b border-border px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('registration.steps.account') }}</h3>
                    <dl class="divide-y divide-border">
                        <div class="flex items-start justify-between gap-4 px-4 py-2.5">
                            <dt class="text-xs text-text-muted">{{ __('registration.labels.full_name') }}</dt>
                            <dd class="text-right text-sm text-text">{{ $name ?: '-' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 px-4 py-2.5">
                            <dt class="text-xs text-text-muted">{{ __('registration.labels.email') }}</dt>
                            <dd class="text-right text-sm text-text">{{ $email ?: '-' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 px-4 py-2.5">
                            <dt class="text-xs text-text-muted">{{ $locale === 'ne' ? __('registration.labels.phone_ne') : __('registration.labels.phone_en') }}</dt>
                            <dd class="text-right text-sm text-text">{{ $phone ?: '-' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 px-4 py-2.5">
                            <dt class="text-xs text-text-muted">{{ __('registration.labels.password') }}</dt>
                            <dd class="text-right text-sm tracking-widest text-text">{{ $password ? str_repeat('•', 8) : '-' }}</dd>
                        </div>
                    </dl>
                </section>

                {{-- Dynamic Fields --}}
                @if (! empty($fields))
                    <section class="rounded-xl border border-border">
                        <h3 class="border-b border-border px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('profile_completion.steps.details') }}</h3>
                        <dl class="divide-y divide-border">
                            @foreach ($fields as $field)
                                @php
                                    $fLabel = $locale === 'ne' ? ($field['label_ne'] ?: $field['label_en']) : $field['label_en'];
                                    $val = $fieldValues[$field['code']] ?? null;
                                    if ($field['field_type'] === 'location' && is_array($val)) {
                                        $display = collect($val)->filter()->implode(' / ');
                                    } elseif ($field['field_type'] === 'date' && is_array($val)) {
                                        // Structured date value: show the AD date string, or the BS
                                        // triplet formatted as Y-M-D when calendar=bs.
                                        if (($val['calendar'] ?? 'ad') === 'bs') {
                                            $bs = $val['bs'] ?? [];
                                            $display = collect([$bs['y'] ?? '', $bs['m'] ?? '', $bs['d'] ?? ''])->filter()->implode('-');
                                        } else {
                                            $display = (string) ($val['date'] ?? '');
                                        }
                                    } elseif (is_array($val)) {
                                        $display = implode(', ', $val);
                                    } else {
                                        $display = (string) $val;
                                    }
                                @endphp
                                <div class="flex items-start justify-between gap-4 px-4 py-2.5">
                                    <dt class="text-xs text-text-muted">{{ $fLabel }}</dt>
                                    <dd class="text-right text-sm text-text">{{ $display !== '' ? $display : '-' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endif

                {{-- Documents --}}
                @if (! empty($documentData))
                    <section class="rounded-xl border border-border">
                        <h3 class="border-b border-border px-4 py-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('profile_completion.steps.documents') }}</h3>
                        <ul class="divide-y divide-border">
                            @foreach ($documentRequirements as $req)
                                @php $entry = $documentData[$req['document_type_id']] ?? null; @endphp
                                @if ($entry)
                                    <li class="flex items-center justify-between gap-4 px-4 py-2.5">
                                        <span class="text-xs text-text-muted">{{ $locale === 'ne' ? ($req['name_ne'] ?: $req['name_en']) : $req['name_en'] }}</span>
                                        <span class="inline-flex items-center gap-1.5 text-right text-sm text-text">
                                            <i class="ph ph-check-circle text-base text-status-success" aria-hidden="true"></i>
                                            {{ $entry['original_name'] ?? '-' }}
                                        </span>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    </section>
                @endif

                {{-- Accept Terms --}}
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-surface-alt p-4 has-[:checked]:border-brand-primary/40 has-[:checked]:bg-brand-primary/5">
                    <input type="checkbox" wire:model="acceptTerms" class="mt-0.5 h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary/40">
                    <span class="text-sm text-text">{{ __('profile_completion.accept_terms') }}</span>
                </label>
                @error('acceptTerms')
                    <p class="wz-error">{{ $message }}</p>
                @enderror

                @if ($errors->any())
                    <div class="rounded-xl border border-status-danger/30 bg-status-danger/5 p-4">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $error)
                                <li class="text-sm text-status-danger">{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @include('livewire.public.partials.wizard-actions', [
                    'showBack' => true,
                    'backAction' => 'previousStep',
                    'continueAction' => 'submit',
                    'continueLabel' => __('registration.actions.submit_request'),
                    'loadingOnContinue' => true,
                ])
            </div>
        @endif

        {{-- ───────────────── Step 6: Payment ───────────────── --}}
        @if ($currentStep === 6)
            <div class="space-y-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-text">{{ __('registration.payment.heading') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('registration.payment.intro') }}</p>
                </div>

                {{-- Fee — prominent --}}
                <div class="rounded-xl border border-brand-primary/20 bg-brand-primary/5 px-5 py-5 text-center">
                    <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('registration.payment.fee_label') }}</p>
                    <p class="mt-1 text-3xl font-bold text-brand-primary">NPR {{ number_format($paymentAmount, 2) }}</p>
                </div>

                @error('payment')
                    <p class="rounded-xl border border-status-danger/30 bg-status-danger/5 px-4 py-3 text-sm text-status-danger">{{ $message }}</p>
                @enderror

                {{-- Org-wide payment QR + details (additive; per-account list still rendered below) --}}
                <x-public.payment-qr-card />

                {{-- Bank transfer (manual slip) --}}
                <div class="space-y-4 rounded-xl border border-border p-4">
                    <h3 class="text-sm font-semibold text-text">{{ __('registration.payment.methods_heading') }}</h3>

                    @php
                        $bankMethods = collect($paymentMethods)->filter(
                            fn ($m) => $m->driver === \App\Models\PaymentMethod::DRIVER_MANUAL_SLIP
                        );
                        $hasAccounts = $bankMethods->flatMap(fn ($m) => $m->paymentAccounts)->isNotEmpty();
                    @endphp

                    @if ($hasAccounts)
                        <p class="text-xs text-text-muted">{{ __('registration.payment.choose_account') }}</p>
                        <div class="space-y-2.5">
                            @foreach ($bankMethods as $method)
                                @if ($method->instructions_en || $method->instructions_ne)
                                    <p class="text-xs text-text">{{ $locale === 'ne' ? ($method->instructions_ne ?: $method->instructions_en) : $method->instructions_en }}</p>
                                @endif
                                @foreach ($method->paymentAccounts as $account)
                                    <label class="group flex cursor-pointer items-start justify-between gap-4 rounded-2xl border border-border bg-surface p-4 shadow-sm transition-all hover:border-brand-primary/50 has-[:checked]:border-brand-primary has-[:checked]:bg-brand-primary/5 has-[:checked]:ring-1 has-[:checked]:ring-brand-primary/30">
                                        <span class="min-w-0 text-sm">
                                            <span class="block font-semibold text-text">{{ $account->label ?: ($locale === 'ne' ? ($account->bank_name_ne ?: $account->bank_name_en) : $account->bank_name_en) }}</span>
                                            <span class="mt-0.5 block text-xs text-text-muted">{{ $locale === 'ne' ? ($account->account_name_ne ?: $account->account_name_en) : $account->account_name_en }} — {{ $account->account_number }}</span>
                                            @php $bank = $locale === 'ne' ? ($account->bank_name_ne ?: $account->bank_name_en) : $account->bank_name_en; @endphp
                                            @if ($bank)
                                                <span class="block text-xs text-text-muted">{{ $bank }}@if($account->branch_en) • {{ $locale === 'ne' ? ($account->branch_ne ?: $account->branch_en) : $account->branch_en }} @endif</span>
                                            @endif
                                            @if ($account->instructions_en || $account->instructions_ne)
                                                <span class="mt-1 block text-xs text-text">{{ $locale === 'ne' ? ($account->instructions_ne ?: $account->instructions_en) : $account->instructions_en }}</span>
                                            @endif
                                        </span>
                                        <input type="radio" wire:model="selectedPaymentMethodId" value="{{ $account->id }}" class="sr-only">
                                        <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-border bg-surface transition-colors group-has-[:checked]:border-brand-primary group-has-[:checked]:bg-brand-primary">
                                            <i class="ph-bold ph-check text-[11px] text-white opacity-0 transition-opacity group-has-[:checked]:opacity-100" aria-hidden="true"></i>
                                        </span>
                                    </label>
                                @endforeach
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-text-muted">{{ __('registration.payment.no_accounts') }}</p>
                    @endif

                    {{-- Slip dropzone — the slip is OPTIONAL ("pay later / in person") --}}
                    <div class="space-y-2">
                        <label class="wz-label">{{ __('registration.payment.slip_label') }}</label>
                        <p class="text-xs text-text-muted">{{ __('registration.payment.slip_optional_note') }}</p>
                        @php $hasSlip = (bool) $paymentSlip; @endphp
                        <label class="group relative flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border px-4 py-6 text-center transition-colors hover:border-brand-primary/60 hover:bg-brand-primary/5">
                            <input type="file" wire:model="paymentSlip" accept=".pdf,.jpg,.jpeg,.png" class="sr-only">
                            <div wire:loading.remove wire:target="paymentSlip" class="flex flex-col items-center gap-2">
                                @if ($hasSlip)
                                    <i class="ph ph-file-text text-2xl text-brand-primary" aria-hidden="true"></i>
                                    <span class="text-sm font-medium text-text">{{ is_object($paymentSlip) && method_exists($paymentSlip, 'getClientOriginalName') ? $paymentSlip->getClientOriginalName() : __('registration.documents.change_file') }}</span>
                                    <span class="text-xs font-medium text-brand-primary">{{ __('registration.documents.change_file') }}</span>
                                @else
                                    <i class="ph ph-upload-simple text-2xl text-text-muted transition-colors group-hover:text-brand-primary" aria-hidden="true"></i>
                                    <span class="text-sm font-medium text-text">{{ __('registration.payment.slip_label') }}</span>
                                    <span class="text-xs text-text-muted">{{ __('registration.payment.slip_hint') }}</span>
                                @endif
                            </div>
                            <div wire:loading.flex wire:target="paymentSlip" class="flex-col items-center gap-2">
                                <i class="ph ph-circle-notch animate-spin text-2xl text-brand-primary" aria-hidden="true"></i>
                                <span class="text-sm text-text-muted">{{ __('registration.documents.uploading') }}</span>
                            </div>
                        </label>
                        @error('paymentSlip') <p class="wz-error">{{ $message }}</p> @enderror
                        <button type="button"
                                wire:click="payWithSlip"
                                wire:loading.attr="disabled"
                                class="btn-primary w-full justify-center">
                            <span wire:loading.remove wire:target="payWithSlip" class="inline-flex items-center gap-2">
                                {{ $hasSlip ? __('registration.payment.submit_slip') : __('registration.payment.submit_without_slip') }}
                            </span>
                            <span wire:loading wire:target="payWithSlip" class="inline-flex items-center gap-2">
                                <i class="ph ph-circle-notch animate-spin" aria-hidden="true"></i>
                                {{ __('registration.payment.submitting') }}
                            </span>
                        </button>
                    </div>
                </div>

                {{-- eSewa online --}}
                @if (collect($paymentMethods)->contains(fn ($m) => $m->driver === \App\Models\PaymentMethod::DRIVER_ESEWA))
                    <div class="flex items-center gap-3 text-xs uppercase tracking-wide text-text-muted">
                        <span class="h-px flex-1 bg-border"></span>
                        {{ __('registration.payment.or') }}
                        <span class="h-px flex-1 bg-border"></span>
                    </div>

                    <div class="space-y-3 rounded-xl border border-border p-4">
                        <h3 class="text-sm font-semibold text-text">{{ __('registration.payment.esewa_heading') }}</h3>
                        <p class="text-xs text-text-muted">{{ __('registration.payment.esewa_intro') }}</p>
                        <button type="button"
                                wire:click="payWithEsewa"
                                wire:loading.attr="disabled"
                                class="inline-flex h-11 min-h-[44px] w-full items-center justify-center gap-2 rounded-lg bg-[#60bb46] px-6 text-sm font-semibold text-white transition-opacity duration-150 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#60bb46]/40 focus-visible:ring-offset-2 focus-visible:ring-offset-surface disabled:pointer-events-none disabled:opacity-60">
                            <span wire:loading.remove wire:target="payWithEsewa">{{ __('registration.payment.pay_with_esewa') }}</span>
                            <span wire:loading wire:target="payWithEsewa" class="inline-flex items-center gap-2">
                                <i class="ph ph-circle-notch animate-spin" aria-hidden="true"></i>
                                {{ __('registration.payment.redirecting') }}
                            </span>
                        </button>
                    </div>
                @endif

                {{-- Pay later --}}
                <div class="pt-1 text-center">
                    <a href="{{ route('register.submitted') }}" class="text-sm text-text-muted underline underline-offset-4 transition-colors hover:text-text">
                        {{ __('registration.payment.pay_later') }}
                    </a>
                </div>
            </div>
        @endif

        </div>{{-- /wizard-step wrapper --}}
    </div>

    {{-- Hidden eSewa auto-submit form. Lives outside the step panel and is
         driven by the `esewa-redirect` browser event from payWithEsewa(). The
         `scripts` stack flushes at the end of <body>, after Livewire boots. --}}
    @if ($esewaFormUrl)
        <form id="esewa-form" method="POST" action="{{ $esewaFormUrl }}" wire:ignore class="hidden">
            @foreach ($esewaFormParams as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
        </form>
    @endif
</div>
</section>

{{-- The shared public layout does not load the Phosphor icon font (the wizard
     used to ship it from its own standalone layout). The wizard relies on ph-*
     glyphs for the stepper checks, upload icons, carets and spinners, so pull
     the stylesheet in here. @push('head') is dropped from a body component (the
     head stack flushes before the body renders — see CLAUDE.md), so load it via
     the scripts stack, which flushes at the end of <body>; a <link> there is
     valid and applies to the already-rendered icons. --}}
@push('scripts')
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/bold/style.css">
@endpush

@push('scripts')
    <script>
        document.addEventListener('livewire:init', function () {
            Livewire.on('esewa-redirect', function () {
                requestAnimationFrame(function () {
                    var form = document.getElementById('esewa-form');
                    if (form) {
                        form.submit();
                    }
                });
            });

            // 419 fix: the wizard logs the applicant in at submit() (just before the
            // payment step), which rotates the session. The page is still holding the
            // pre-login CSRF token in <meta name="csrf-token"> and in Livewire's
            // config, so the next step-6 request (slip upload / payWithSlip /
            // payWithEsewa) could 419 — and a 419 makes Livewire reload /register,
            // a guest-only route that bounces the authed user to /dashboard with the
            // slip lost. On the `registration-authenticated` event we PROACTIVELY
            // fetch a fresh token from the always-public /session/csrf endpoint and
            // patch it into BOTH the <meta> tag AND window.livewireScriptConfig.csrf
            // (Livewire's getCsrfToken() reads the meta first, then the config), so
            // every subsequent step-6 request carries a token valid for the
            // post-login session. Vanilla fetch — the public layout has no Alpine.
            Livewire.on('registration-authenticated', function () {
                fetch('/session/csrf', {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                })
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (data) {
                        var token = data && data.token;
                        if (!token) {
                            return;
                        }
                        var meta = document.querySelector('meta[name="csrf-token"]');
                        if (meta) {
                            meta.setAttribute('content', token);
                        }
                        if (window.livewireScriptConfig) {
                            window.livewireScriptConfig.csrf = token;
                        }
                    })
                    .catch(function () {
                        // Best-effort: if the refresh fails, the reactive 419
                        // recovery in app.js is still the safety net.
                    });
            });
        });

        // Alpine controller for the registration wizard: autofocus the first
        // control on each step, and focus/scroll/shake the first invalid field
        // after a failed Continue/Submit. Registered on alpine:init (Alpine ships
        // with Livewire on this page). All motion is gated by the OS
        // prefers-reduced-motion setting, which the layout's global reduce block
        // already neutralises for transitions/animations.
        document.addEventListener('alpine:init', function () {
            window.Alpine.data('registrationWizard', function () {
                var prefersReducedMotion = window.matchMedia
                    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

                return {
                    onStepRendered: function () {
                        // Defer to next frame so the freshly-morphed panel is in
                        // the DOM before we move focus.
                        var self = this;
                        window.requestAnimationFrame(function () {
                            var target = self.$root.querySelector('[data-wz-autofocus]');
                            if (target && typeof target.focus === 'function') {
                                target.focus({ preventScroll: true });
                            }
                        });
                    },

                    focusError: function (detail) {
                        var field = detail && detail.field;
                        if (!field) {
                            return;
                        }

                        // Livewire renders validation-error blocks against the property
                        // name; the matching input carries wire:model[...]="field".
                        var selector = '[wire\\:model="' + field + '"],'
                            + '[wire\\:model\\.blur="' + field + '"],'
                            + '[wire\\:model\\.defer="' + field + '"],'
                            + '[wire\\:model\\.live="' + field + '"]';

                        var el = this.$root.querySelector(selector);

                        // Fall back to the id convention for the account step.
                        if (!el) {
                            var idMap = {
                                name: 'wz-name', email: 'wz-email', phone: 'wz-phone',
                                password: 'wz-password',
                            };
                            if (idMap[field]) {
                                el = document.getElementById(idMap[field]);
                            }
                        }

                        if (!el) {
                            return;
                        }

                        if (!prefersReducedMotion && typeof el.scrollIntoView === 'function') {
                            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }

                        if (typeof el.focus === 'function') {
                            el.focus({ preventScroll: prefersReducedMotion });
                        }

                        // A short shake on the field's wrapper to draw the eye.
                        if (!prefersReducedMotion) {
                            var shakeTarget = el.closest('div') || el;
                            shakeTarget.classList.remove('wz-shake');
                            // Force reflow so the animation can re-trigger.
                            void shakeTarget.offsetWidth;
                            shakeTarget.classList.add('wz-shake');
                            shakeTarget.addEventListener('animationend', function handler() {
                                shakeTarget.classList.remove('wz-shake');
                                shakeTarget.removeEventListener('animationend', handler);
                            });
                        }
                    },
                };
            });
        });
    </script>
@endpush
