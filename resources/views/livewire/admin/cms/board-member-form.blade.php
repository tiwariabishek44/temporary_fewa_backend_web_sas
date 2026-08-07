<div class="space-y-6" data-board-member-form>
    @php $isEdit = $member && $member->exists; @endphp

    {{-- MOBILE (md:hidden): house-style header --}}
    <x-admin.mobile.header
        :title="$isEdit ? __('cms.board.edit_title') : __('cms.board.create_title')"
        :eyebrow="__('nav.admin.board_members')"
        :eyebrow-href="route('admin.board-members.index')" />

    <div class="hidden md:block">
        <a href="{{ route('admin.board-members.index') }}" class="text-sm text-text-muted hover:text-brand-primary">&larr; {{ __('nav.admin.board_members') }}</a>
        <h1 class="mt-1 text-lg font-semibold text-text">{{ $isEdit ? __('cms.board.edit_title') : __('cms.board.create_title') }}</h1>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Section 1: Photo + visibility --}}
        <x-admin.section-block number="1" title="{{ __('cms.board.sections.photo') }}" description="{{ __('cms.board.sections.photo_hint') }}">
            <div class="grid gap-6 lg:grid-cols-2">
                <div class="space-y-3">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('cms.board.fields.photo') }}
                    </label>
                    @if ($photoUpload)
                        <img src="{{ $photoUpload->temporaryUrl() }}" alt="" class="h-32 w-32 object-cover shadow-sm">
                    @elseif (! empty($form['photo_path']))
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($form['photo_path']) }}" alt="" class="h-32 w-32 object-cover shadow-sm">
                    @else
                        <span class="flex h-32 w-32 items-center justify-center bg-surface-alt text-text-muted">
                            <i aria-hidden="true" class="ph ph-user text-4xl"></i>
                        </span>
                    @endif
                    <x-image-cropper name="photoUpload" :help="__('cms.board.fields.photo_hint')" />
                    @error('photoUpload')
                        <p role="alert" class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-4">
                    <div class="space-y-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.board.fields.publish_status') }}
                        </label>
                        <select wire:model.defer="form.publish_status"
                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="draft">{{ __('cms.board.status.draft') }}</option>
                            <option value="published">{{ __('cms.board.status.published') }}</option>
                            <option value="archived">{{ __('cms.board.status.archived') }}</option>
                        </select>
                        @error('form.publish_status')
                            <p role="alert" class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('cms.board.fields.order_index') }}
                        </label>
                        <input type="number" min="0" wire:model.defer="form.order_index"
                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <p class="text-xs text-text-muted">{{ __('cms.board.fields.order_hint') }}</p>
                        @error('form.order_index')
                            <p role="alert" class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center gap-3 border border-border bg-surface p-3">
                        <input type="checkbox" wire:model.defer="form.is_active" class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                        <label class="text-sm font-medium text-text">{{ __('cms.board.fields.is_active') }}</label>
                    </div>
                </div>
            </div>
        </x-admin.section-block>

        {{-- Section 2: Identity --}}
        <x-admin.section-block number="2" title="{{ __('cms.board.sections.identity') }}" description="{{ __('cms.board.sections.identity_hint') }}">
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.board.fields.full_name_en') }}"
                    name-en="form.full_name_en" name-ne="form.full_name_ne" name-ko="form.full_name_ko"
                    :ko-active="$koActive" :required="true" type="text" />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.board.fields.role_title_en') }}"
                    name-en="form.role_title_en" name-ne="form.role_title_ne" name-ko="form.role_title_ko"
                    :ko-active="$koActive" :required="true" type="text" />
            </div>
        </x-admin.section-block>

        {{-- Section 3: Detail (bio + term) --}}
        <x-admin.section-block number="3" title="{{ __('cms.board.sections.detail') }}" description="{{ __('cms.board.sections.detail_hint') }}">
            <div class="space-y-6">
                <x-admin.bilingual-field-group
                    label="{{ __('cms.board.fields.bio_en') }}"
                    name-en="form.bio_en" name-ne="form.bio_ne" name-ko="form.bio_ko"
                    :ko-active="$koActive" type="textarea" rows="6"
                    help-text="{{ __('cms.board.fields.bio_hint') }}" />

                <x-admin.bilingual-field-group
                    label="{{ __('cms.board.fields.term_en') }}"
                    name-en="form.term_en" name-ne="form.term_ne" name-ko="form.term_ko"
                    :ko-active="$koActive" type="text"
                    help-text="{{ __('cms.board.fields.term_hint') }}" />
            </div>
        </x-admin.section-block>

        {{-- Section 4: Contact & social --}}
        <x-admin.section-block number="4" title="{{ __('cms.board.sections.contact') }}" description="{{ __('cms.board.sections.contact_hint') }}">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.board.fields.email') }}</label>
                    <input type="email" wire:model.defer="form.email"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('form.email') <p role="alert" class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.board.fields.phone') }}</label>
                    <input type="text" wire:model.defer="form.phone"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('form.phone') <p role="alert" class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.board.fields.facebook_url') }}</label>
                    <input type="url" wire:model.defer="form.facebook_url" placeholder="https://facebook.com/..."
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('form.facebook_url') <p role="alert" class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('cms.board.fields.linkedin_url') }}</label>
                    <input type="url" wire:model.defer="form.linkedin_url" placeholder="https://linkedin.com/in/..."
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('form.linkedin_url') <p role="alert" class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-admin.section-block>

        {{-- Form Actions --}}
        <div class="sticky bottom-4 z-10 flex justify-end gap-3 border-2 border-brand-primary/20 bg-white p-4 shadow-lg">
            <a href="{{ route('admin.board-members.index') }}" class="btn border border-border bg-white text-sm font-semibold text-text hover:border-brand-primary transition-colors">
                {{ __('cms.actions.cancel') }}
            </a>
            <button type="submit" class="btn-primary px-8 text-sm shadow-md hover:shadow-lg transition-shadow" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('cms.actions.save') }}
            </button>
        </div>
    </form>
</div>
