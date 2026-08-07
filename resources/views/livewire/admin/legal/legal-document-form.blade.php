<form wire:submit.prevent="saveDraft" class="mx-auto md:max-w-5xl space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$heading" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />
    <div class="flex items-center justify-between">
        <h2 class="hidden md:block text-2xl font-bold text-text">{{ $heading }}</h2>
        <div class="flex gap-2">
            <button type="button" wire:click="saveDraft"
                class="inline-flex items-center gap-2 rounded-lg border border-border bg-white px-5 py-2.5 text-sm font-medium text-text transition hover:bg-surface">
                {{ __('legal.admin.actions.save_draft') }}
            </button>
            <button type="button" wire:click="savePublished"
                class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover">
                {{ __('legal.admin.actions.save_publish') }}
            </button>
        </div>
    </div>

    <section class="rounded-lg border border-border bg-white p-6 shadow-sm space-y-4">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="titleEn" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.title_en') }} <span class="text-status-danger">*</span></label>
                <input type="text" id="titleEn" wire:model.live="titleEn" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('titleEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="titleNe" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.title_ne') }} <span class="text-status-danger">*</span></label>
                <input type="text" id="titleNe" wire:model.lazy="titleNe" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('titleNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @if ($koActive)
            <div>
                <label for="titleKo" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.title_ko') }}</label>
                <input type="text" id="titleKo" wire:model.lazy="titleKo" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('titleKo') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            @endif
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label for="legalCategoryId" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.category') }} <span class="text-status-danger">*</span></label>
                <x-admin.select id="legalCategoryId" wire:model="legalCategoryId" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                    <option value="">—</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                    @endforeach
                </x-admin.select>
                @error('legalCategoryId') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="slug" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.slug') }} <span class="text-status-danger">*</span></label>
                <input type="text" id="slug" wire:model.lazy="slug" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('slug') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="effectiveFrom" class="block text-sm font-medium text-text">{{ __('legal.admin.fields.effective_from') }}</label>
                <input type="date" id="effectiveFrom" wire:model.lazy="effectiveFrom" class="mt-1 w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                @error('effectiveFrom') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium text-text">{{ __('legal.admin.fields.body_en') }}</label>
            <x-forms.rich-text-editor name="bodyEn" :value="$bodyEn ?? ''" :error="$errors->first('bodyEn')" />
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium text-text">{{ __('legal.admin.fields.body_ne') }}</label>
            <x-forms.rich-text-editor name="bodyNe" :value="$bodyNe ?? ''" :error="$errors->first('bodyNe')" />
        </div>
        @if ($koActive)
        <div>
            <label class="mb-1 block text-sm font-medium text-text">{{ __('legal.admin.fields.body_ko') }}</label>
            <x-forms.rich-text-editor name="bodyKo" :value="$bodyKo ?? ''" :error="$errors->first('bodyKo')" />
        </div>
        @endif
    </section>

    <section class="rounded-lg border border-border bg-white p-6 shadow-sm space-y-4">
        <h3 class="text-sm font-medium text-text">{{ __('legal.admin.fields.pdfs') }}</h3>

        <div>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <input type="file" id="newPdf" wire:model="newPdf" accept="application/pdf"
                    class="w-full text-sm text-text file:mr-4 file:rounded-lg file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-sm file:font-medium file:text-brand-primary hover:file:bg-brand-primary/20">
                <button type="button" wire:click="addPdf"
                    class="inline-flex items-center gap-2 rounded-lg border border-border bg-white px-4 py-2 text-sm font-medium text-text transition hover:bg-surface"
                    wire:loading.attr="disabled" wire:target="newPdf,addPdf">
                    {{ __('legal.admin.actions.upload_pdf') }}
                </button>
            </div>
            <div wire:loading wire:target="newPdf" class="mt-2 flex items-center gap-2 text-sm text-brand-primary">
                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                {{ __('legal.admin.actions.upload_pdf') }}…
            </div>
            @error('newPdf') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
        </div>

        @if (count($existingAttachments) || count($stagedAttachments))
            <ul class="divide-y divide-border rounded-lg border border-border">
                @foreach ($existingAttachments as $att)
                    <li class="flex items-center justify-between gap-3 px-4 py-3">
                        <div class="flex items-center gap-3">
                            <svg class="h-5 w-5 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                            </svg>
                            <span class="text-sm text-text">{{ $att['name'] }}</span>
                        </div>
                        <button type="button" wire:click="removeAttachment({{ $att['id'] }})"
                            wire:confirm="{{ __('common.confirm_remove_file') }}"
                            aria-label="{{ __('legal.admin.actions.delete') }}"
                            class="rounded p-1.5 text-text-muted transition hover:bg-status-danger/10 hover:text-status-danger"
                            title="{{ __('legal.admin.actions.delete') }}">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                        </button>
                    </li>
                @endforeach
                @foreach ($stagedAttachments as $staged)
                    <li class="flex items-center gap-3 bg-surface px-4 py-3">
                        <svg class="h-5 w-5 text-text-muted" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                        </svg>
                        <span class="text-sm text-text">{{ $staged['name'] }} <em class="text-text-muted">{{ __('legal.admin.fields.pending_save') }}</em></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</form>
