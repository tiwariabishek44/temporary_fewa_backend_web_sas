@props([
    'locationDepth' => 'district',
    'gpsEnabled' => false,
    'definitions' => null,
    'provinceId' => null,
    'districtId' => null,
    // The member form renders this inside <fieldset @disabled($readonly)> for an
    // unlisted listing. A disabled fieldset only disables form CONTROLS — it has no
    // effect on the map's <div>, so the map must be told to be read-only explicitly.
    'readonly' => false,
    // Current coordinate, so the map can pin it server-side rather than inferring it
    // from the inputs. Without this a read-only form would claim "no coordinate set".
    'gpsLat' => null,
    'gpsLng' => null,
])

@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'block text-xs font-semibold uppercase tracking-wide text-text-muted mb-1';
    $errorClass = 'text-status-danger text-sm mt-1';
    $isNe = app()->getLocale() === 'ne';

    $categories = \App\Models\NcdaBusinessCategory::query()
        ->where('is_active', true)->orderBy('name_en')->get();
    $provinces = \App\Models\Province::query()
        ->where('is_active', true)->orderBy('name_en')->get();
    $districts = $provinceId
        ? \App\Models\District::query()->where('province_id', $provinceId)->where('is_active', true)->orderBy('name_en')->get()
        : collect();
    $localLevels = $districtId
        ? \App\Models\LocalLevel::query()->where('district_id', $districtId)->where('is_active', true)->orderBy('name_en')->get()
        : collect();
@endphp

<div class="space-y-4">
    {{-- Category (required) --}}
    <div>
        <label class="{{ $labelClass }}" for="category_id">
            {{ __('ncda_business_directory.member.field_category') }}
            <span class="text-status-danger">*</span>
        </label>
        <select id="category_id" class="{{ $inputClass }}" wire:model="category_id" data-testid="category-select">
            <option value="">{{ __('ncda_business_directory.member.category_none') }}</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $isNe && $cat->name_ne ? $cat->name_ne : $cat->name_en }}</option>
            @endforeach
        </select>
        @error('category_id')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>

    {{-- Business name --}}
    <div>
        <label class="{{ $labelClass }}" for="business_name">
            {{ __('ncda_business_directory.member.field_business_name') }}
            <span class="text-status-danger">*</span>
        </label>
        <input id="business_name" type="text" class="{{ $inputClass }}"
            wire:model.defer="business_name" maxlength="160" />
        @error('business_name')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>

    {{-- Primary phone --}}
    <div>
        <label class="{{ $labelClass }}" for="phone_primary">
            {{ __('ncda_business_directory.member.field_phone_primary') }}
            <span class="text-status-danger">*</span>
        </label>
        <input id="phone_primary" type="tel" class="{{ $inputClass }}"
            wire:model.defer="phone_primary" maxlength="32" />
        @error('phone_primary')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>

    {{-- Location cascade --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
            <label class="{{ $labelClass }}" for="province_id">
                {{ __('ncda_business_directory.member.field_province') }}
                <span class="text-status-danger">*</span>
            </label>
            <select id="province_id" class="{{ $inputClass }}"
                wire:model.live="province_id" data-testid="province-select">
                <option value="">{{ __('ncda_business_directory.member.select_province') }}</option>
                @foreach ($provinces as $province)
                    <option value="{{ $province->id }}">{{ $isNe && $province->name_ne ? $province->name_ne : $province->name_en }}</option>
                @endforeach
            </select>
            @error('province_id')
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
        </div>

        @if ($locationDepth === 'district' || $locationDepth === 'local_level')
            <div>
                <label class="{{ $labelClass }}" for="district_id">
                    {{ __('ncda_business_directory.member.field_district') }}
                    <span class="text-status-danger">*</span>
                </label>
                <select id="district_id" class="{{ $inputClass }} disabled:cursor-not-allowed disabled:opacity-60"
                    wire:model.live="district_id" data-testid="district-select"
                    @disabled(! $provinceId)>
                    <option value="">{{ __('ncda_business_directory.member.select_district') }}</option>
                    @foreach ($districts as $district)
                        <option value="{{ $district->id }}">{{ $isNe && $district->name_ne ? $district->name_ne : $district->name_en }}</option>
                    @endforeach
                </select>
                @error('district_id')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        @endif

        @if ($locationDepth === 'local_level')
            <div>
                <label class="{{ $labelClass }}" for="local_level_id">
                    {{ __('ncda_business_directory.member.field_local_level') }}
                    <span class="text-status-danger">*</span>
                </label>
                <select id="local_level_id" class="{{ $inputClass }} disabled:cursor-not-allowed disabled:opacity-60"
                    wire:model.defer="local_level_id" data-testid="local-level-select"
                    @disabled(! $districtId)>
                    <option value="">{{ __('ncda_business_directory.member.select_local_level') }}</option>
                    @foreach ($localLevels as $localLevel)
                        <option value="{{ $localLevel->id }}">{{ $isNe && $localLevel->name_ne ? $localLevel->name_ne : $localLevel->name_en }}</option>
                    @endforeach
                </select>
                @error('local_level_id')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        @endif
    </div>

    @if ($gpsEnabled)
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="{{ $labelClass }}" for="gps_lat">
                    {{ __('ncda_business_directory.member.field_gps_lat') }}
                </label>
                <input id="gps_lat" type="text" class="{{ $inputClass }}" wire:model.defer="gps_lat" />
                @error('gps_lat')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="{{ $labelClass }}" for="gps_lng">
                    {{ __('ncda_business_directory.member.field_gps_lng') }}
                </label>
                <input id="gps_lng" type="text" class="{{ $inputClass }}" wire:model.defer="gps_lng" />
                @error('gps_lng')
                    <p class="{{ $errorClass }}">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Map view for the coordinate above: click/drag to pin, two-way synced
             with the gps_lat / gps_lng inputs. Renders un-pinned when both are empty.
             Read-only listings get a plain pin — no picker, no misleading hint. --}}
        <x-admin.gps-map :editable="! $readonly" :lat="$gpsLat" :lng="$gpsLng"
            latInputId="gps_lat" lngInputId="gps_lng" />
    @endif

    {{-- Dynamic field definitions --}}
    @foreach ($definitions ?? [] as $def)
        <div>
            <label class="{{ $labelClass }}" for="field-{{ $def->id }}">
                {{ $isNe && $def->label_ne ? $def->label_ne : $def->label_en }}
                @if ($def->is_required)
                    <span class="text-status-danger">*</span>
                @endif
            </label>

            @switch($def->type)
                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_TEXTAREA)
                    <textarea id="field-{{ $def->id }}" class="{{ $inputClass }} min-h-[88px]"
                        wire:model.defer="fieldValues.{{ $def->id }}"></textarea>
                    @break

                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_NUMBER)
                    <input id="field-{{ $def->id }}" type="number" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_EMAIL)
                    <input id="field-{{ $def->id }}" type="email" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_URL)
                    <input id="field-{{ $def->id }}" type="url" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_PHONE)
                    <input id="field-{{ $def->id }}" type="tel" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
                    @break

                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_SELECT)
                    <select id="field-{{ $def->id }}" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}">
                        <option value="">—</option>
                        @foreach ((array) ($def->options_json ?? []) as $opt)
                            <option value="{{ $opt }}">{{ $opt }}</option>
                        @endforeach
                    </select>
                    @break

                @case(\App\Models\NcdaBusinessListingFieldDefinition::TYPE_IMAGE)
                    <input id="field-{{ $def->id }}" type="file" accept="image/*"
                        class="{{ $inputClass }}"
                        wire:model="fieldImages.{{ $def->id }}" />
                    @break

                @default
                    <input id="field-{{ $def->id }}" type="text" class="{{ $inputClass }}"
                        wire:model.defer="fieldValues.{{ $def->id }}" />
            @endswitch

            @error('fieldValues.' . $def->id)
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
            @error('fieldImages.' . $def->id)
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
        </div>
    @endforeach
</div>
