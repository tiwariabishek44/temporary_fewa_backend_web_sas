<section class="mx-auto flex min-h-[70vh] w-full max-w-3xl flex-col gap-8 px-6 py-10">
    <div class="text-center">
        <h1 class="font-display text-2xl font-semibold">{{ __('profile_completion.heading') }}</h1>
        <p class="mt-2 text-sm text-text-muted">{{ __('profile_completion.subheading') }}</p>
    </div>

    {{-- Step Indicator --}}
    <nav class="flex items-center justify-center gap-2 text-sm">
        @foreach ([1 => __('profile_completion.steps.type'), 2 => __('profile_completion.steps.details'), 3 => __('profile_completion.steps.phone'), 4 => __('profile_completion.steps.documents'), 5 => __('profile_completion.steps.review')] as $step => $label)
            <button type="button" wire:click="goToStep({{ $step }})"
                class="flex items-center gap-1 {{ $currentStep === $step ? 'font-semibold text-brand-primary' : ($currentStep > $step ? 'text-text cursor-pointer' : 'text-text-muted cursor-default') }}">
                <span class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-semibold {{ $currentStep === $step ? 'bg-brand-primary text-white' : ($currentStep > $step ? 'bg-brand-primary/20 text-brand-primary' : 'border border-border text-text-muted') }}">
                    {{ $step }}
                </span>
                <span class="hidden md:inline">{{ $label }}</span>
            </button>
            @if ($step < 5)
                <span class="h-px w-6 bg-border"></span>
            @endif
        @endforeach
    </nav>

    <div class="w-full rounded-2xl border border-border bg-surface-alt p-6 shadow-sm">

        {{-- Step 1: Membership Type --}}
        @if ($currentStep === 1)
            <form wire:submit.prevent="selectMembershipType" class="space-y-6">
                <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.select_type') }}</h2>

                <div class="space-y-3">
                    @foreach ($membershipTypes as $type)
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg border p-4 transition-colors {{ $membershipTypeId == $type['id'] ? 'border-brand-primary bg-brand-primary/5' : 'border-border hover:border-brand-primary/50' }}">
                            <input type="radio" wire:model="membershipTypeId" value="{{ $type['id'] }}"
                                class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                            <div>
                                <p class="font-medium text-text">{{ $type['name_en'] }}</p>
                                @if ($type['name_ne'])
                                    <p class="text-sm text-text-muted">{{ $type['name_ne'] }}</p>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>

                @error('membershipTypeId')
                    <p class="text-sm text-danger">{{ $message }}</p>
                @enderror

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">{{ __('profile_completion.actions.continue') }}</button>
                </div>
            </form>
        @endif

        {{-- Step 2: Dynamic Fields --}}
        @if ($currentStep === 2)
            @php $addressKinds = $this->addressKinds(); @endphp
            <form wire:submit.prevent="saveFields" class="space-y-6">
                <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.fill_details') }}</h2>

                <div class="grid gap-4 md:grid-cols-2">
                    {{-- ONE ordered sequence — the tenant's dynamic fields and the address
                         pickers, interleaved by `order_index`, so the address sits where
                         the tenant put it instead of being hoisted above every field.
                         See WithAddressCapture::addressOrderedItems(). Byte-identical for
                         a tenant that never enabled address capture. --}}
                    @foreach ($this->addressOrderedItems($fields) as $item)
                        @if ($item['type'] === 'address')
                            @php $picker = $this->addressPickerFor($item['kind']); @endphp
                            <div class="md:col-span-2">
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

                        @php $field = $item['field']; @endphp

                        <div class="space-y-2 {{ in_array($field['field_type'], ['checkbox']) ? 'md:col-span-2' : '' }}">
                            <label class="text-sm font-medium text-text">
                                {{ $field['label_en'] }}
                                @if ($field['label_ne'])
                                    <span class="text-xs text-text-muted">/ {{ $field['label_ne'] }}</span>
                                @endif
                                @if ($field['requirement'] === 'required')
                                    <span class="text-danger">*</span>
                                @endif
                            </label>

                            @switch($field['field_type'])
                                @case('text')
                                @case('email')
                                @case('phone')
                                @case('number')
                                    <input type="{{ $field['field_type'] === 'phone' ? 'tel' : $field['field_type'] }}"
                                        wire:model.defer="fieldValues.{{ $field['code'] }}"
                                        placeholder="{{ $field['placeholder_en'] }}"
                                        class="w-full rounded-lg border border-border bg-white px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @break

                                @case('date')
                                    <input type="date"
                                        wire:model.defer="fieldValues.{{ $field['code'] }}"
                                        class="w-full rounded-lg border border-border bg-white px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @break

                                @case('select')
                                    <select wire:model.defer="fieldValues.{{ $field['code'] }}"
                                        class="w-full rounded-lg border border-border bg-white px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="">-- {{ __('profile_completion.select_option') }} --</option>
                                        @foreach ($field['options'] ?? [] as $option)
                                            <option value="{{ $option['value'] }}">{{ $option['label_en'] }}</option>
                                        @endforeach
                                    </select>
                                    @break

                                @case('radio')
                                    <div class="flex flex-wrap gap-4">
                                        @foreach ($field['options'] ?? [] as $option)
                                            <label class="flex items-center gap-2 text-sm">
                                                <input type="radio"
                                                    wire:model.defer="fieldValues.{{ $field['code'] }}"
                                                    value="{{ $option['value'] }}"
                                                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                                                {{ $option['label_en'] }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @break

                                @case('checkbox')
                                    <div class="flex flex-wrap gap-4">
                                        @foreach ($field['options'] ?? [] as $option)
                                            <label class="flex items-center gap-2 text-sm">
                                                <input type="checkbox"
                                                    wire:model.defer="fieldValues.{{ $field['code'] }}"
                                                    value="{{ $option['value'] }}"
                                                    class="h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary">
                                                {{ $option['label_en'] }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @break

                                @case('location')
                                    <x-registration.location-field
                                        :field-code="$field['code']"
                                        :level="$field['options']['level'] ?? 'district'"
                                        :current-province-id="$fieldValues[$field['code']]['province_id'] ?? null"
                                        :current-district-id="$fieldValues[$field['code']]['district_id'] ?? null"
                                    />
                                    @break
                            @endswitch

                            @if ($field['help_text_en'])
                                <p class="text-xs text-text-muted">{{ $field['help_text_en'] }}</p>
                            @endif

                            @error("fields.{$field['code']}")
                                <p class="text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
                </div>

                @if (empty($fields) && empty($addressKinds))
                    <p class="text-sm text-text-muted">{{ __('profile_completion.no_fields') }}</p>
                @endif

                <div class="flex justify-between">
                    <button type="button" wire:click="goToStep(1)" class="btn-ghost">{{ __('profile_completion.actions.back') }}</button>
                    <button type="submit" class="btn-primary">{{ __('profile_completion.actions.continue') }}</button>
                </div>
            </form>
        @endif

        {{-- Step 3: Phone --}}
        @if ($currentStep === 3)
            <div class="space-y-6">
                <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.phone_step') }}</h2>

                <div class="space-y-4">
                    <div class="space-y-2">
                        <label class="text-sm font-medium text-text">
                            {{ __('profile_completion.phone_label') }}
                            @if ($phoneRequired) <span class="text-danger">*</span> @endif
                        </label>
                        <div class="flex gap-2">
                            <input type="tel" wire:model="phone" placeholder="98XXXXXXXX"
                                class="flex-1 rounded-lg border border-border bg-white px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @if ($phoneVerificationRequired && !$phoneVerified)
                                <button type="button" wire:click="sendPhoneOtp" class="btn-primary whitespace-nowrap">
                                    {{ __('profile_completion.actions.send_otp') }}
                                </button>
                            @endif
                        </div>
                        @error('phone')
                            <p class="text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($phoneVerificationRequired && !$phoneVerified)
                        <div class="space-y-2">
                            <label class="text-sm font-medium text-text">{{ __('profile_completion.otp_label') }}</label>
                            <div class="flex gap-2">
                                <input type="text" wire:model="otpCode" maxlength="6" placeholder="123456"
                                    class="w-40 rounded-lg border border-border bg-white px-4 py-3 text-base text-center tracking-widest focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <button type="button" wire:click="verifyPhoneOtp" class="btn-primary">
                                    {{ __('profile_completion.actions.verify') }}
                                </button>
                            </div>
                            @error('otpCode')
                                <p class="text-sm text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    @if ($phoneVerified)
                        <p class="flex items-center gap-2 text-sm text-green-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            {{ __('profile_completion.phone_verified') }}
                        </p>
                    @endif
                </div>

                <div class="flex justify-between">
                    <button type="button" wire:click="goToStep(2)" class="btn-ghost">{{ __('profile_completion.actions.back') }}</button>
                    <div class="flex gap-2">
                        @if (!$phoneRequired)
                            <button type="button" wire:click="skipPhone" class="btn-ghost">{{ __('profile_completion.actions.skip') }}</button>
                        @endif
                        <button type="button" wire:click="savePhone" class="btn-primary">{{ __('profile_completion.actions.continue') }}</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Step 4: Documents --}}
        @if ($currentStep === 4)
            <form wire:submit.prevent="uploadDocuments" class="space-y-6">
                <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.documents_step') }}</h2>

                @if (empty($documentRequirements))
                    <p class="text-sm text-text-muted">{{ __('profile_completion.no_documents') }}</p>
                @else
                    <div class="space-y-4">
                        @foreach ($documentRequirements as $doc)
                            <div class="space-y-2 border border-border rounded-lg p-4">
                                <label class="text-sm font-medium text-text">
                                    {{ $doc['name_en'] }}
                                    @if ($doc['name_ne'])
                                        <span class="text-xs text-text-muted">/ {{ $doc['name_ne'] }}</span>
                                    @endif
                                    @if ($doc['requirement'] === 'required')
                                        <span class="text-danger">*</span>
                                    @else
                                        <span class="text-xs text-text-muted">({{ __('profile_completion.optional') }})</span>
                                    @endif
                                </label>
                                @if ($doc['description_en'])
                                    <p class="text-xs text-text-muted">{{ $doc['description_en'] }}</p>
                                @endif
                                <input type="file"
                                    wire:model="documentFiles.{{ $doc['document_type_id'] }}"
                                    class="w-full text-sm file:mr-4 file:rounded file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-sm file:font-medium file:text-brand-primary">
                                @if ($doc['max_size_kb'])
                                    <p class="text-xs text-text-muted">{{ __('registration.documents.max_size', ['size' => $doc['max_size_kb']]) }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-between">
                    <button type="button" wire:click="goToStep(3)" class="btn-ghost">{{ __('profile_completion.actions.back') }}</button>
                    <button type="submit" class="btn-primary">{{ __('profile_completion.actions.continue') }}</button>
                </div>
            </form>
        @endif

        {{-- Step 5: Review & Submit --}}
        @if ($currentStep === 5)
            <form wire:submit.prevent="submit" class="space-y-6">
                <h2 class="text-lg font-semibold text-text">{{ __('profile_completion.review_step') }}</h2>

                <div class="space-y-4 text-sm">
                    {{-- Membership Type --}}
                    <div class="border border-border rounded-lg p-4">
                        <h3 class="font-semibold text-text-muted uppercase text-xs tracking-wide mb-2">{{ __('profile_completion.steps.type') }}</h3>
                        @php $selectedType = collect($membershipTypes)->firstWhere('id', $membershipTypeId); @endphp
                        <p class="text-text">{{ $selectedType['name_en'] ?? '-' }}</p>
                    </div>

                    {{-- Field Values --}}
                    @if (!empty($fields))
                        <div class="border border-border rounded-lg p-4">
                            <h3 class="font-semibold text-text-muted uppercase text-xs tracking-wide mb-2">{{ __('profile_completion.steps.details') }}</h3>
                            <dl class="grid gap-2 md:grid-cols-2">
                                @foreach ($fields as $field)
                                    <div>
                                        <dt class="text-xs text-text-muted">{{ $field['label_en'] }}</dt>
                                        <dd class="text-text">
                                            @php $val = $fieldValues[$field['code']] ?? null; @endphp
                                            {{ is_array($val) ? implode(', ', $val) : ($val ?: '-') }}
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endif

                    {{-- Phone --}}
                    @if ($phone)
                        <div class="border border-border rounded-lg p-4">
                            <h3 class="font-semibold text-text-muted uppercase text-xs tracking-wide mb-2">{{ __('profile_completion.steps.phone') }}</h3>
                            <p class="text-text">{{ $phone }} @if($phoneVerified) <span class="text-green-600">({{ __('profile_completion.verified') }})</span> @endif</p>
                        </div>
                    @endif
                </div>

                {{-- Terms --}}
                <label class="flex items-start gap-3">
                    <input type="checkbox" wire:model="acceptTerms"
                        class="mt-1 h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary">
                    <span class="text-sm text-text">{{ __('profile_completion.accept_terms') }}</span>
                </label>
                @error('acceptTerms')
                    <p class="text-sm text-danger">{{ $message }}</p>
                @enderror

                @if ($errors->any())
                    <div class="rounded-lg border border-danger/30 bg-danger/5 p-4">
                        @foreach ($errors->all() as $error)
                            <p class="text-sm text-danger">{{ $error }}</p>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-between">
                    <button type="button" wire:click="goToStep(4)" class="btn-ghost">{{ __('profile_completion.actions.back') }}</button>
                    <button type="submit" class="btn-primary">{{ __('profile_completion.actions.submit') }}</button>
                </div>
            </form>
        @endif
    </div>
</section>
