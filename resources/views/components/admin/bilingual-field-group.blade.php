@props([
    'label' => '',
    'nameEn' => '',
    'nameNe' => '',
    'nameKo' => '',
    'koActive' => false,
    'type' => 'text',
    'rows' => 3,
    'required' => false,
    'helpText' => null,
    'valueEn' => null,
    'valueNe' => null,
    'valueKo' => null,
])

@php
    $inputClasses = 'mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $errorInputClasses = 'mt-1 w-full rounded-lg border border-status-danger px-3 py-2 text-sm focus:border-status-danger focus:outline-none focus:ring-2 focus:ring-status-danger/40';
    $idEn = Str::slug($nameEn, '_');
    $idNe = Str::slug($nameNe, '_');
    // Layer B (dynamic i18n): render the Korean input only when 'ko' is an
    // ACTIVE registry language (Settings::supportedLocales()) AND a nameKo is
    // supplied, so behaviour is unchanged for en/ne-only tenants.
    $showKo = $koActive && $nameKo !== '';
    $idKo = Str::slug($nameKo, '_');
@endphp

<div {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <div class="flex items-center gap-2">
        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
            {{ $label }}
            @if ($required)
                <span class="text-status-danger">*</span>
            @endif
        </label>
    </div>

    @if ($helpText)
        <p class="text-xs text-text-muted">{{ $helpText }}</p>
    @endif

    <div class="grid gap-4 {{ $showKo ? 'md:grid-cols-3' : 'md:grid-cols-2' }}">
        <!-- English Field -->
        <div class="space-y-2 rounded-lg border border-border/50 bg-white p-3">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded bg-brand-primary/10 px-2 py-0.5 text-xs font-semibold text-brand-primary">
                    EN
                </span>
                <label for="{{ $idEn }}" class="text-xs font-medium text-text-muted">English</label>
            </div>
            @if ($type === 'textarea')
                <textarea
                    id="{{ $idEn }}"
                    wire:model.defer="{{ $nameEn }}"
                    rows="{{ $rows }}"
                    class="{{ $errors->has($nameEn) ? $errorInputClasses : $inputClasses }}"
                    placeholder="Enter text in English..."
                    @if($errors->has($nameEn)) aria-invalid="true" aria-describedby="{{ $idEn }}_error" @endif
                >{{ $valueEn }}</textarea>
            @else
                <input
                    id="{{ $idEn }}"
                    type="{{ $type }}"
                    wire:model.defer="{{ $nameEn }}"
                    class="{{ $errors->has($nameEn) ? $errorInputClasses : $inputClasses }}"
                    placeholder="Enter text in English..."
                    value="{{ $valueEn }}"
                    @if($errors->has($nameEn)) aria-invalid="true" aria-describedby="{{ $idEn }}_error" @endif
                >
            @endif
            @error($nameEn)
                <p id="{{ $idEn }}_error" role="alert" class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>

        <!-- Nepali Field -->
        <div class="space-y-2 rounded-lg border border-border/50 bg-white p-3">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded bg-brand-secondary/10 px-2 py-0.5 text-xs font-semibold text-brand-secondary">
                    NE
                </span>
                <label for="{{ $idNe }}" class="text-xs font-medium text-text-muted">नेपाली</label>
            </div>
            @if ($type === 'textarea')
                <textarea
                    id="{{ $idNe }}"
                    wire:model.defer="{{ $nameNe }}"
                    rows="{{ $rows }}"
                    class="{{ $errors->has($nameNe) ? $errorInputClasses : $inputClasses }}"
                    placeholder="नेपालीमा पाठ प्रविष्ट गर्नुहोस्..."
                    @if($errors->has($nameNe)) aria-invalid="true" aria-describedby="{{ $idNe }}_error" @endif
                >{{ $valueNe }}</textarea>
            @else
                <input
                    id="{{ $idNe }}"
                    type="{{ $type }}"
                    wire:model.defer="{{ $nameNe }}"
                    class="{{ $errors->has($nameNe) ? $errorInputClasses : $inputClasses }}"
                    placeholder="नेपालीमा पाठ प्रविष्ट गर्नुहोस्..."
                    value="{{ $valueNe }}"
                    @if($errors->has($nameNe)) aria-invalid="true" aria-describedby="{{ $idNe }}_error" @endif
                >
            @endif
            @error($nameNe)
                <p id="{{ $idNe }}_error" role="alert" class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>

        @if ($showKo)
            <!-- Korean Field -->
            <div class="space-y-2 rounded-lg border border-border/50 bg-white p-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center rounded bg-brand-primary/10 px-2 py-0.5 text-xs font-semibold text-brand-primary">
                        KO
                    </span>
                    <label for="{{ $idKo }}" class="text-xs font-medium text-text-muted">한국어</label>
                </div>
                @if ($type === 'textarea')
                    <textarea
                        id="{{ $idKo }}"
                        wire:model.defer="{{ $nameKo }}"
                        rows="{{ $rows }}"
                        class="{{ $errors->has($nameKo) ? $errorInputClasses : $inputClasses }}"
                        placeholder="한국어로 입력하세요..."
                        @if($errors->has($nameKo)) aria-invalid="true" aria-describedby="{{ $idKo }}_error" @endif
                    >{{ $valueKo }}</textarea>
                @else
                    <input
                        id="{{ $idKo }}"
                        type="{{ $type }}"
                        wire:model.defer="{{ $nameKo }}"
                        class="{{ $errors->has($nameKo) ? $errorInputClasses : $inputClasses }}"
                        placeholder="한국어로 입력하세요..."
                        value="{{ $valueKo }}"
                        @if($errors->has($nameKo)) aria-invalid="true" aria-describedby="{{ $idKo }}_error" @endif
                    >
                @endif
                @error($nameKo)
                    <p id="{{ $idKo }}_error" role="alert" class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        @endif
    </div>
</div>
