@php
    use App\Models\Province;

    $base = 'field_' . $field->key;
    $deepest = $field->settings_json['deepest_level'] ?? 'local_level';
    $levels = ['province', 'district', 'local_level'];
    $maxIndex = array_search($deepest, $levels, true);
    $maxIndex = $maxIndex === false ? 2 : $maxIndex;

    $provinces = Province::query()
        ->where('is_active', true)
        ->orderBy('name_en')
        ->get(['id', 'name_en', 'name_ne']);

    $nameCol = $locale === 'ne' ? 'name_ne' : 'name_en';

    $oldProvince = old('answers.' . $field->key . '.province_id');
    $oldDistrict = old('answers.' . $field->key . '.district_id');
    $oldLocal = old('answers.' . $field->key . '.local_level_id');

    $selectClass = 'mt-2 block w-full rounded border border-border bg-surface px-3 py-2.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary';
@endphp
<div data-forms-location
     data-districts-url="{{ route('public.forms.locations.districts') }}"
     data-local-levels-url="{{ route('public.forms.locations.local-levels') }}">
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => $base . '_province'])

    <div class="grid gap-3 sm:grid-cols-{{ $maxIndex + 1 }}">
        {{-- Province (always present) --}}
        <div>
            <select id="{{ $base }}_province" name="answers[{{ $field->key }}][province_id]"
                    data-location-role="province"
                    @if ($field->is_required) required @endif
                    class="{{ $selectClass }}">
                <option value="">{{ __('Province') }}</option>
                @foreach ($provinces as $province)
                    <option value="{{ $province->id }}" @selected((string) $oldProvince === (string) $province->id)>
                        {{ $province->{$nameCol} ?: $province->name_en }}
                    </option>
                @endforeach
            </select>
        </div>

        @if ($maxIndex >= 1)
            {{-- District (populated by JS on province change) --}}
            <div>
                <select id="{{ $base }}_district" name="answers[{{ $field->key }}][district_id]"
                        data-location-role="district" data-selected="{{ $oldDistrict }}"
                        class="{{ $selectClass }}">
                    <option value="">{{ __('District') }}</option>
                </select>
            </div>
        @endif

        @if ($maxIndex >= 2)
            {{-- Local level (populated by JS on district change) --}}
            <div>
                <select id="{{ $base }}_local" name="answers[{{ $field->key }}][local_level_id]"
                        data-location-role="local_level" data-selected="{{ $oldLocal }}"
                        class="{{ $selectClass }}">
                    <option value="">{{ __('Local Level') }}</option>
                </select>
            </div>
        @endif
    </div>

    @error('answers.' . $field->key . '.province_id')
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
    @error('answers.' . $field->key . '.district_id')
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
    @error('answers.' . $field->key . '.local_level_id')
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
