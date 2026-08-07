@props([
    'fieldCode',
    'level' => 'district',
    'wireKeyPrefix' => null,
    'placeholderEn' => null,
    'currentProvinceId' => null,
    'currentDistrictId' => null,
])

@php
    $prefix = $wireKeyPrefix ?? 'fieldValues.'.$fieldCode;
    $provinces = \App\Models\Province::query()->where('is_active', true)->orderBy('name_en')->get();
    $districts = $currentProvinceId
        ? \App\Models\District::query()->where('province_id', $currentProvinceId)->where('is_active', true)->orderBy('name_en')->get()
        : collect();
    $localLevels = $currentDistrictId
        ? \App\Models\LocalLevel::query()->where('district_id', $currentDistrictId)->where('is_active', true)->orderBy('name_en')->get()
        : collect();

    $needsDistrict = in_array($level, ['district', 'local_level'], true);
    $needsLocalLevel = $level === 'local_level';
    $columns = 1 + ($needsDistrict ? 1 : 0) + ($needsLocalLevel ? 1 : 0);

    // Shared select styling: appearance-none kills the native chevron so the
    // inline SVG caret below can sit over it. Matches the wizard's .wz-select
    // (h-11, rounded, brand focus ring) but is layout-agnostic — an inline SVG
    // caret renders even where the Phosphor icon font isn't loaded
    // (layouts.public, used by the user profile-completion screen).
    $selectClass = 'h-11 w-full appearance-none rounded-lg border border-border bg-surface pl-3 pr-10 text-sm text-text transition-colors focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/20 disabled:cursor-not-allowed disabled:opacity-60';
@endphp

@php
    // Inline caret markup reused under each select.
    $caret = '<svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 8l4 4 4-4"/></svg>';
@endphp

<div class="grid gap-3 md:grid-cols-{{ $columns }}">
    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-text-muted">{{ __('Province') }}</label>
        <div class="relative">
            <select wire:model.live="{{ $prefix }}.province_id" class="{{ $selectClass }}">
                <option value="">{{ __('Select province') }}</option>
                @foreach ($provinces as $province)
                    <option value="{{ $province->id }}">{{ $province->name_en }}</option>
                @endforeach
            </select>
            {!! $caret !!}
        </div>
    </div>

    @if ($needsDistrict)
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-text-muted">{{ __('District') }}</label>
            <div class="relative">
                <select wire:model.live="{{ $prefix }}.district_id"
                    @if (! $currentProvinceId) disabled @endif
                    class="{{ $selectClass }}">
                    <option value="">{{ __('Select district') }}</option>
                    @foreach ($districts as $district)
                        <option value="{{ $district->id }}">{{ $district->name_en }}</option>
                    @endforeach
                </select>
                {!! $caret !!}
            </div>
        </div>
    @endif

    @if ($needsLocalLevel)
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-text-muted">{{ __('Local Level') }}</label>
            <div class="relative">
                <select wire:model.defer="{{ $prefix }}.local_level_id"
                    @if (! $currentDistrictId) disabled @endif
                    class="{{ $selectClass }}">
                    <option value="">{{ __('Select local level') }}</option>
                    @foreach ($localLevels as $localLevel)
                        <option value="{{ $localLevel->id }}">{{ $localLevel->name_en }}</option>
                    @endforeach
                </select>
                {!! $caret !!}
            </div>
        </div>
    @endif
</div>
