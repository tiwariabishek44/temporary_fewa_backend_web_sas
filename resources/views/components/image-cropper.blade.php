{{--
    Crop-and-upload control. Alpine (x-data + x-teleport) + Phosphor icons; must
    be rendered INSIDE a Livewire component — confirm() resolves its component via
    $root.closest('[wire:id]') and calls component.upload(<name>, blob), which
    fires the matching updated<Name>() hook server-side. A host that persists in
    that hook (see App\Livewire\User\Profile\MemberHero) gets a control that saves
    on crop, with no form submit.

    The trigger/preview props below are ADDITIVE with behaviour-preserving
    defaults — 19 views render this component, and none of them pass them.
--}}
@props([
    'name',
    'aspectRatio' => null,
    'maxWidth' => 2048,
    'maxHeight' => 2048,
    'accept' => 'image/*',
    'preview' => null,
    'removeAction' => null,
    'label' => null,
    'help' => null,
    'required' => false,
    'previewClass' => 'h-32 w-32 object-cover',
    'previewRounded' => false,
    'stacked' => false,
    // Trigger button copy/appearance. Overridden by the /you profile header, where
    // the control overlays the cover art (reads "Edit cover") or the avatar itself
    // (icon-only camera badge — pass triggerLabel="" and a triggerAriaLabel, since
    // a text pill there would collide with the member's name on mobile).
    // NOTE: null => the default copy; '' => icon only. They are NOT the same.
    'triggerLabel' => null,
    'triggerAriaLabel' => null,
    'triggerIcon' => 'ph-upload-simple',
    'triggerClass' => 'inline-flex items-center gap-2 rounded-lg border border-border bg-white px-4 py-2 text-sm font-medium text-text shadow-sm transition hover:bg-surface active:bg-surface-alt',
    // The optimistic local preview of the just-cropped blob. Hosts that re-render
    // the real, saved image themselves (again: the /you hero) turn it off, or the
    // same picture renders twice for the split second before the round-trip lands.
    'showLocalPreview' => true,
])

<div
    x-data="imageCropper({
        property: '{{ $name }}',
        aspectRatio: {{ $aspectRatio ? $aspectRatio : 'null' }},
        maxWidth: {{ $maxWidth }},
        maxHeight: {{ $maxHeight }},
    })"
    class="space-y-2"
>
    {{-- Label --}}
    @if($label)
        <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
            {{ $label }}
            @if($required)
                <span class="text-status-danger">*</span>
            @endif
        </label>
    @endif

    {{-- Preview area --}}
    <div class="{{ $stacked ? 'flex flex-col items-start gap-3' : 'flex items-center gap-3' }}">
        {{-- Server-saved preview (only when no local crop yet) --}}
        @if($preview)
            <img
                x-show="!localPreviewUrl"
                src="{{ $preview }}"
                alt="Current image"
                class="{{ $previewClass }} {{ $previewRounded ? 'rounded-full' : '' }} border border-border bg-[conic-gradient(at_top_left,_#f3f4f6_25%,_#ffffff_25%_50%,_#f3f4f6_50%_75%,_#ffffff_75%)] bg-[length:16px_16px]"
                wire:loading.class="opacity-50"
                wire:target="{{ $name }}"
            >
        @endif

        {{-- Fresh local preview from the just-cropped blob --}}
        @if($showLocalPreview)
            <img
                x-show="localPreviewUrl"
                x-cloak
                :src="localPreviewUrl"
                alt="Cropped preview"
                class="{{ $previewClass }} {{ $previewRounded ? 'rounded-full' : '' }} border border-border bg-[conic-gradient(at_top_left,_#f3f4f6_25%,_#ffffff_25%_50%,_#f3f4f6_50%_75%,_#ffffff_75%)] bg-[length:16px_16px]"
            >
        @endif

        <div class="{{ $stacked ? 'flex items-center gap-3' : 'flex flex-col gap-2' }}">
            <button
                type="button"
                @click="pickFile()"
                class="{{ $triggerClass }}"
                @if($triggerAriaLabel) aria-label="{{ $triggerAriaLabel }}" @endif
                wire:loading.attr="disabled"
                wire:target="{{ $name }}"
            >
                <i class="ph {{ $triggerIcon }} text-base" aria-hidden="true"></i>
                {{-- '' renders an icon-only trigger; null keeps the default copy. --}}
                {{ $triggerLabel === null ? __('Choose image') : $triggerLabel }}
            </button>

            @if($removeAction)
                <button
                    type="button"
                    wire:confirm="{{ __('Are you sure you want to remove this image?') }}"
                    wire:click="{{ $removeAction }}"
                    class="text-xs font-semibold text-status-danger hover:underline"
                >{{ __('Remove') }}</button>
            @endif
        </div>

        {{-- Livewire upload indicator --}}
        <div wire:loading wire:target="{{ $name }}" class="text-xs text-text-muted">
            {{ __('Uploading...') }}
        </div>
    </div>

    {{-- Hidden file input (for picking) --}}
    <input
        type="file"
        x-ref="fileInput"
        accept="{{ $accept }}"
        @change="onFileSelected($event)"
        class="hidden"
    >

    {{-- Help text --}}
    @if($help)
        <p class="text-xs text-text-muted">{{ $help }}</p>
    @endif

    {{-- Validation error --}}
    @error($name)
        <p class="text-xs text-status-danger">{{ $message }}</p>
    @enderror

    {{-- Cropper Modal --}}
    <template x-teleport="body">
        <div
            x-show="open"
            x-transition.opacity.duration.200ms
            x-cloak
            class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/70 p-4"
            @keydown.escape.window="cancel()"
        >
            <div
                @click.outside="cancel()"
                class="flex w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl"
            >
                {{-- Header --}}
                <div class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h3 class="text-sm font-semibold text-text">{{ __('Crop image') }}</h3>
                    <button type="button" @click="cancel()" class="text-text-muted hover:text-text">
                        <i class="ph ph-x text-lg"></i>
                    </button>
                </div>

                {{-- Cropper area --}}
                <div class="relative bg-neutral-900" style="max-height: 60vh;">
                    <img
                        x-ref="cropperImage"
                        :src="imageUrl"
                        alt="Crop preview"
                        class="block max-w-full"
                        style="max-height: 60vh;"
                    >
                </div>

                {{-- Controls --}}
                <div class="flex items-center justify-between border-t border-border px-5 py-3">
                    <div class="flex items-center gap-1">
                        <button type="button" @click="zoomOut()" class="rounded p-2 text-text-muted hover:bg-surface hover:text-text" title="{{ __('Zoom out') }}">
                            <i class="ph ph-minus-circle text-lg"></i>
                        </button>
                        <button type="button" @click="zoomIn()" class="rounded p-2 text-text-muted hover:bg-surface hover:text-text" title="{{ __('Zoom in') }}">
                            <i class="ph ph-plus-circle text-lg"></i>
                        </button>
                        <button type="button" @click="rotateLeft()" class="rounded p-2 text-text-muted hover:bg-surface hover:text-text" title="{{ __('Rotate left') }}">
                            <i class="ph ph-arrow-counter-clockwise text-lg"></i>
                        </button>
                        <button type="button" @click="rotateRight()" class="rounded p-2 text-text-muted hover:bg-surface hover:text-text" title="{{ __('Rotate right') }}">
                            <i class="ph ph-arrow-clockwise text-lg"></i>
                        </button>
                        <button type="button" @click="reset()" class="rounded p-2 text-text-muted hover:bg-surface hover:text-text" title="{{ __('Reset') }}">
                            <i class="ph ph-arrow-u-up-left text-lg"></i>
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" @click="cancel()" class="btn-secondary rounded-lg px-4 py-2 text-sm">
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="button"
                            @click="confirm()"
                            :disabled="uploading"
                            class="btn-primary rounded-lg px-4 py-2 text-sm"
                        >
                            <span x-show="!uploading">{{ __('Crop & Upload') }}</span>
                            <span x-show="uploading" x-cloak>{{ __('Uploading...') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
