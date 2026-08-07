<form wire:submit.prevent="saveDraft" class="space-y-8">
    <header class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="saveDraft" class="btn border border-border bg-white text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('events.admin.actions.save_draft') }}
            </button>
            <button type="button" wire:click="savePublished" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('events.admin.actions.publish_now') }}
            </button>
            @if ($isEdit)
                <button type="button" wire:click="saveArchived" class="btn border border-status-warning bg-white text-sm font-semibold text-status-warning hover:bg-status-warning/10" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                    {{ __('events.admin.actions.archive') }}
                </button>
            @endif
        </div>
    </header>

    <section class="border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                {{-- Title --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('events.admin.fields.title_en') }} <span class="text-status-danger">*</span>
                        </label>
                        <input type="text" wire:model.lazy="titleEn" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('titleEn') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.title_ne') }}</label>
                        <input type="text" wire:model.lazy="titleNe" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('titleNe') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.title_ko') }}</label>
                        <input type="text" wire:model.lazy="titleKo" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('titleKo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @endif
                </div>

                {{-- Categories --}}
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('events.admin.fields.categories') }}
                        </label>
                        <a href="{{ $manageCategoriesUrl }}" class="text-xs font-semibold text-brand-primary hover:underline">
                            {{ __('events.admin.links.manage_categories') }}
                        </a>
                    </div>
                    <x-admin.multiselect wire:model="categoryIds" class="mt-1 h-32 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach ($categoryOptions as $category)
                            <option value="{{ $category->id }}">
                                {{ $category->localizedName(app()->getLocale()) }}
                            </option>
                        @endforeach
                    </x-admin.multiselect>
                    @error('categoryIds') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>

                {{-- Date & Time --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('events.admin.fields.starts_at') }} <span class="text-status-danger">*</span>
                        </label>
                        <input type="datetime-local" wire:model.lazy="startsAt" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('startsAt') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.ends_at') }}</label>
                        <input type="datetime-local" wire:model.lazy="endsAt" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('endsAt') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                </div>

                {{-- Venue --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.venue_en') }}</label>
                        <input type="text" wire:model.lazy="venueEn" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('venueEn') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.venue_ne') }}</label>
                        <input type="text" wire:model.lazy="venueNe" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('venueNe') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.venue_ko') }}</label>
                        <input type="text" wire:model.lazy="venueKo" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('venueKo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @endif
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.venue_url') }}</label>
                    <input type="url" wire:model.lazy="venueUrl" placeholder="https://maps.google.com/..." class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('venueUrl') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>

                {{-- Registration --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.registration_opens_at') }}</label>
                        <input type="datetime-local" wire:model.lazy="registrationOpensAt" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('registrationOpensAt') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.registration_closes_at') }}</label>
                        <input type="datetime-local" wire:model.lazy="registrationClosesAt" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('registrationClosesAt') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.capacity') }}</label>
                        <input type="number" min="1" wire:model.lazy="capacity" placeholder="{{ __('events.admin.hints.capacity_unlimited') }}" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('capacity') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div class="flex items-end pb-2">
                        <label class="inline-flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="isMembersOnly" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ __('events.admin.fields.is_members_only') }}
                        </label>
                    </div>
                </div>

                {{-- Summary --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('events.admin.fields.summary_en') }} <span class="text-status-danger">*</span>
                        </label>
                        <textarea wire:model.lazy="summaryEn" rows="4" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('summaryEn') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.summary_ne') }}</label>
                        <textarea wire:model.lazy="summaryNe" rows="4" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('summaryNe') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.summary_ko') }}</label>
                        <textarea wire:model.lazy="summaryKo" rows="4" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('summaryKo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @endif
                </div>

                {{-- Body --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('events.admin.fields.body_en') }} <span class="text-status-danger">*</span>
                        </label>
                        <textarea wire:model.lazy="bodyEn" rows="8" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('bodyEn') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.body_ne') }}</label>
                        <textarea wire:model.lazy="bodyNe" rows="8" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('bodyNe') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.body_ko') }}</label>
                        <textarea wire:model.lazy="bodyKo" rows="8" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('bodyKo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @endif
                </div>
            </div>

            <div class="space-y-6">
                {{-- Sub-Orgs SP1 Phase B (Task 14): share-scope control, mirrors news-form.blade.php --}}
                @if ($suborgsEnabled)
                    <x-admin.suborg-share-scope
                        :share-scope="$shareScope"
                        :share-targets="$shareTargets"
                        :is-master-admin="$isMasterAdmin"
                        :scope-options="$shareScopeOptions"
                        :target-options="$shareTargetOptions"
                    />
                @endif

                {{-- Hero Image --}}
                <div class="border border-border bg-surface p-4">
                    <x-image-cropper
                        name="heroUpload"
                        :preview="$heroPreview"
                        remove-action="removeHeroImage"
                        :label="__('events.admin.fields.hero_image')"
                        preview-class="h-36 w-full rounded-lg object-cover"
                        stacked
                    />
                    <div class="mt-2 flex items-center gap-2 text-xs text-text-muted">
                        <label class="inline-flex items-center gap-2 text-text">
                            <input type="checkbox" wire:model="isFeatured" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            <span>{{ __('events.admin.fields.featured') }}</span>
                        </label>
                    </div>
                </div>

                {{-- Attachments --}}
                <div class="space-y-4 border border-border bg-surface p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-text">{{ __('events.admin.attachments.heading') }}</h2>
                        <button type="button" wire:click="addAttachment" class="text-xs font-semibold text-brand-primary hover:underline">
                            {{ __('events.admin.attachments.add') }}
                        </button>
                    </div>

                    @forelse ($attachments as $index => $attachment)
                        <div class="border border-border bg-white p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="space-y-3 flex-1 min-w-0">
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.attachment_caption_en') }}</label>
                                        <input type="text" wire:model.defer="attachments.{{ $index }}.caption_en" class="mt-1 w-full border border-border px-3 py-2 text-xs focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.attachment_caption_ne') }}</label>
                                        <input type="text" wire:model.defer="attachments.{{ $index }}.caption_ne" class="mt-1 w-full border border-border px-3 py-2 text-xs focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('events.admin.fields.attachment_file') }}</label>
                                        <input type="file" wire:model="attachments.{{ $index }}.upload" class="w-full max-w-full text-xs text-text">
                                    </div>
                                    @if ($attachment['preview_url'])
                                        <div class="border border-border bg-surface/60 p-2 text-xs text-text-muted">
                                            <a href="{{ $attachment['preview_url'] }}" target="_blank" rel="noopener" class="text-brand-primary hover:underline">
                                                {{ __('events.admin.attachments.preview') }}
                                            </a>
                                        </div>
                                    @endif
                                </div>
                                <button type="button" wire:confirm="Are you sure you want to remove this attachment?" wire:click="removeAttachment({{ $index }})" class="flex-shrink-0 text-xs font-semibold text-status-danger hover:underline">
                                    {{ __('events.admin.attachments.remove') }}
                                </button>
                            </div>
                            @error('attachments.'.$index.'.caption_en') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                            @error('attachments.'.$index.'.caption_ne') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                            @error('attachments.'.$index.'.upload') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    @empty
                        <p class="border border-dashed border-border bg-white p-4 text-xs text-text-muted">
                            {{ __('events.admin.attachments.empty') }}
                        </p>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
</form>
