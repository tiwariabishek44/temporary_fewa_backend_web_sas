<div class="space-y-8">
    <header></header>

    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Section 1: Banner --}}
        <x-admin.section-block
            number="1"
            title="{{ __('cms.contact.sections.banner') }}"
            description="Configure the banner section of the Contact page"
        >
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.banner_title_en') }}"
                    name-en="form.banner_title_en"
                    name-ne="form.banner_title_ne"
                    name-ko="form.banner_title_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.banner_subtitle_en') }}"
                    name-en="form.banner_subtitle_en"
                    name-ne="form.banner_subtitle_ne"
                    name-ko="form.banner_subtitle_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="space-y-3">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.contact.fields.banner_image') }}
                        </label>
                        @if ($bannerUpload)
                            <img src="{{ $bannerUpload->temporaryUrl() }}" alt="{{ __('cms.contact.fields.banner_image') }}" class="h-32 w-full object-cover shadow-sm">
                        @elseif (! empty($form['banner_image_path']))
                            <img src="{{ $this->resolveMediaUrl($form['banner_image_path']) }}" alt="{{ __('cms.contact.fields.banner_image') }}" class="h-32 w-full object-cover shadow-sm">
                        @else
                            <img src="{{ asset(\App\Livewire\Admin\Cms\Support\MediaUploads::PLACEHOLDER_PATH) }}" alt="" class="h-32 w-full object-cover opacity-50">
                        @endif
                        <x-image-cropper name="bannerUpload" :help="__('cms.contact.banner_hint')" />
                    </div>

                    <div class="space-y-3">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.contact.fields.is_published') }}
                        </label>
                        <div class="flex items-center gap-3 border border-border bg-surface p-4">
                            <input type="checkbox" wire:model.defer="form.is_published" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <span class="text-sm text-text">Publish this page</span>
                        </div>
                    </div>
                </div>
            </div>
        </x-admin.section-block>

        {{-- Section 2: Contact Form Configuration --}}
        <x-admin.section-block
            number="2"
            title="{{ __('cms.contact.sections.form') }}"
            description="Configure the contact form section"
        >
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.form_heading_en') }}"
                    name-en="form.form_heading_en"
                    name-ne="form.form_heading_ne"
                    name-ko="form.form_heading_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.form_description_en') }}"
                    name-en="form.form_description_en"
                    name-ne="form.form_description_ne"
                    name-ko="form.form_description_ko"
                    :ko-active="$koActive"
                    type="textarea"
                    rows="4"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.form_success_message_en') }}"
                    name-en="form.form_success_message_en"
                    name-ne="form.form_success_message_ne"
                    name-ko="form.form_success_message_ko"
                    :ko-active="$koActive"
                    type="text"
                    help-text="Message shown after successful form submission"
                />
            </div>
        </x-admin.section-block>

        {{-- Section 3: Contact Details --}}
        <x-admin.section-block
            number="3"
            title="{{ __('cms.contact.sections.details') }}"
            description="Add contact information ({{ count($details) }} items)"
        >
            <div class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" wire:click="addDetail" class="btn-secondary">
                        <svg class="inline-block h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('cms.contact.actions.add_detail') }}
                    </button>
                </div>

                @foreach ($details as $index => $detail)
                    <x-admin.collection-item
                        wire:key="detail-{{ $index }}"
                        :title="__('cms.contact.sections.detail_item', ['number' => $index + 1])"
                        :index="$index"
                        :can-remove="count($details) > 1"
                        remove-action="removeDetail({{ $index }})"
                    >
                        <x-admin.bilingual-field-group
                            label="{{ __('cms.contact.fields.details.label_en') }}"
                            name-en="details.{{ $index }}.label_en"
                            name-ne="details.{{ $index }}.label_ne"
                            name-ko="details.{{ $index }}.label_ko"
                            :ko-active="$koActive"
                            type="text"
                        />

                        <x-admin.bilingual-field-group
                            label="{{ __('cms.contact.fields.details.value_en') }}"
                            name-en="details.{{ $index }}.value_en"
                            name-ne="details.{{ $index }}.value_ne"
                            name-ko="details.{{ $index }}.value_ko"
                            :ko-active="$koActive"
                            type="text"
                        />

                        <div class="flex items-center gap-3 border border-border bg-surface p-3">
                            <input type="checkbox" wire:model.defer="details.{{ $index }}.is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <label class="text-sm font-medium text-text">{{ __('cms.contact.fields.details.is_active') }}</label>
                        </div>
                    </x-admin.collection-item>
                @endforeach
            </div>
        </x-admin.section-block>

        {{-- Section 4: Map Configuration --}}
        <x-admin.section-block
            number="4"
            title="{{ __('cms.contact.sections.map') }}"
            description="Configure map location and zoom level"
        >
            <div class="grid gap-4 md:grid-cols-3">
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('cms.contact.fields.map_latitude') }}
                    </label>
                    <input type="number" step="0.000001" wire:model.defer="form.map_latitude"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="27.7172">
                    <p class="text-xs text-text-muted">Decimal degrees (e.g., 27.7172)</p>
                </div>
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('cms.contact.fields.map_longitude') }}
                    </label>
                    <input type="number" step="0.000001" wire:model.defer="form.map_longitude"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="85.3240">
                    <p class="text-xs text-text-muted">Decimal degrees (e.g., 85.3240)</p>
                </div>
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('cms.contact.fields.map_zoom') }}
                    </label>
                    <input type="number" min="1" max="20" wire:model.defer="form.map_zoom"
                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="15">
                    <p class="text-xs text-text-muted">Zoom level (1-20)</p>
                </div>
            </div>
        </x-admin.section-block>

        {{-- Section 5: Introduction --}}
        <x-admin.section-block
            number="5"
            title="{{ __('cms.contact.sections.intro') }}"
            description="Add introductory text for the contact page"
        >
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.intro_title_en') }}"
                    name-en="form.intro_title_en"
                    name-ne="form.intro_title_ne"
                    name-ko="form.intro_title_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.contact.fields.intro_body_en') }}"
                    name-en="form.intro_body_en"
                    name-ne="form.intro_body_ne"
                    name-ko="form.intro_body_ko"
                    :ko-active="$koActive"
                    type="textarea"
                    rows="4"
                />
            </div>
        </x-admin.section-block>

        {{-- Form Actions --}}
        <div class="sticky bottom-4 z-10 flex justify-end gap-3 border-2 border-brand-primary/20 bg-white p-4 shadow-lg">
            <a href="{{ route('admin.dashboard') }}" class="btn border border-border bg-white text-sm font-semibold text-text hover:border-brand-primary transition-colors">
                {{ __('cms.actions.cancel') }}
            </a>
            <button type="submit" class="btn-primary px-8 text-sm shadow-md hover:shadow-lg transition-shadow" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                <svg class="inline-block h-4 w-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                {{ __('cms.actions.save') }}
            </button>
        </div>
    </form>
</div>
