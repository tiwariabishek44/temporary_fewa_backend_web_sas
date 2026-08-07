<div class="space-y-8">
    <header></header>

    @php($tabs = $this->tabs())

    <section class="border border-border bg-white shadow-sm rounded-lg overflow-hidden">
        <div class="border-b border-border bg-surface/50">
            <nav class="admin-tabs flex overflow-x-auto px-4 pt-3 text-sm font-medium scrollbar-none" aria-label="Tabs">
                @foreach ($tabs as $key => $tab)
                    <button
                        type="button"
                        wire:click="setActiveTab('{{ $key }}')"
                        @class([
                            'relative shrink-0 px-5 py-2.5 transition-all duration-200 rounded-t-lg border border-b-0',
                            'bg-white text-brand-primary font-semibold border-border -mb-px z-10' => $activeTab === $key,
                            'text-text-muted border-transparent hover:text-text hover:bg-white/60' => $activeTab !== $key,
                        ])
                    >
                        {{ $tab['label'] }}
                    </button>
                @endforeach
            </nav>
        </div>

        <div class="p-6">
            @if ($activeTab === 'banners')
                <form wire:submit.prevent="saveSection('banners')" wire:key="cms-section-banners" class="space-y-6">
                    <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.banner') }}</h2>

                    <div class="grid grid-cols-4 gap-5">
                        {{-- Desktop banner (5:2) — spans 3 of 4 columns --}}
                        <div class="col-span-3 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="flex h-7 w-7 items-center justify-center rounded-md bg-brand-primary/10 text-brand-primary">
                                        <i class="ph ph-monitor text-base"></i>
                                    </div>
                                    <p class="text-sm font-semibold text-text">{{ __('Desktop') }}</p>
                                    <span class="rounded-full border border-border bg-surface px-2 py-0.5 text-[10px] font-semibold tabular-nums text-text-muted">5 : 2</span>
                                </div>
                                <p class="text-[11px] text-text-muted">{{ __('1500 x 600px') }}</p>
                            </div>

                            <div class="group relative h-56 overflow-hidden rounded-xl border-2 border-dashed border-border bg-surface/50 transition-colors hover:border-brand-primary/30">
                                @if ($bannerImageUpload)
                                    <img src="{{ $bannerImageUpload->temporaryUrl() }}" alt="{{ __('cms.home.fields.banner_image') }}" class="h-full w-full object-cover">
                                @elseif (! empty($form['banner_image_path']))
                                    <img src="{{ $this->resolveMediaUrl($form['banner_image_path']) }}" alt="{{ __('cms.home.fields.banner_image') }}" class="h-full w-full object-cover">
                                @else
                                    <div class="flex h-full w-full flex-col items-center justify-center gap-2 text-text-muted">
                                        <div class="rounded-full bg-white p-2.5 shadow-sm">
                                            <i class="ph ph-image text-xl text-brand-primary/40"></i>
                                        </div>
                                        <p class="text-xs font-medium">{{ __('No desktop banner') }}</p>
                                    </div>
                                @endif
                            </div>

                            <x-image-cropper name="bannerImageUpload" :aspectRatio="5/2" />
                            @error('bannerImageUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>

                        {{-- Mobile banner (3:4) — spans 1 of 4 columns --}}
                        <div class="col-span-1 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="flex h-7 w-7 items-center justify-center rounded-md bg-brand-accent/10 text-brand-accent">
                                        <i class="ph ph-device-mobile text-base"></i>
                                    </div>
                                    <p class="text-sm font-semibold text-text">{{ __('Mobile') }}</p>
                                    <span class="rounded-full border border-border bg-surface px-2 py-0.5 text-[10px] font-semibold tabular-nums text-text-muted">3 : 4</span>
                                </div>
                            </div>

                            <div class="group relative h-56 overflow-hidden rounded-xl border-2 border-dashed border-border bg-surface/50 transition-colors hover:border-brand-accent/30">
                                @if ($bannerMobileImageUpload)
                                    <img src="{{ $bannerMobileImageUpload->temporaryUrl() }}" alt="{{ __('cms.home.fields.banner_mobile_image') }}" class="h-full w-full object-cover">
                                @elseif (! empty($form['banner_mobile_image_path']))
                                    <img src="{{ $this->resolveMediaUrl($form['banner_mobile_image_path']) }}" alt="{{ __('cms.home.fields.banner_mobile_image') }}" class="h-full w-full object-cover">
                                @else
                                    <div class="flex h-full w-full flex-col items-center justify-center gap-2 text-text-muted">
                                        <div class="rounded-full bg-white p-2.5 shadow-sm">
                                            <i class="ph ph-device-mobile text-xl text-brand-accent/40"></i>
                                        </div>
                                        <p class="text-xs font-medium">{{ __('No mobile banner') }}</p>
                                    </div>
                                @endif
                            </div>

                            <x-image-cropper name="bannerMobileImageUpload" :aspectRatio="3/4" />
                            @error('bannerMobileImageUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @elseif ($activeTab === 'who')
                <form wire:submit.prevent="saveSection('who')" wire:key="cms-section-who" class="space-y-6">
                    <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.who_we_are') }}</h2>
                    <div class="space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="who-title-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.who_title_en') }}</label>
                                <input id="who-title-en" type="text" wire:model.defer="form.who_title_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('form.who_title_en')
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="who-title-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.who_title_ne') }}</label>
                                <input id="who-title-ne" type="text" wire:model.defer="form.who_title_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            @if ($koActive)
                                <div>
                                    <label for="who-title-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.who_title_ko') }}</label>
                                    <input id="who-title-ko" type="text" wire:model.defer="form.who_title_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                            @endif
                        </div>
                        <div>
                            <label for="who-description-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.who_description_en') }}</label>
                            <textarea id="who-description-en" rows="4" wire:model.defer="form.who_description_en" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('form.who_description_en')
                                <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="who-description-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.who_description_ne') }}</label>
                            <textarea id="who-description-ne" rows="4" wire:model.defer="form.who_description_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        </div>
                        @if ($koActive)
                            <div>
                                <label for="who-description-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.who_description_ko') }}</label>
                                <textarea id="who-description-ko" rows="4" wire:model.defer="form.who_description_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                        @endif
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @elseif ($activeTab === 'stats')
                <form wire:submit.prevent="saveSection('stats')" wire:key="cms-section-stats" class="space-y-6">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.stats') }}</h2>
                        <button type="button" wire:click="addStat" class="btn-outline" wire:loading.attr="disabled" wire:target="addStat">
                            {{ __('cms.home.actions.add_stat') }}
                        </button>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($stats as $index => $stat)
                            <div class=" border border-border/70 bg-white p-4 shadow-sm" wire:key="stat-{{ $index }}">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted" for="stat-value-{{ $index }}">{{ __('cms.home.fields.stat_value') }}</label>
                                <input id="stat-value-{{ $index }}" type="text" maxlength="30" data-char-input wire:model.defer="stats.{{ $index }}.stat_value" class="mt-1 w-full border border-border px-3 py-2 text-sm font-semibold focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('stats.' . $index . '.stat_value')
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                                <label class="mt-3 block text-xs font-semibold uppercase tracking-wide text-text-muted" for="stat-desc-en-{{ $index }}">{{ __('cms.home.fields.stat_description_en') }}</label>
                                <input id="stat-desc-en-{{ $index }}" type="text" maxlength="30" data-char-input wire:model.defer="stats.{{ $index }}.description_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <label class="mt-3 block text-xs font-semibold uppercase tracking-wide text-text-muted" for="stat-desc-ne-{{ $index }}">{{ __('cms.home.fields.stat_description_ne') }}</label>
                                <input id="stat-desc-ne-{{ $index }}" type="text" maxlength="30" data-char-input wire:model.defer="stats.{{ $index }}.description_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @if ($koActive)
                                    <label class="mt-3 block text-xs font-semibold uppercase tracking-wide text-text-muted" for="stat-desc-ko-{{ $index }}">{{ __('cms.home.fields.stat_description_ko') }}</label>
                                    <input id="stat-desc-ko-{{ $index }}" type="text" maxlength="30" data-char-input wire:model.defer="stats.{{ $index }}.description_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @endif
                                <div class="mt-4 flex items-center justify-between">
                                    <label class="flex items-center gap-2 text-sm font-semibold text-text" for="stat-active-{{ $index }}">
                                        <input id="stat-active-{{ $index }}" type="checkbox" wire:model.defer="stats.{{ $index }}.is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                                        {{ __('cms.home.fields.stat_is_active') }}
                                    </label>
                                    <button type="button" wire:confirm="Are you sure you want to remove this stat?" wire:click="removeStat({{ $index }})" class="text-sm text-danger" wire:loading.attr="disabled" wire:target="removeStat">
                                        {{ __('cms.actions.remove') }}
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @elseif ($activeTab === 'vision')
                <form wire:submit.prevent="saveSection('vision')" wire:key="cms-section-vision" class="space-y-6">
                    <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.vision') }}</h2>
                    <div class="space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="vision-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.vision_en') }}</label>
                                <textarea id="vision-en" rows="4" maxlength="2000" data-char-input wire:model.defer="form.vision_en" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            <div>
                                <label for="vision-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.vision_ne') }}</label>
                                <textarea id="vision-ne" rows="4" maxlength="2000" data-char-input wire:model.defer="form.vision_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            @if ($koActive)
                                <div>
                                    <label for="vision-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.vision_ko') }}</label>
                                    <textarea id="vision-ko" rows="4" maxlength="2000" data-char-input wire:model.defer="form.vision_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                </div>
                            @endif
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="mission-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mission_en') }}</label>
                                <textarea id="mission-en" rows="4" maxlength="2000" data-char-input wire:model.defer="form.mission_en" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            <div>
                                <label for="mission-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mission_ne') }}</label>
                                <textarea id="mission-ne" rows="4" maxlength="2000" data-char-input wire:model.defer="form.mission_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            @if ($koActive)
                                <div>
                                    <label for="mission-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mission_ko') }}</label>
                                    <textarea id="mission-ko" rows="4" maxlength="2000" data-char-input wire:model.defer="form.mission_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                </div>
                            @endif
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="objectives-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.objectives_en') }}</label>
                                <textarea id="objectives-en" rows="4" maxlength="2000" data-char-input wire:model.defer="form.objectives_en" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            <div>
                                <label for="objectives-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.objectives_ne') }}</label>
                                <textarea id="objectives-ne" rows="4" maxlength="2000" data-char-input wire:model.defer="form.objectives_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            @if ($koActive)
                                <div>
                                    <label for="objectives-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.objectives_ko') }}</label>
                                    <textarea id="objectives-ko" rows="4" maxlength="2000" data-char-input wire:model.defer="form.objectives_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @elseif ($activeTab === 'president')
                <form wire:submit.prevent="saveSection('president')" wire:key="cms-section-president" class="space-y-6">
                    <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.president_message') }}</h2>
                    <div class="grid gap-6 lg:grid-cols-[1.2fr,1fr]">
                        <div class="space-y-4">
                            <div>
                                <label for="president-body-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_body_en') }}</label>
                                <textarea id="president-body-en" rows="6" maxlength="2000" data-char-input wire:model.defer="form.president_body_en" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                @error('form.president_body_en')
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="president-body-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_body_ne') }}</label>
                                <textarea id="president-body-ne" rows="6" maxlength="2000" data-char-input wire:model.defer="form.president_body_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            @if ($koActive)
                                <div>
                                    <label for="president-body-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_body_ko') }}</label>
                                    <textarea id="president-body-ko" rows="6" maxlength="2000" data-char-input wire:model.defer="form.president_body_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                </div>
                            @endif
                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label for="president-name-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_name_en') }}</label>
                                    <input id="president-name-en" type="text" maxlength="160" data-char-input wire:model.defer="form.president_name_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error('form.president_name_en')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="president-name-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_name_ne') }}</label>
                                    <input id="president-name-ne" type="text" maxlength="160" data-char-input wire:model.defer="form.president_name_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                @if ($koActive)
                                    <div>
                                        <label for="president-name-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_name_ko') }}</label>
                                        <input id="president-name-ko" type="text" maxlength="160" data-char-input wire:model.defer="form.president_name_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="flex flex-col gap-3">
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.president_photo') }}</label>
                            <div class="flex h-full flex-col items-center justify-center gap-3 border border-dashed border-border bg-surface p-4">
                                @if ($presidentPhotoUpload)
                                    <img src="{{ $presidentPhotoUpload->temporaryUrl() }}" alt="{{ __('cms.home.fields.president_photo') }}" class="aspect-[3/4] w-full max-w-xs object-cover">
                                @elseif ($form['president_photo_path'])
                                    <img src="{{ $this->resolveMediaUrl($form['president_photo_path']) }}" alt="{{ __('cms.home.fields.president_photo') }}" class="aspect-[3/4] w-full max-w-xs object-cover">
                                @else
                                    <img src="{{ $this->resolveMediaUrl(null) }}" alt="" class="aspect-[3/4] w-full max-w-xs object-cover">
                                @endif
                            </div>
                            <x-image-cropper name="presidentPhotoUpload" :aspect-ratio="3/4" :max-width="900" :max-height="1200" />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @elseif ($activeTab === 'mobile_app')
                <form wire:submit.prevent="saveSection('mobile_app')" wire:key="cms-section-mobile_app" class="space-y-6">
                    <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.mobile_app') }}</h2>
                    <div class="grid gap-6 lg:grid-cols-[1.1fr,1fr]">
                        <div class="space-y-4">
                            <div class="flex items-center gap-3">
                                <input id="mobile-app-active" type="checkbox" wire:model.defer="form.mobile_app_is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                                <label for="mobile-app-active" class="text-sm font-semibold text-text">{{ __('cms.home.fields.mobile_app_is_active') }}</label>
                            </div>
                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label for="mobile-app-title-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_title_en') }}</label>
                                    <input id="mobile-app-title-en" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_title_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error('form.mobile_app_title_en')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="mobile-app-title-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_title_ne') }}</label>
                                    <input id="mobile-app-title-ne" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_title_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                @if ($koActive)
                                    <div>
                                        <label for="mobile-app-title-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_title_ko') }}</label>
                                        <input id="mobile-app-title-ko" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_title_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                @endif
                            </div>
                            <div>
                                <label for="mobile-app-body-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_body_en') }}</label>
                                <textarea id="mobile-app-body-en" rows="4" maxlength="600" data-char-input wire:model.defer="form.mobile_app_body_en" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                @error('form.mobile_app_body_en')
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="mobile-app-body-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_body_ne') }}</label>
                                <textarea id="mobile-app-body-ne" rows="4" maxlength="600" data-char-input wire:model.defer="form.mobile_app_body_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            </div>
                            @if ($koActive)
                                <div>
                                    <label for="mobile-app-body-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_body_ko') }}</label>
                                    <textarea id="mobile-app-body-ko" rows="4" maxlength="600" data-char-input wire:model.defer="form.mobile_app_body_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm leading-relaxed focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                </div>
                            @endif
                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label for="mobile-app-cta-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_cta_label_en') }}</label>
                                    <input id="mobile-app-cta-en" type="text" maxlength="80" data-char-input wire:model.defer="form.mobile_app_cta_label_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error('form.mobile_app_cta_label_en')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="mobile-app-cta-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_cta_label_ne') }}</label>
                                    <input id="mobile-app-cta-ne" type="text" maxlength="80" data-char-input wire:model.defer="form.mobile_app_cta_label_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                @if ($koActive)
                                    <div>
                                        <label for="mobile-app-cta-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_cta_label_ko') }}</label>
                                        <input id="mobile-app-cta-ko" type="text" maxlength="80" data-char-input wire:model.defer="form.mobile_app_cta_label_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                @endif
                            </div>
                            <div>
                                <label for="mobile-app-url" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_cta_url') }}</label>
                                <input id="mobile-app-url" type="url" maxlength="500" data-char-input wire:model.defer="form.mobile_app_cta_url" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="https://example.com/app">
                                @error('form.mobile_app_cta_url')
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Store links: each button renders on the public site only when its URL is set. --}}
                            <div class="grid gap-4 md:grid-cols-3">
                                <div>
                                    <label for="mobile-app-ios-url" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_ios_url') }}</label>
                                    <input id="mobile-app-ios-url" type="url" maxlength="500" data-char-input wire:model.defer="form.mobile_app_ios_url" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="https://apps.apple.com/...">
                                    @error('form.mobile_app_ios_url')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="mobile-app-android-url" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_android_url') }}</label>
                                    <input id="mobile-app-android-url" type="url" maxlength="500" data-char-input wire:model.defer="form.mobile_app_android_url" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="https://play.google.com/...">
                                    @error('form.mobile_app_android_url')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="mobile-app-apk-url" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_apk_url') }}</label>
                                    <input id="mobile-app-apk-url" type="url" maxlength="500" data-char-input wire:model.defer="form.mobile_app_apk_url" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="https://example.com/app.apk">
                                    @error('form.mobile_app_apk_url')
                                        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label for="mobile-app-alt-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_image_alt_en') }}</label>
                                    <input id="mobile-app-alt-en" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_image_alt_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                <div>
                                    <label for="mobile-app-alt-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_image_alt_ne') }}</label>
                                    <input id="mobile-app-alt-ne" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_image_alt_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                @if ($koActive)
                                    <div>
                                        <label for="mobile-app-alt-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_image_alt_ko') }}</label>
                                        <input id="mobile-app-alt-ko" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_image_alt_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                @endif
                            </div>

                            {{-- Alt text for the second screenshot (used by the dual-phone variant). --}}
                            <div class="grid gap-4 md:grid-cols-2">
                                <div>
                                    <label for="mobile-app-alt2-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_image_2_alt_en') }}</label>
                                    <input id="mobile-app-alt2-en" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_image_2_alt_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                <div>
                                    <label for="mobile-app-alt2-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_image_2_alt_ne') }}</label>
                                    <input id="mobile-app-alt2-ne" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_image_2_alt_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                @if ($koActive)
                                    <div>
                                        <label for="mobile-app-alt2-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.mobile_app_image_2_alt_ko') }}</label>
                                        <input id="mobile-app-alt2-ko" type="text" maxlength="160" data-char-input wire:model.defer="form.mobile_app_image_2_alt_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="space-y-6">
                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="flex h-7 w-7 items-center justify-center rounded-md bg-brand-primary/10 text-brand-primary">
                                            <i class="ph ph-device-mobile text-base"></i>
                                        </div>
                                        <p class="text-sm font-semibold text-text">{{ __('cms.home.fields.mobile_app_image') }}</p>
                                    </div>
                                </div>

                                <div class="group relative h-56 overflow-hidden rounded-xl border-2 border-dashed border-border bg-surface/50 transition-colors hover:border-brand-primary/30">
                                    @if ($mobileAppImageUpload)
                                        <img src="{{ $mobileAppImageUpload->temporaryUrl() }}" alt="{{ __('cms.home.fields.mobile_app_image') }}" class="h-full w-full object-cover">
                                    @elseif (! empty($form['mobile_app_image_path']))
                                        <img src="{{ $this->resolveMediaUrl($form['mobile_app_image_path']) }}" alt="{{ __('cms.home.fields.mobile_app_image') }}" class="h-full w-full object-cover">
                                    @else
                                        <div class="flex h-full w-full flex-col items-center justify-center gap-2 text-text-muted">
                                            <div class="rounded-full bg-white p-2.5 shadow-sm">
                                                <i class="ph ph-device-mobile text-xl text-brand-primary/40"></i>
                                            </div>
                                            <p class="text-xs font-medium">{{ __('No mobile app image') }}</p>
                                        </div>
                                    @endif
                                </div>

                                <x-image-cropper name="mobileAppImageUpload" />
                                @error('mobileAppImageUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>

                            {{-- Second screenshot — optional, powers the dual-phone variant. --}}
                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="flex h-7 w-7 items-center justify-center rounded-md bg-brand-primary/10 text-brand-primary">
                                            <i class="ph ph-device-mobile text-base"></i>
                                        </div>
                                        <p class="text-sm font-semibold text-text">{{ __('cms.home.fields.mobile_app_image_2') }}</p>
                                    </div>
                                </div>

                                <div class="group relative h-56 overflow-hidden rounded-xl border-2 border-dashed border-border bg-surface/50 transition-colors hover:border-brand-primary/30">
                                    @if ($mobileAppImage2Upload)
                                        <img src="{{ $mobileAppImage2Upload->temporaryUrl() }}" alt="{{ __('cms.home.fields.mobile_app_image_2') }}" class="h-full w-full object-cover">
                                    @elseif (! empty($form['mobile_app_image_2_path']))
                                        <img src="{{ $this->resolveMediaUrl($form['mobile_app_image_2_path']) }}" alt="{{ __('cms.home.fields.mobile_app_image_2') }}" class="h-full w-full object-cover">
                                    @else
                                        <div class="flex h-full w-full flex-col items-center justify-center gap-2 text-text-muted">
                                            <div class="rounded-full bg-white p-2.5 shadow-sm">
                                                <i class="ph ph-device-mobile text-xl text-brand-primary/40"></i>
                                            </div>
                                            <p class="text-xs font-medium">{{ __('No mobile app image') }}</p>
                                        </div>
                                    @endif
                                </div>

                                <x-image-cropper name="mobileAppImage2Upload" />
                                @error('mobileAppImage2Upload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @elseif ($activeTab === 'latest_news')
                <form wire:submit.prevent="saveSection('latest_news')" wire:key="cms-section-latest_news" class="space-y-6">
                    <h2 class="font-display text-lg font-semibold text-text">{{ __('cms.home.sections.latest_news') }}</h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="news-title-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_title_en') }}</label>
                            <input id="news-title-en" type="text" maxlength="160" data-char-input wire:model.defer="form.latest_news_title_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.latest_news_title_en')
                                <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="news-title-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_title_ne') }}</label>
                            <input id="news-title-ne" type="text" maxlength="160" data-char-input wire:model.defer="form.latest_news_title_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        @if ($koActive)
                            <div>
                                <label for="news-title-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_title_ko') }}</label>
                                <input id="news-title-ko" type="text" maxlength="160" data-char-input wire:model.defer="form.latest_news_title_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                        @endif
                        <div>
                            <label for="news-cta-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_cta_en') }}</label>
                            <input id="news-cta-en" type="text" maxlength="80" data-char-input wire:model.defer="form.latest_news_cta_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.latest_news_cta_en')
                                <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="news-cta-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_cta_ne') }}</label>
                            <input id="news-cta-ne" type="text" maxlength="80" data-char-input wire:model.defer="form.latest_news_cta_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        @if ($koActive)
                            <div>
                                <label for="news-cta-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_cta_ko') }}</label>
                                <input id="news-cta-ko" type="text" maxlength="80" data-char-input wire:model.defer="form.latest_news_cta_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                        @endif
                        <div>
                            <label for="news-limit" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.home.fields.latest_news_limit') }}</label>
                            <input id="news-limit" type="number" min="1" max="6" wire:model.defer="form.latest_news_limit" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.latest_news_limit')
                                <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex items-center gap-3 pt-6">
                            <input id="news-published" type="checkbox" wire:model.defer="form.is_published" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                            <label for="news-published" class="text-sm font-semibold text-text">{{ __('cms.home.fields.is_published') }}</label>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            {{ __('cms.actions.save') }}
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </section>
</div>
