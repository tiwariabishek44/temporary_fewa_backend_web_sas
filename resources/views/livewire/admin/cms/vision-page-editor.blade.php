<div class="space-y-6" data-vision-editor>
    {{-- MOBILE (md:hidden): house-style header --}}
    <x-admin.mobile.header
        :title="__('nav.admin.vision')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    <div class="hidden md:block">
        <h1 class="text-lg font-semibold text-text">{{ __('nav.admin.vision') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('cms.vision.description') }}</p>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        <x-admin.section-block
            number="1"
            title="{{ __('cms.vision.sections.content') }}"
            description="{{ __('cms.vision.sections.content_hint') }}">
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.vision.fields.title_en') }}"
                    name-en="form.title_en"
                    name-ne="form.title_ne"
                    name-ko="form.title_ko"
                    :ko-active="$koActive"
                    :required="true"
                    type="text" />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.vision.fields.body_en') }}"
                    name-en="form.body_en"
                    name-ne="form.body_ne"
                    name-ko="form.body_ko"
                    :ko-active="$koActive"
                    :required="true"
                    type="textarea"
                    rows="10" />
            </div>
        </x-admin.section-block>

        <x-admin.section-block
            number="2"
            title="{{ __('cms.vision.sections.visibility') }}"
            description="{{ __('cms.vision.sections.visibility_hint') }}">
            <div class="max-w-sm space-y-2">
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('cms.vision.fields.publish_status') }}
                </label>
                <select wire:model.defer="form.publish_status"
                    class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="draft">{{ __('cms.vision.status.draft') }}</option>
                    <option value="published">{{ __('cms.vision.status.published') }}</option>
                    <option value="archived">{{ __('cms.vision.status.archived') }}</option>
                </select>
                <p class="text-xs text-text-muted">{{ __('cms.vision.fields.publish_hint') }}</p>
                @error('form.publish_status')
                    <p role="alert" class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </x-admin.section-block>

        {{-- Form Actions --}}
        <div class="sticky bottom-4 z-10 flex justify-end gap-3 border-2 border-brand-primary/20 bg-white p-4 shadow-lg">
            <a href="{{ route('admin.dashboard') }}" class="btn border border-border bg-white text-sm font-semibold text-text hover:border-brand-primary transition-colors">
                {{ __('cms.actions.cancel') }}
            </a>
            <button type="submit" class="btn-primary px-8 text-sm shadow-md hover:shadow-lg transition-shadow" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('cms.actions.save') }}
            </button>
        </div>
    </form>
</div>
