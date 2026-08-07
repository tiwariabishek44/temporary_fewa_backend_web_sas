<div class="mx-auto md:max-w-3xl space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$isEdit ? __('downloads.admin.edit_title', ['title' => $download->title_en]) : __('downloads.admin.create_title')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')"
    />
    <div class="hidden md:flex items-center justify-between">
        <div>
            <h2 class="text-2xl font-bold text-text">
                {{ $isEdit ? __('downloads.admin.edit_title', ['title' => $download->title_en]) : __('downloads.admin.create_title') }}
            </h2>
        </div>
        <a href="{{ route('admin.downloads.index') }}" class="text-sm text-text-muted hover:text-text" wire:navigate>
            &larr; {{ __('common.back') }}
        </a>
    </div>

    <form wire:submit.prevent class="space-y-6">
        {{-- Sub-Orgs SP1 Phase B (Task 18): share-scope control, mirrors event-form.blade.php --}}
        @if ($suborgsEnabled)
            <x-admin.suborg-share-scope
                :share-scope="$shareScope"
                :share-targets="$shareTargets"
                :is-master-admin="$isMasterAdmin"
                :scope-options="$shareScopeOptions"
                :target-options="$shareTargetOptions"
            />
        @endif

        {{-- Title --}}
        <section class="rounded-lg border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('downloads.admin.sections.content') }}</h3>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="titleEn" class="block text-sm font-medium text-text">{{ __('downloads.admin.fields.title_en') }} <span class="text-status-danger">*</span></label>
                    <input type="text" id="titleEn" wire:model="titleEn" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary" required>
                    @error('titleEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="titleNe" class="block text-sm font-medium text-text">{{ __('downloads.admin.fields.title_ne') }}</label>
                    <input type="text" id="titleNe" wire:model="titleNe" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                    @error('titleNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                <div>
                    <label for="titleKo" class="block text-sm font-medium text-text">{{ __('downloads.admin.fields.title_ko') }}</label>
                    <input type="text" id="titleKo" wire:model="titleKo" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                    @error('titleKo') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="descriptionEn" class="block text-sm font-medium text-text">{{ __('downloads.admin.fields.description_en') }}</label>
                    <textarea id="descriptionEn" wire:model="descriptionEn" rows="3" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
                    @error('descriptionEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="descriptionNe" class="block text-sm font-medium text-text">{{ __('downloads.admin.fields.description_ne') }}</label>
                    <textarea id="descriptionNe" wire:model="descriptionNe" rows="3" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
                    @error('descriptionNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                <div>
                    <label for="descriptionKo" class="block text-sm font-medium text-text">{{ __('downloads.admin.fields.description_ko') }}</label>
                    <textarea id="descriptionKo" wire:model="descriptionKo" rows="3" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
                    @error('descriptionKo') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @endif
            </div>
        </section>

        {{-- File Upload --}}
        <section class="rounded-lg border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('downloads.admin.sections.file') }}</h3>

            @if ($existingFileName)
                <div class="flex items-center gap-3 rounded-lg border border-border bg-surface px-4 py-3">
                    <svg class="h-5 w-5 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                    </svg>
                    <span class="flex-1 text-sm text-text">{{ $existingFileName }}</span>
                    @if ($existingFileUrl)
                        <a href="{{ $existingFileUrl }}" target="_blank" class="text-xs font-medium text-brand-primary hover:underline">{{ __('downloads.admin.actions.preview') }}</a>
                    @endif
                </div>
                <p class="text-xs text-text-muted">{{ __('downloads.admin.help.replace_file') }}</p>
            @endif

            <div>
                <label for="fileUpload" class="block text-sm font-medium text-text">
                    {{ $existingFileName ? __('downloads.admin.fields.replace_file') : __('downloads.admin.fields.file') }}
                    @unless ($existingFileName) <span class="text-status-danger">*</span> @endunless
                </label>
                <input type="file" id="fileUpload" wire:model="fileUpload"
                    class="mt-1 w-full text-sm text-text file:mr-4 file:rounded-lg file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-sm file:font-medium file:text-brand-primary hover:file:bg-brand-primary/20">
                <div wire:loading wire:target="fileUpload" class="mt-2 flex items-center gap-2 text-sm text-brand-primary">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    {{ __('common.uploading') }}...
                </div>
                @error('fileUpload') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                <p class="mt-1 text-xs text-text-muted">{{ __('downloads.admin.help.file_hint') }}</p>
            </div>
        </section>

        {{-- Actions --}}
        <div class="flex flex-wrap items-center justify-end gap-3">
            <button type="button" wire:click="saveDraft"
                class="inline-flex items-center gap-2 rounded-lg border border-border bg-white px-5 py-2.5 text-sm font-medium text-text transition hover:bg-surface"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="saveDraft">{{ __('downloads.admin.actions.save_draft') }}</span>
                <span wire:loading wire:target="saveDraft">{{ __('common.saving') }}...</span>
            </button>
            <button type="button" wire:click="savePublished"
                class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="savePublished">{{ __('downloads.admin.actions.save_publish') }}</span>
                <span wire:loading wire:target="savePublished">{{ __('common.saving') }}...</span>
            </button>
        </div>
    </form>
</div>
