@php
    $inputClass = 'w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    $labelClass = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-text-muted';
    $errorClass = 'mt-1 text-xs text-status-danger';
    $isNe = app()->getLocale() === 'ne';
@endphp

<div class="mx-auto md:max-w-3xl space-y-6 py-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$activityId ? __('activities.edit_activity_heading') : __('activities.add_activity_heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    {{-- Page header --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">
            {{ $activityId ? __('activities.edit_activity_heading') : __('activities.add_activity_heading') }}
        </h1>
        <a href="{{ route('admin.activities.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('activities.back_to_list') }}
        </a>
    </div>

    <div class="space-y-5 border border-border bg-surface p-6">

        {{-- Category --}}
        <div>
            <label class="{{ $labelClass }}" for="activity-category">
                {{ __('activities.category') }}
            </label>
            <x-admin.select id="activity-category" class="{{ $inputClass }}" wire:model="activity_category_id">
                <option value="">{{ __('activities.no_category') }}</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}">
                        {{ ($isNe && $cat->name_ne) ? $cat->name_ne : $cat->name_en }}
                    </option>
                @endforeach
            </x-admin.select>
            @error('activity_category_id')
                <p class="{{ $errorClass }}">{{ $message }}</p>
            @enderror
        </div>

        {{-- Title EN --}}
        <div>
            <label class="{{ $labelClass }}" for="title-en">
                {{ __('activities.title_en') }} <span class="text-status-danger">*</span>
            </label>
            <input id="title-en" type="text" class="{{ $inputClass }}" wire:model="title_en" />
            @error('title_en') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Title NE --}}
        <div>
            <label class="{{ $labelClass }}" for="title-ne">
                {{ __('activities.title_ne') }}
            </label>
            <input id="title-ne" type="text" class="{{ $inputClass }}" wire:model="title_ne" />
            @error('title_ne') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        @if ($koActive)
            {{-- Title KO --}}
            <div>
                <label class="{{ $labelClass }}" for="title-ko">
                    {{ __('activities.title_ko') }}
                </label>
                <input id="title-ko" type="text" class="{{ $inputClass }}" wire:model="title_ko" />
                @error('title_ko') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- Description EN --}}
        <div>
            <label class="{{ $labelClass }}" for="desc-en">
                {{ __('activities.description_en') }}
            </label>
            <textarea id="desc-en" class="{{ $inputClass }} min-h-[120px]" wire:model="description_en"></textarea>
            @error('description_en') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Description NE --}}
        <div>
            <label class="{{ $labelClass }}" for="desc-ne">
                {{ __('activities.description_ne') }}
            </label>
            <textarea id="desc-ne" class="{{ $inputClass }} min-h-[120px]" wire:model="description_ne"></textarea>
            @error('description_ne') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        @if ($koActive)
            {{-- Description KO --}}
            <div>
                <label class="{{ $labelClass }}" for="desc-ko">
                    {{ __('activities.description_ko') }}
                </label>
                <textarea id="desc-ko" class="{{ $inputClass }} min-h-[120px]" wire:model="description_ko"></textarea>
                @error('description_ko') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
            </div>
        @endif

        {{-- Event Date --}}
        <div>
            <label class="{{ $labelClass }}" for="event-date">
                {{ __('activities.event_date') }}
            </label>
            <input id="event-date" type="date" class="{{ $inputClass }}" wire:model="event_date" />
            @error('event_date') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Published toggle --}}
        <div class="flex items-center gap-2">
            <input id="is-published" type="checkbox" class="border-border" wire:model="is_published" />
            <label for="is-published" class="text-sm text-text">{{ __('activities.is_published') }}</label>
        </div>

        {{-- Banner upload --}}
        <div>
            <label class="{{ $labelClass }}">{{ __('activities.banner') }}</label>
            @if ($banner_file_id)
                <p class="mb-2 text-xs text-text-muted">Current banner set (file id: {{ $banner_file_id }}).</p>
            @endif
            <input type="file" wire:model="bannerUpload" accept="image/*" class="w-full max-w-full text-sm text-text" />
            @error('bannerUpload') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Gallery manager --}}
        <div>
            <label class="{{ $labelClass }}">{{ __('activities.gallery') }}</label>

            @if (! empty($galleryRows))
                <div class="mb-3 space-y-2">
                    @foreach ($galleryRows as $i => $row)
                        <div class="flex items-start gap-3 border border-border p-3 bg-surface">
                            <div class="flex flex-col gap-1 pt-1">
                                <button type="button"
                                        wire:click="moveGalleryRow({{ $i }}, -1)"
                                        class="text-text-muted hover:text-text {{ $i === 0 ? 'invisible' : '' }}"
                                        title="{{ __('activities.move_up') }}">&#8593;</button>
                                <button type="button"
                                        wire:click="moveGalleryRow({{ $i }}, 1)"
                                        class="text-text-muted hover:text-text {{ $loop->last ? 'invisible' : '' }}"
                                        title="{{ __('activities.move_down') }}">&#8595;</button>
                            </div>
                            <div class="flex-1 space-y-2">
                                <p class="text-xs text-text-muted">Photo #{{ $i + 1 }} (file id: {{ $row['file_id'] }})</p>
                                <input type="text"
                                       wire:model="galleryRows.{{ $i }}.caption_en"
                                       placeholder="{{ __('activities.caption_en') }}"
                                       class="{{ $inputClass }}" />
                                <input type="text"
                                       wire:model="galleryRows.{{ $i }}.caption_ne"
                                       placeholder="{{ __('activities.caption_ne') }}"
                                       class="{{ $inputClass }}" />
                            </div>
                            <button type="button"
                                    wire:click="removeGalleryRow({{ $i }})"
                                    class="mt-1 text-xs text-status-danger hover:underline">
                                {{ __('activities.remove') }}
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif

            <input type="file" wire:model="galleryUploads" multiple accept="image/*" class="w-full max-w-full text-sm text-text" />
            <p class="mt-1 text-xs text-text-muted">{{ __('activities.gallery_upload') }} (≤ 8 MB each)</p>
            @error('galleryUploads.*') <p class="{{ $errorClass }}">{{ $message }}</p> @enderror
        </div>

        {{-- Member tagger --}}
        <div>
            <label class="{{ $labelClass }}">{{ __('activities.participants') }}</label>

            @foreach ($tags as $i => $tag)
                <div class="mb-2 flex items-center gap-3 border border-border p-3 bg-surface">
                    <div class="flex flex-col gap-1">
                        <button type="button"
                                wire:click="moveTag({{ $i }}, -1)"
                                class="text-text-muted hover:text-text {{ $i === 0 ? 'invisible' : '' }}"
                                title="{{ __('activities.move_up') }}">&#8593;</button>
                        <button type="button"
                                wire:click="moveTag({{ $i }}, 1)"
                                class="text-text-muted hover:text-text {{ $loop->last ? 'invisible' : '' }}"
                                title="{{ __('activities.move_down') }}">&#8595;</button>
                    </div>
                    <div class="flex-1 space-y-1">
                        @if ($tag['member_id'])
                            <p class="text-sm text-text">{{ $tag['name'] }}</p>
                            <p class="text-xs text-text-muted">Member ID: {{ $tag['member_id'] }}</p>
                        @else
                            <input type="text"
                                   wire:model="tags.{{ $i }}.name"
                                   placeholder="{{ __('activities.free_text_name') }}"
                                   class="{{ $inputClass }}" />
                        @endif
                    </div>
                    <button type="button"
                            wire:click="removeTag({{ $i }})"
                            class="text-xs text-status-danger hover:underline">
                        {{ __('activities.remove') }}
                    </button>
                </div>
            @endforeach

            {{-- Member search --}}
            <div class="mt-2 space-y-1">
                <input type="text"
                       wire:model.live.debounce.300ms="memberSearch"
                       placeholder="{{ __('activities.member_search') }}"
                       class="{{ $inputClass }}" />
                @if (! empty($searchedMembers))
                    <div class="border border-border bg-surface shadow-sm">
                        @foreach ($searchedMembers as $m)
                            <button type="button"
                                    wire:click="selectMember({{ $m['id'] }})"
                                    class="w-full px-3 py-2 text-left text-sm text-text hover:bg-brand-primary/10">
                                {{ $m['name'] }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <button type="button"
                    wire:click="addTag"
                    class="mt-2 border border-border px-3 py-1.5 text-xs text-text-muted hover:text-text">
                {{ __('activities.add_participant') }}
            </button>
        </div>

        {{-- Sub-Orgs SP1 Phase B (Task 16): share-scope control, mirrors event-form.blade.php --}}
        @if ($suborgsEnabled)
            <x-admin.suborg-share-scope
                :share-scope="$shareScope"
                :share-targets="$shareTargets"
                :is-master-admin="$isMasterAdmin"
                :scope-options="$shareScopeOptions"
                :target-options="$shareTargetOptions"
            />
        @endif

        {{-- Actions --}}
        <div class="flex items-center gap-3 border-t border-border pt-4">
            <button wire:click="save"
                    class="bg-brand-primary px-6 py-2 text-sm text-white hover:bg-brand-primary/90">
                {{ __('activities.save') }}
            </button>
            <a href="{{ route('admin.activities.index') }}"
               class="border border-border px-6 py-2 text-sm text-text hover:text-text-muted">
                {{ __('activities.cancel') }}
            </a>

            @if ($activityId)
                <button wire:click="delete"
                        wire:confirm="{{ __('activities.confirm_delete_form') }}"
                        class="ml-auto text-sm text-status-danger hover:underline">
                    {{ __('activities.delete') }}
                </button>
            @endif
        </div>
    </div>
</div>
