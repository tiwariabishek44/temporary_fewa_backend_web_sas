<form wire:submit.prevent="saveDraft" class="space-y-8">
    <header class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="saveDraft" class="btn border border-border bg-white text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('cms.app_slider.actions.save_draft') }}
            </button>
            <button type="button" wire:click="savePublished" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('cms.app_slider.actions.publish_now') }}
            </button>
            @if ($isEdit)
                <button type="button" wire:click="saveArchived" class="btn border border-status-warning bg-white text-sm font-semibold text-status-warning hover:bg-status-warning/10" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                    {{ __('cms.app_slider.actions.archive_now') }}
                </button>
            @endif
        </div>
    </header>

    {{-- Sub-Orgs SP1 Phase B (Task 19a): share-scope control, mirrors event-form.blade.php --}}
    @if ($suborgsEnabled)
        <x-admin.suborg-share-scope
            :share-scope="$shareScope"
            :share-targets="$shareTargets"
            :is-master-admin="$isMasterAdmin"
            :scope-options="$shareScopeOptions"
            :target-options="$shareTargetOptions"
        />
    @endif

    <section class=" border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.title_en') }}
                        </label>
                        <input type="text" wire:model.defer="form.title_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.title_en') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.title_ne') }}
                        </label>
                        <input type="text" wire:model.defer="form.title_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.title_ne') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('cms.app_slider.fields.title_ko') }}
                            </label>
                            <input type="text" wire:model.defer="form.title_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.title_ko') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    @endif
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.alt_text_en') }}
                        </label>
                        <input type="text" wire:model.defer="form.alt_text_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.alt_text_en') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.alt_text_ne') }}
                        </label>
                        <input type="text" wire:model.defer="form.alt_text_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.alt_text_ne') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('cms.app_slider.fields.alt_text_ko') }}
                            </label>
                            <input type="text" wire:model.defer="form.alt_text_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.alt_text_ko') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    @endif
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('cms.app_slider.fields.click_url') }}
                    </label>
                    <input type="url" wire:model.defer="form.click_url" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="https://example.com">
                    @error('form.click_url') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>

                <div class="space-y-3 border border-border bg-surface p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-text">{{ __('cms.app_slider.fields.image') }}</h2>
                        <span class="text-xs text-text-muted">{{ __('cms.app_slider.hints.image_ratio') }}</span>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class=" border border-border bg-white p-3 text-center">
                            @if ($imagePreview)
                                <img src="{{ $imagePreview }}" alt="" class="mx-auto aspect-video w-full object-cover">
                            @else
                                <div class="flex aspect-video w-full items-center justify-center bg-surface text-xs text-text-muted">
                                    {{ __('cms.app_slider.hints.no_preview') }}
                                </div>
                            @endif
                        </div>
                        <x-image-cropper
                            name="imageUpload"
                            :aspect-ratio="16/9"
                            accept="image/png,image/jpeg,image/webp"
                            :help="__('cms.app_slider.hints.image_requirements')"
                        />
                    </div>
                </div>
            </div>

            <aside class="space-y-6 border border-border bg-surface p-5">
                <div class="space-y-3">
                    <h2 class="text-sm font-semibold text-text">{{ __('cms.app_slider.sections.schedule') }}</h2>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.valid_from') }}
                        </label>
                        <input type="datetime-local" wire:model.defer="form.valid_from" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.valid_from') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.valid_to') }}
                        </label>
                        <input type="datetime-local" wire:model.defer="form.valid_to" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.valid_to') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="space-y-3">
                    <h2 class="text-sm font-semibold text-text">{{ __('cms.app_slider.sections.rotation') }}</h2>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.app_slider.fields.weight') }} <span class="text-status-danger">*</span>
                        </label>
                        <input type="number" wire:model.defer="form.weight" min="1" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.weight') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <label class="flex items-center gap-3 text-sm font-semibold text-text">
                        <input type="checkbox" wire:model.defer="form.is_active" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                        {{ __('cms.app_slider.fields.is_active') }}
                    </label>
                    @error('form.is_active') <span class="block text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>

                <div class=" border border-dashed border-border bg-white p-3 text-xs text-text-muted">
                    <p>{{ __('cms.app_slider.hints.slot_summary', ['max' => $slot->max_items]) }}</p>
                </div>
            </aside>
        </div>
    </section>
</form>
