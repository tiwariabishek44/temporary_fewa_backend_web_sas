@php
    $id = 'field_' . $field->key;
    $cfg = \App\Support\Forms\DateFieldCalendarConfig::fromSettings();
    $allowed = \App\Support\Forms\CalendarSystem::normalize($field->settings_json['allowed_calendars'] ?? null, $cfg->defaultCalendar);
    $valueBs = old('answers.'.$field->key.'__bs');
@endphp
<div>
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => $id])
    <x-forms.composite-date
        :name="'answers['.$field->key.']'"
        :allowed="$allowed"
        :mode="$cfg->bothRenderMode"
        :default="$cfg->defaultCalendar"
        :value="old('answers.'.$field->key)"
        :value-bs="$valueBs"
        :required="$field->is_required"
        :locale="$locale"
        :id="'field_'.$field->key"
    />
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
