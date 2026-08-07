<div class="space-y-8">
    <header></header>

    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Section 1: Banner --}}
        <x-admin.section-block
            number="1"
            title="{{ __('cms.about.sections.banner') }}"
            description="Configure the banner section of the About page"
        >
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.about.fields.banner_title_en') }}"
                    name-en="form.banner_title_en"
                    name-ne="form.banner_title_ne"
                    name-ko="form.banner_title_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.about.fields.banner_subtitle_en') }}"
                    name-en="form.banner_subtitle_en"
                    name-ne="form.banner_subtitle_ne"
                    name-ko="form.banner_subtitle_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="space-y-3">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.about.fields.banner_image') }}
                        </label>
                        @if ($bannerUpload)
                            <img src="{{ $bannerUpload->temporaryUrl() }}" alt="{{ __('cms.about.fields.banner_image') }}" class="h-32 w-full object-cover shadow-sm">
                        @elseif (! empty($form['banner_image_path']))
                            <img src="{{ $this->resolveMediaUrl($form['banner_image_path']) }}" alt="{{ __('cms.about.fields.banner_image') }}" class="h-32 w-full object-cover shadow-sm">
                        @else
                            <img src="{{ asset(\App\Livewire\Admin\Cms\Support\MediaUploads::PLACEHOLDER_PATH) }}" alt="" class="h-32 w-full object-cover opacity-50">
                        @endif
                        <x-image-cropper name="bannerUpload" :help="__('cms.about.banner_hint')" />
                    </div>

                    <div class="space-y-3">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.about.fields.is_published') }}
                        </label>
                        <div class="flex items-center gap-3 border border-border bg-surface p-4">
                            <input type="checkbox" wire:model.defer="form.is_published" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <span class="text-sm text-text">Publish this page</span>
                        </div>
                        @error('form.is_published') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </x-admin.section-block>

        {{-- Section 2: Story --}}
        <x-admin.section-block
            number="2"
            title="{{ __('cms.about.sections.story') }}"
            description="Tell your organization's story"
        >
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.about.fields.story_title_en') }}"
                    name-en="form.story_title_en"
                    name-ne="form.story_title_ne"
                    name-ko="form.story_title_ko"
                    :ko-active="$koActive"
                    type="text"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.about.fields.story_body_en') }}"
                    name-en="form.story_body_en"
                    name-ne="form.story_body_ne"
                    name-ko="form.story_body_ko"
                    :ko-active="$koActive"
                    type="textarea"
                    rows="6"
                />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.about.fields.story_image_alt_en') }}"
                    name-en="form.story_image_alt_en"
                    name-ne="form.story_image_alt_ne"
                    name-ko="form.story_image_alt_ko"
                    :ko-active="$koActive"
                    type="text"
                    help-text="Alternative text for the story image (for accessibility)"
                />

                <div class="space-y-3">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('cms.about.fields.story_image') }}
                    </label>
                    @if ($storyImageUpload)
                        <img src="{{ $storyImageUpload->temporaryUrl() }}" alt="{{ __('cms.about.fields.story_image') }}" class="h-48 w-full object-cover shadow-sm">
                    @elseif (! empty($form['story_image_path']))
                        <img src="{{ $this->resolveMediaUrl($form['story_image_path']) }}" alt="{{ __('cms.about.fields.story_image') }}" class="h-48 w-full object-cover shadow-sm">
                    @else
                        <img src="{{ asset(\App\Livewire\Admin\Cms\Support\MediaUploads::PLACEHOLDER_PATH) }}" alt="" class="h-48 w-full object-cover opacity-50">
                    @endif
                    <x-image-cropper name="storyImageUpload" :help="__('cms.about.story_hint')" />
                </div>
            </div>
        </x-admin.section-block>

        {{-- Section 3: Mottos --}}
        <x-admin.section-block
            number="3"
            title="{{ __('cms.about.sections.motto') }}"
            description="Add organizational mottos ({{ count($mottos) }} items)"
        >
            <div class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" wire:click="addMotto" class="btn-secondary">
                        <svg class="inline-block h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('cms.about.actions.add_motto') }}
                    </button>
                </div>

                @foreach ($mottos as $index => $motto)
                    <x-admin.collection-item
                        wire:key="motto-{{ $index }}"
                        :title="__('cms.about.sections.motto_item', ['number' => $index + 1])"
                        :index="$index"
                        :can-remove="count($mottos) > 1"
                        remove-action="removeMotto({{ $index }})"
                    >
                        <x-admin.bilingual-field-group
                            label="{{ __('cms.about.fields.mottos.title_en') }}"
                            name-en="mottos.{{ $index }}.title_en"
                            name-ne="mottos.{{ $index }}.title_ne"
                            name-ko="mottos.{{ $index }}.title_ko"
                            :ko-active="$koActive"
                            type="text"
                        />

                        <x-admin.bilingual-field-group
                            label="{{ __('cms.about.fields.mottos.description_en') }}"
                            name-en="mottos.{{ $index }}.description_en"
                            name-ne="mottos.{{ $index }}.description_ne"
                            name-ko="mottos.{{ $index }}.description_ko"
                            :ko-active="$koActive"
                            type="textarea"
                            rows="3"
                        />

                        <div class="flex items-center gap-3 border border-border bg-surface p-3">
                            <input type="checkbox" wire:model.defer="mottos.{{ $index }}.is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <label class="text-sm font-medium text-text">{{ __('cms.about.fields.mottos.is_active') }}</label>
                            @error('mottos.' . $index . '.is_active') <p class="ml-2 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>
                    </x-admin.collection-item>
                @endforeach
            </div>
        </x-admin.section-block>

        {{-- Section 4: Values --}}
        <x-admin.section-block
            number="4"
            title="{{ __('cms.about.sections.values') }}"
            description="Add organizational values ({{ count($values) }} items)"
        >
            <div class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" wire:click="addValue" class="btn-secondary">
                        <svg class="inline-block h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('cms.about.actions.add_value') }}
                    </button>
                </div>

                @foreach ($values as $index => $value)
                    <x-admin.collection-item
                        wire:key="value-{{ $index }}"
                        :title="__('cms.about.sections.value_item', ['number' => $index + 1])"
                        :index="$index"
                        :can-remove="count($values) > 1"
                        remove-action="removeValue({{ $index }})"
                    >
                        <x-admin.bilingual-field-group
                            label="{{ __('cms.about.fields.values.value_en') }}"
                            name-en="values.{{ $index }}.value_en"
                            name-ne="values.{{ $index }}.value_ne"
                            name-ko="values.{{ $index }}.value_ko"
                            :ko-active="$koActive"
                            type="text"
                        />

                        <div class="flex items-center gap-3 border border-border bg-surface p-3">
                            <input type="checkbox" wire:model.defer="values.{{ $index }}.is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <label class="text-sm font-medium text-text">{{ __('cms.about.fields.values.is_active') }}</label>
                            @error('values.' . $index . '.is_active') <p class="ml-2 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>
                    </x-admin.collection-item>
                @endforeach
            </div>
        </x-admin.section-block>

        {{-- Section 5: FAQs --}}
        <x-admin.section-block
            number="5"
            title="{{ __('cms.about.sections.faq') }}"
            description="Add frequently asked questions ({{ count($faqs) }} items)"
        >
            <div class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" wire:click="addFaq" class="btn-secondary">
                        <svg class="inline-block h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('cms.about.actions.add_faq') }}
                    </button>
                </div>

                @foreach ($faqs as $index => $faq)
                    <x-admin.collection-item
                        wire:key="faq-{{ $index }}"
                        :title="__('cms.about.sections.faq_item', ['number' => $index + 1])"
                        :index="$index"
                        :can-remove="count($faqs) > 1"
                        remove-action="removeFaq({{ $index }})"
                    >
                        <x-admin.bilingual-field-group
                            label="{{ __('cms.about.fields.faqs.question_en') }}"
                            name-en="faqs.{{ $index }}.question_en"
                            name-ne="faqs.{{ $index }}.question_ne"
                            name-ko="faqs.{{ $index }}.question_ko"
                            :ko-active="$koActive"
                            type="text"
                        />

                        <x-admin.bilingual-field-group
                            label="{{ __('cms.about.fields.faqs.answer_en') }}"
                            name-en="faqs.{{ $index }}.answer_en"
                            name-ne="faqs.{{ $index }}.answer_ne"
                            name-ko="faqs.{{ $index }}.answer_ko"
                            :ko-active="$koActive"
                            type="textarea"
                            rows="4"
                        />

                        <div class="flex items-center gap-3 border border-border bg-surface p-3">
                            <input type="checkbox" wire:model.defer="faqs.{{ $index }}.is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <label class="text-sm font-medium text-text">{{ __('cms.about.fields.faqs.is_active') }}</label>
                            @error('faqs.' . $index . '.is_active') <p class="ml-2 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>
                    </x-admin.collection-item>
                @endforeach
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
