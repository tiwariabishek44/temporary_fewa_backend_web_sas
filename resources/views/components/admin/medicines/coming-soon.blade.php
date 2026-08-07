@props([
    // Human title of the slot ("Pregnancy", "Submissions", …).
    'title' => '',
    // Wave-1 track that ships the real component ("A".."D"), or a free-text note.
    'track' => null,
    // Livewire component name the slot expects, shown as a hint for developers.
    'component' => null,
])

{{--
    Placeholder for a Medicine-Catalog-v2 sub-tab whose Livewire component has
    not shipped yet. MedicinesPage only renders this when
    `componentExists($component)` is false, so the panel self-heals the moment
    the owning track lands its component under the expected name.
--}}
<div data-med-placeholder="{{ $component }}" class="p-4">
    <div class="border border-dashed border-border bg-surface-alt px-6 py-10 text-center">
        <p class="text-sm font-semibold text-text">{{ $title }}</p>

        <p class="mt-2 text-sm text-text-muted">
            @if ($track)
                {{ __('medicines.coming_in_track', ['track' => $track]) }}
            @else
                {{ __('medicines.not_available_yet') }}
            @endif
        </p>

        @if ($component)
            <p class="mt-3 text-xs text-text-muted">
                <code>{{ $component }}</code>
            </p>
        @endif
    </div>
</div>
