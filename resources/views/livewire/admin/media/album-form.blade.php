<div class="space-y-8">
    <form wire:submit.prevent="save" class=" border border-border bg-white p-6 shadow-sm space-y-6">
        <header class="flex items-start justify-between">
            <div></div>
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.media.albums.index') }}" class="btn-ghost text-sm">{{ __('media.admin.albums.actions.back') }}</a>
                <button type="submit" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('media.admin.albums.actions.save') }}</button>
            </div>
        </header>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('media.admin.albums.fields.title_en') }} <span class="text-status-danger">*</span>
                    </label>
                    <input type="text" wire:model.defer="titleEn" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="{{ __('media.admin.albums.fields.title_en_placeholder') }}">
                    @error('titleEn') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.fields.title_ne') }}</label>
                    <input type="text" wire:model.defer="titleNe" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40" placeholder="{{ __('media.admin.albums.fields.title_ne_placeholder') }}">
                    @error('titleNe') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.fields.title_ko') }}</label>
                    <input type="text" wire:model.defer="titleKo" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('titleKo') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @endif
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.fields.description_en') }}</label>
                    <textarea wire:model.defer="descriptionEn" rows="4" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('descriptionEn') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.fields.description_ne') }}</label>
                    <textarea wire:model.defer="descriptionNe" rows="4" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('descriptionNe') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @if ($koActive)
                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.fields.description_ko') }}</label>
                    <textarea wire:model.defer="descriptionKo" rows="4" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('descriptionKo') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @endif
            </div>

            <div class="space-y-4">
                {{-- Sub-Orgs SP1 Phase B (Task 17): share-scope control, mirrors event-form.blade.php --}}
                @if ($suborgsEnabled)
                    <x-admin.suborg-share-scope
                        :share-scope="$shareScope"
                        :share-targets="$shareTargets"
                        :is-master-admin="$isMasterAdmin"
                        :scope-options="$shareScopeOptions"
                        :target-options="$shareTargetOptions"
                    />
                @endif

                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.albums.fields.cover_image') }}</label>
                    <div class="relative border border-border bg-surface p-4 text-sm text-text-muted">
                        @if ($coverUpload)
                            <img src="{{ $coverUpload->temporaryUrl() }}" alt="Cover preview" class="aspect-square w-full object-cover">
                        @elseif ($coverPreview)
                            <img src="{{ $coverPreview }}" alt="Cover preview" class="aspect-square w-full object-cover">
                        @else
                            <div class="flex aspect-square w-full items-center justify-center border border-dashed border-border">
                                <span>{{ __('media.admin.albums.fields.cover_placeholder') }}</span>
                            </div>
                        @endif
                    </div>
                    <x-image-cropper
                        name="coverUpload"
                        :label="__('media.admin.albums.fields.cover_image')"
                    />
                </div>

                <div>
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('media.admin.albums.fields.publish_status') }} <span class="text-status-danger">*</span>
                    </label>
                    <x-admin.select wire:model="publishStatus" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="draft">{{ __('media.admin.albums.labels.draft') }}</option>
                        <option value="published">{{ __('media.admin.albums.labels.published') }}</option>
                        <option value="archived">{{ __('media.admin.albums.labels.archived') }}</option>
                    </x-admin.select>
                    @error('publishStatus') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center gap-3">
                    <input type="checkbox" wire:model="isFeatured" id="isFeatured" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                    <label for="isFeatured" class="text-sm text-text">{{ __('media.admin.albums.fields.is_featured') }}</label>
                </div>
            </div>
        </div>
    </form>

    <section class=" border border-border bg-white p-6 shadow-sm">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="font-display text-xl font-semibold text-text">{{ __('media.admin.items.heading') }}</h2>
                <p class="text-sm text-text-muted">{{ __('media.admin.items.subtitle') }}</p>
                <p class="text-xs text-text-muted">{{ __('media.admin.items.validation.autosave_hint') }}</p>
            </div>
            <button type="button" wire:click="startAddItem" class="btn-secondary flex-shrink-0 text-sm">
                {{ __('media.admin.items.actions.add') }}
            </button>
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.table.preview') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.table.title') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.table.status') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($items as $item)
                        <tr>
                            <td data-label="{{ __('media.admin.items.table.preview') }}" class="px-4 py-3">
                                <div class="h-16 w-16 overflow-hidden border border-border bg-surface">
                                    @if ($item['image_url'])
                                        <img src="{{ $item['image_url'] }}" alt="{{ $item['title_en'] ?? $item['title_ne'] ?? 'Item' }}" class="h-full w-full object-cover">
                                    @else
                                        <div class="flex h-full w-full items-center justify-center text-xs text-text-muted">{{ __('media.admin.items.labels.no_image') }}</div>
                                    @endif
                                </div>
                            </td>
                            <td data-label="{{ __('media.admin.items.table.title') }}" class="px-4 py-3 text-sm text-text">
                                <div class="font-semibold text-text">{{ $item['title_en'] ?? '—' }}</div>
                                <div class="text-xs text-text-muted">{{ $item['caption_en'] ? \Illuminate\Support\Str::limit($item['caption_en'], 60) : '—' }}</div>
                            </td>
                            <td data-label="{{ __('media.admin.items.table.status') }}" class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold {{ $item['is_active'] ? 'bg-status-success/10 text-status-success' : 'bg-surface-2 text-text-muted' }}">
                                    {{ $item['is_active'] ? __('media.admin.items.labels.active') : __('media.admin.items.labels.inactive') }}
                                </span>
                            </td>
                            <td data-actions class="px-4 py-3 text-right text-sm">
                                <div class="flex flex-wrap items-center justify-end gap-3">
                                    <button type="button" wire:click="toggleItem({{ $item['id'] }})" class="text-text-muted hover:text-text">
                                        {{ $item['is_active'] ? __('media.admin.items.actions.hide') : __('media.admin.items.actions.show') }}
                                    </button>
                                    <button type="button" wire:click="startEditItem({{ $item['id'] }})" class="text-brand-primary hover:underline">
                                        {{ __('media.admin.items.actions.edit') }}
                                    </button>
                                    <button type="button" wire:click="deleteItem({{ $item['id'] }})" onclick="if(!confirm('{{ __('media.admin.items.actions.delete_confirm') }}')) { event.stopImmediatePropagation(); }" class="text-status-danger hover:text-status-danger/80">
                                        {{ __('media.admin.items.actions.delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-sm text-text-muted">
                                {{ __('media.admin.items.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($showItemModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/30 p-4" role="dialog" aria-modal="true" aria-labelledby="album-item-modal-title" @keydown.escape.window="$wire.set('showItemModal', false)">
            {{-- Task 16 follow-up: the multi-image preview grid can push this panel past the
                 viewport, so the panel is height-capped and only the BODY scrolls — the header
                 and the Cancel/Add row stay reachable at any viewport height. Mirrors the
                 modal pattern in chat/chat-dashboard.blade.php + forms/submissions-table.blade.php. --}}
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col border border-border bg-white shadow-lg" x-data x-trap.noscroll="true">
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-border px-6 py-4">
                    <div>
                        <h3 id="album-item-modal-title" class="font-display text-xl font-semibold text-text">
                            {{ $isEditingItem ? __('media.admin.items.modal.edit_heading') : __('media.admin.items.modal.create_heading') }}
                        </h3>
                        <p class="text-sm text-text-muted">{{ __('media.admin.items.modal.subtitle') }}</p>
                    </div>
                    <button type="button" wire:click="$set('showItemModal', false)" class="text-text-muted hover:text-text">×</button>
                </div>

                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-6" data-media-item-modal-body>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.fields.title_en') }}</label>
                        <input type="text" wire:model.defer="itemForm.title_en" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('itemForm.title_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.fields.title_ne') }}</label>
                        <input type="text" wire:model.defer="itemForm.title_ne" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('itemForm.title_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.fields.caption_en') }}</label>
                        <textarea wire:model.defer="itemForm.caption_en" rows="3" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('itemForm.caption_en') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('media.admin.items.fields.caption_ne') }}</label>
                        <textarea wire:model.defer="itemForm.caption_ne" rows="3" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('itemForm.caption_ne') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex items-center gap-3">
                        <input type="checkbox" wire:model.defer="itemForm.is_active" id="itemIsActive" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                        <label for="itemIsActive" class="text-sm text-text">{{ __('media.admin.items.fields.is_active') }}</label>
                    </div>
                    <div>
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ $isEditingItem ? __('media.admin.items.fields.image') : __('media.admin.items.fields.images') }}
                            @unless ($isEditingItem)
                                <span class="text-status-danger">*</span>
                            @endunless
                        </label>

                        @if ($isEditingItem)
                            <x-image-cropper name="itemUpload" />
                        @else
                            {{-- Task 16: pick MANY images at once; the single title/caption
                                 above applies to every image in this batch. --}}
                            <p class="mt-1 text-xs text-text-muted">{{ __('media.admin.items.fields.images_help') }}</p>
                            <input
                                type="file"
                                wire:model="itemUploads"
                                multiple
                                accept="image/jpeg,image/png,image/webp"
                                class="mt-2 block w-full border border-border px-3 py-2 text-sm text-text file:mr-3 file:border file:border-border file:bg-surface file:px-3 file:py-1 file:text-sm file:font-semibold file:uppercase file:tracking-wide file:text-text-muted focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            >
                            <div wire:loading wire:target="itemUploads" class="mt-2 text-xs text-text-muted">{{ __('media.admin.items.labels.uploading') }}</div>
                            @error('itemUploads') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                            @error('itemUploads.*') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror

                            @if (! empty($itemUploads))
                                <div class="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-4">
                                    @foreach ($itemUploads as $index => $upload)
                                        @if ($upload instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile && str_starts_with($upload->getMimeType() ?? '', 'image/'))
                                            <div class="relative border border-border bg-surface">
                                                <img src="{{ $upload->temporaryUrl() }}" alt="Selected preview" class="aspect-square w-full object-cover">
                                                <button type="button" wire:click="removeItemUpload({{ $index }})" class="absolute right-1 top-1 flex h-5 w-5 items-center justify-center bg-black/60 text-xs leading-none text-white hover:bg-black/80" aria-label="{{ __('media.admin.items.actions.remove_selected') }}">×</button>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                                <p class="mt-2 text-xs text-text-muted">{{ trans_choice('media.admin.items.labels.selected_count', count($itemUploads), ['count' => count($itemUploads)]) }}</p>
                            @endif
                        @endif
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-end gap-3 border-t border-border px-6 py-4" data-media-item-modal-actions>
                    <button type="button" wire:click="$set('showItemModal', false)" class="btn-ghost text-sm">{{ __('media.admin.items.actions.cancel') }}</button>
                    <button type="button" wire:click="saveItem" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ $isEditingItem ? __('media.admin.items.actions.update') : __('media.admin.items.actions.add_confirm') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
