<div class="space-y-4">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$this->isEditing() ? __('Edit form') : __('New form')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    <div class="hidden md:flex items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-semibold text-text">
                {{ $this->isEditing() ? __('Edit form') : __('New form') }}
            </h1>
            <p class="text-sm text-text-muted">{{ __('Define the form and its fields. Drag to reorder.') }}</p>
        </div>
        @if (\Illuminate\Support\Facades\Route::has('admin.forms.index'))
            <a href="{{ route('admin.forms.index') }}"
               class="inline-flex items-center gap-1.5 border border-border px-3 py-1.5 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                <i class="ph ph-arrow-left"></i>
                {{ __('Back to forms') }}
            </a>
        @endif
    </div>

    {{-- ── Form meta ───────────────────────────────────────────────────── --}}
    <form wire:submit.prevent="save" class="border border-border bg-white shadow-sm">
        <div class="px-4 py-3">
            <h2 class="text-sm font-semibold text-text">{{ __('Form details') }}</h2>
        </div>
        <div class="border-t border-border"></div>

        <div class="space-y-5 px-5 py-5">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('Title') }} (EN) <span class="text-status-danger">*</span>
                    </label>
                    <input type="text" wire:model="meta.title_en"
                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('meta.title_en') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('Title') }} (NE)
                    </label>
                    <input type="text" wire:model="meta.title_ne"
                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('meta.title_ne') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
                @if ($koActive)
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('Title') }} (KO)
                        </label>
                        <input type="text" wire:model="meta.title_ko"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('meta.title_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                @endif
            </div>

            {{-- Rich-text bilingual descriptions. Reuses the Livewire-safe Trix
                 component (wire:ignore + @entangle), uploads inline images to the
                 admin form-description endpoint, and is sanitized on save via the
                 Purifier `richtext` profile. Trix assets are loaded once below via
                 @assets. The form-light-trix-scope class keeps the editor body on
                 the light tenant-admin surface. --}}
            <div class="grid gap-4 form-light-trix-scope md:grid-cols-2">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Description') }} (EN)</label>
                    <x-superadmin.trix-editor
                        field="meta.description_en"
                        :value="$meta['description_en'] ?? ''"
                        editorId="form-description-en"
                        noscriptClass="border-border bg-surface text-text"
                        :uploadUrl="route('admin.forms.description-uploads')" />
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Description') }} (NE)</label>
                    <x-superadmin.trix-editor
                        field="meta.description_ne"
                        :value="$meta['description_ne'] ?? ''"
                        editorId="form-description-ne"
                        noscriptClass="border-border bg-surface text-text"
                        :uploadUrl="route('admin.forms.description-uploads')" />
                </div>
                @if ($koActive)
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Description') }} (KO)</label>
                        <x-superadmin.trix-editor
                            field="meta.description_ko"
                            :value="$meta['description_ko'] ?? ''"
                            editorId="form-description-ko"
                            noscriptClass="border-border bg-surface text-text"
                            :uploadUrl="route('admin.forms.description-uploads')" />
                    </div>
                @endif
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Success message') }} (EN)</label>
                    <textarea wire:model="meta.success_message_en" rows="2"
                              placeholder="{{ __('Shown after a successful submission.') }}"
                              class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Success message') }} (NE)</label>
                    <textarea wire:model="meta.success_message_ne" rows="2"
                              class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                </div>
                @if ($koActive)
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Success message') }} (KO)</label>
                        <textarea wire:model="meta.success_message_ko" rows="2"
                                  class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('meta.success_message_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                @endif
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Opens at') }}</label>
                    <input type="datetime-local" wire:model="meta.opens_at"
                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('meta.opens_at') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Closes at') }}</label>
                    <input type="datetime-local" wire:model="meta.closes_at"
                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('meta.closes_at') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Max submissions') }}</label>
                    <input type="number" min="1" wire:model="meta.max_submissions"
                           placeholder="{{ __('Unlimited') }}"
                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('meta.max_submissions') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Notify emails') }}</label>
                    <input type="text" wire:model="meta.notify_emails_text"
                           placeholder="{{ __('comma-separated addresses') }}"
                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('meta.notify_emails_text') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Member-match field') }}</label>
                    <x-admin.select wire:model="meta.member_match_field_id"
                            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('None') }}</option>
                        @foreach ($phoneFields as $pf)
                            <option value="{{ $pf->id }}">{{ $pf->label_en }} ({{ $pf->key }})</option>
                        @endforeach
                    </x-admin.select>
                    <p class="text-xs text-text-muted">{{ __('Phone field used to link submissions to members.') }}</p>
                    @error('meta.member_match_field_id') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>
            </div>

            {{-- Cover banner (optional, 3:2). Mirrors the ad-banner cropper flow:
                 crop → Livewire temp upload → stored to the public disk on save. --}}
            <div class="space-y-3 border border-border bg-surface p-4">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Cover banner (3:2)') }}</label>
                    <span class="text-xs text-text-muted">{{ __('Optional. Shown atop the public form.') }}</span>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="border border-border bg-white p-3 text-center">
                        @if ($bannerPreviewUrl)
                            <img src="{{ $bannerPreviewUrl }}" class="mx-auto w-full object-cover" style="aspect-ratio: 3 / 2;" alt="{{ __('Cover banner preview') }}">
                        @else
                            <div class="flex w-full items-center justify-center bg-surface text-xs text-text-muted" style="aspect-ratio: 3 / 2;">
                                {{ __('No banner') }}
                            </div>
                        @endif
                    </div>
                    <x-image-cropper
                        name="bannerUpload"
                        :aspect-ratio="3/2"
                        accept="image/jpeg,image/png,image/webp"
                        :remove-action="$bannerPreviewUrl ? 'removeBanner' : null"
                        help="{{ __('JPG, PNG or WebP. Cropped to a 3:2 banner.') }}"
                        preview-class="h-20 w-32 object-cover"
                    />
                </div>
                @error('bannerUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Disable Save while any description image is still uploading. The Trix
             component emits `trix-uploads-pending` (detail.pending) on every
             in-flight-count change; saving mid-upload would persist a base64
             data: URI that Purifier strips into a broken <img>. Scoped to this
             footer so the field-modal / banner controls are untouched. Mirrors
             the superadmin Custom Pages save-button guard. --}}
        <div x-data="{ uploadsPending: false }"
             @trix-uploads-pending.window="uploadsPending = $event.detail.pending"
             class="flex gap-2 border-t border-border px-5 py-4">
            <button type="submit" x-bind:disabled="uploadsPending"
                    class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-50">
                <i class="ph ph-check"></i>
                <span x-text="uploadsPending ? '{{ __('Uploading image…') }}' : '{{ __('Save form') }}'">{{ __('Save form') }}</span>
            </button>
        </div>
    </form>

    {{-- ── Field list (only once the form exists) ──────────────────────── --}}
    @if ($this->isEditing())
        <div class="border border-border bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 px-4 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-text">{{ __('Fields') }}</h2>
                    <p class="text-xs text-text-muted">{{ __('Drag rows to reorder. Keys are generated from labels.') }}</p>
                </div>
                <button type="button" wire:click="startField"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <i class="ph ph-plus"></i>
                    {{ __('Add field') }}
                </button>
            </div>

            <div class="border-t border-border"></div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="w-10 px-2 py-3"></th>
                            <th class="px-4 py-3 text-left">{{ __('Key') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Label') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Type') }}</th>
                            <th class="px-4 py-3 text-center">{{ __('Required') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border" id="form-field-rows">
                        @forelse ($fields as $f)
                            <tr class="hover:bg-surface-alt/50"
                                wire:key="form-field-{{ $f->id }}"
                                data-form-field-id="{{ $f->id }}"
                                draggable="true">
                                <td class="w-10 px-2 py-3 align-top text-center">
                                    <span class="inline-flex h-6 w-6 cursor-grab items-center justify-center text-text-muted active:cursor-grabbing"
                                          title="{{ __('Drag to reorder') }}">
                                        <i class="ph ph-dots-six-vertical"></i>
                                    </span>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <code class="bg-surface-alt px-1.5 py-0.5 text-xs text-text">{{ $f->key }}</code>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="font-medium text-text">{{ $f->label_en }}</div>
                                    @if ($f->label_ne)
                                        <div class="text-xs text-text-muted">{{ $f->label_ne }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top text-text-muted">{{ $f->type }}</td>
                                <td class="px-4 py-3 align-top text-center">
                                    @if ($f->is_required)
                                        <i class="ph ph-check text-status-success"></i>
                                    @else
                                        <span class="text-text-muted">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top text-right">
                                    <button type="button" wire:click="editField({{ $f->id }})"
                                            class="text-brand-primary hover:underline mr-3">{{ __('Edit') }}</button>
                                    <button type="button" wire:click="removeField({{ $f->id }})"
                                            onclick="return confirm('{{ __('Remove this field?') }}')"
                                            class="text-status-danger hover:underline">{{ __('Remove') }}</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-admin.empty-state icon="ph-list-checks"
                                                          title="{{ __('No fields yet') }}"
                                                          description="{{ __('Add fields to build your form.') }}">
                                        <button type="button" wire:click="startField"
                                                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-primary/90">
                                            <i class="ph ph-plus"></i>
                                            {{ __('Add field') }}
                                        </button>
                                    </x-admin.empty-state>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ── Field modal ─────────────────────────────────────────────── --}}
        @if ($showFieldModal)
            <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
                <div class="mt-10 w-full max-w-2xl border border-border bg-white shadow-lg">
                    <div class="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
                        <h3 class="text-sm font-semibold text-text">
                            {{ $editingFieldId ? __('Edit field') : __('Add field') }}
                        </h3>
                        <button type="button" wire:click="cancelField" class="text-text-muted hover:text-text">
                            <i class="ph ph-x"></i>
                        </button>
                    </div>

                    <form wire:submit.prevent="saveField" class="space-y-5 px-5 py-5">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Type') }}</label>
                                <x-admin.select wire:model.live="field.type"
                                        class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @foreach ($fieldTypes as $type)
                                        <option value="{{ $type }}">{{ $type }}</option>
                                    @endforeach
                                </x-admin.select>
                                @error('field.type') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror

                                {{-- Image aspect-ratio picker — rendered inline in the SAME grid
                                     cell as the type field so it reads as part of the type row.
                                     Uploaded photos are auto center-cropped to this ratio on
                                     submit (no member cropper UI). Mirrors the file-settings
                                     conditional block for tokens/style. --}}
                                @if ($field['type'] === 'image')
                                    <label class="mt-2 block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Aspect ratio') }}</label>
                                    <x-admin.select wire:model="field.settings_json.aspect_ratio"
                                            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="">{{ __('No cropping (keep original)') }}</option>
                                        @foreach ($aspectRatios as $ratio)
                                            <option value="{{ $ratio }}">{{ $ratio }}</option>
                                        @endforeach
                                    </x-admin.select>
                                    <p class="text-xs text-text-muted">{{ __('Uploaded photos are auto-cropped (centered) to this ratio.') }}</p>
                                    @error('field.settings_json.aspect_ratio') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                @endif
                            </div>
                            <label class="flex items-end gap-2 pb-1 cursor-pointer">
                                <input type="checkbox" wire:model="field.is_required"
                                       class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                                <span class="text-sm text-text">{{ __('Required') }}</span>
                            </label>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Label') }} (EN) <span class="text-status-danger">*</span></label>
                                <input type="text" wire:model="field.label_en"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('field.label_en') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                            </div>
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Label') }} (NE)</label>
                                <input type="text" wire:model="field.label_ne"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            @if ($koActive)
                                <div class="space-y-1">
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Label') }} (KO)</label>
                                    <input type="text" wire:model="field.label_ko"
                                           class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error('field.label_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Placeholder') }} (EN)</label>
                                <input type="text" wire:model="field.placeholder_en"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Help text') }} (EN)</label>
                                <input type="text" wire:model="field.help_en"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                        </div>

                        {{-- Options repeater for choice types --}}
                        @if (in_array($field['type'], $choiceTypes, true))
                            <div class="border border-border bg-surface-alt/40 p-4 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <h4 class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Options') }}</h4>
                                    <button type="button" wire:click="addOption"
                                            class="inline-flex items-center gap-1.5 border border-border bg-white px-2.5 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                                        <i class="ph ph-plus"></i>
                                        {{ __('Add option') }}
                                    </button>
                                </div>
                                @error('field.options_json')
                                    <div class="border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-xs text-status-danger">{{ $message }}</div>
                                @enderror
                                @forelse ($field['options_json'] as $i => $opt)
                                    <div wire:key="opt-{{ $i }}" class="grid gap-2 md:grid-cols-[1fr_1fr_1fr_auto] items-start">
                                        <input type="text" wire:model="field.options_json.{{ $i }}.value"
                                               placeholder="{{ __('value') }}"
                                               class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <input type="text" wire:model="field.options_json.{{ $i }}.label_en"
                                               placeholder="{{ __('label EN') }}"
                                               class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <input type="text" wire:model="field.options_json.{{ $i }}.label_ne"
                                               placeholder="{{ __('label NE') }}"
                                               class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <button type="button" wire:click="removeOption({{ $i }})"
                                                class="inline-flex h-[34px] items-center justify-center border border-border bg-white px-2 text-status-danger hover:border-status-danger hover:bg-status-danger/10">
                                            <i class="ph ph-trash"></i>
                                        </button>
                                    </div>
                                @empty
                                    <p class="text-xs italic text-text-muted">{{ __('Add at least one option.') }}</p>
                                @endforelse
                            </div>
                        @endif

                        {{-- File settings --}}
                        @if ($field['type'] === 'file')
                            <div class="grid gap-4 md:grid-cols-3 border border-border bg-surface-alt/40 p-4">
                                <div class="space-y-1">
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Accept (mimes)') }}</label>
                                    <input type="text" wire:model="field.settings_json.accept"
                                           placeholder="jpg, png, pdf"
                                           class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Max size (KB)') }}</label>
                                    <input type="number" min="1" wire:model="field.settings_json.max_kb"
                                           class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error('field.settings_json.max_kb') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                                <label class="flex items-end gap-2 pb-1 cursor-pointer">
                                    <input type="checkbox" wire:model="field.settings_json.multiple"
                                           class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                                    <span class="text-sm text-text">{{ __('Allow multiple') }}</span>
                                </label>
                            </div>
                        @endif

                        {{-- Location settings --}}
                        @if ($field['type'] === 'location')
                            <div class="border border-border bg-surface-alt/40 p-4">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Deepest level') }}</label>
                                <x-admin.select wire:model="field.settings_json.deepest_level"
                                        class="mt-1 w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
                                    @foreach ($locationLevels as $lvl)
                                        <option value="{{ $lvl }}">{{ $lvl }}</option>
                                    @endforeach
                                </x-admin.select>
                                @error('field.settings_json.deepest_level') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                            </div>
                        @endif

                        {{-- Date / calendar settings --}}
                        @if (($field['type'] ?? null) === 'date')
                            <div class="border border-border bg-surface-alt/40 p-4 space-y-2">
                                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Allowed calendars') }}</p>
                                <p class="text-xs text-text-muted">{{ __('Leave unchecked to allow both AD and BS.') }}</p>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="field.settings_json.allowed_calendars"
                                           value="ad"
                                           class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                                    <span class="text-sm text-text">{{ __('AD (Gregorian)') }}</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="field.settings_json.allowed_calendars"
                                           value="bs"
                                           class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                                    <span class="text-sm text-text">{{ __('BS (Bikram Sambat)') }}</span>
                                </label>
                                @error('field.settings_json.allowed_calendars')
                                    <span class="text-xs text-status-danger">{{ $message }}</span>
                                @enderror
                                @error('field.settings_json.allowed_calendars.*')
                                    <span class="text-xs text-status-danger">{{ $message }}</span>
                                @enderror
                            </div>
                        @endif

                        {{-- Generic validation toggles (min/max/regex) --}}
                        <div class="grid gap-4 md:grid-cols-3">
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Min') }}</label>
                                <input type="text" wire:model="field.validation_json.min"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Max') }}</label>
                                <input type="text" wire:model="field.validation_json.max"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Regex') }}</label>
                                <input type="text" wire:model="field.validation_json.regex"
                                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                        </div>

                        {{-- ── Conditional visibility (single condition per field) ──
                             Show this field only when ANOTHER field is satisfied.
                             Source = another field's key (never itself); empty =
                             always show. The value input is a dropdown of the
                             source's option values when the source is a choice
                             type, else a free-text input. --}}
                        @php
                            // Other fields = everything except the one being edited.
                            // We compare by id so a re-typed/renamed field is matched
                            // correctly; the option value is the stable field key.
                            $conditionSources = $fields->reject(fn ($cf) => $editingFieldId && $cf->id === $editingFieldId)->values();
                            $conditionSourceKey = $field['conditional_json']['source_key'] ?? '';
                            $conditionSource = $conditionSources->firstWhere('key', $conditionSourceKey);
                            $sourceIsChoice = $conditionSource && in_array($conditionSource->type, $choiceTypes, true);
                            $conditionOperator = $field['conditional_json']['operator'] ?? 'filled';
                        @endphp
                        <div class="border border-border bg-surface-alt/40 p-4 space-y-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Conditional visibility') }}</h4>
                            <p class="text-xs text-text-muted">{{ __('Show this field only when another field is satisfied. Leave blank to always show.') }}</p>

                            <div class="grid gap-4 md:grid-cols-3">
                                <div class="space-y-1">
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Show this field only when') }}</label>
                                    <x-admin.select wire:model.live="field.conditional_json.source_key"
                                            class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="">{{ __('Always show') }}</option>
                                        @foreach ($conditionSources as $cf)
                                            <option value="{{ $cf->key }}">{{ $cf->label_en }} ({{ $cf->key }})</option>
                                        @endforeach
                                    </x-admin.select>
                                    @error('field.conditional_json.source_key') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>

                                @if (filled($conditionSourceKey))
                                    <div class="space-y-1">
                                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Condition') }}</label>
                                        <x-admin.select wire:model.live="field.conditional_json.operator"
                                                class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                            <option value="filled">{{ __('is filled') }}</option>
                                            <option value="equals">{{ __('equals') }}</option>
                                        </x-admin.select>
                                        @error('field.conditional_json.operator') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                    </div>

                                    @if ($conditionOperator === 'equals')
                                        <div class="space-y-1">
                                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Value') }}</label>
                                            @if ($sourceIsChoice)
                                                <x-admin.select wire:model="field.conditional_json.value"
                                                        class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                                    <option value="">{{ __('Select…') }}</option>
                                                    @foreach ($conditionSource->options_json ?? [] as $opt)
                                                        <option value="{{ $opt['value'] ?? '' }}">{{ $opt['label_en'] ?? ($opt['value'] ?? '') }}</option>
                                                    @endforeach
                                                </x-admin.select>
                                            @else
                                                <input type="text" wire:model="field.conditional_json.value"
                                                       class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                            @endif
                                            @error('field.conditional_json.value') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>

                        <div class="flex gap-2 border-t border-border pt-4">
                            <button type="submit"
                                    class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <i class="ph ph-check"></i>
                                {{ __('Save field') }}
                            </button>
                            <button type="button" wire:click="cancelField"
                                    class="inline-flex items-center border border-border px-4 py-2 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                                {{ __('Cancel') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @else
        <p class="border border-border bg-surface-alt/40 px-4 py-3 text-sm text-text-muted">
            {{ __('Save the form first to start adding fields.') }}
        </p>
    @endif

    {{-- Self-hosted Trix (static assets, no Vite) for the rich-text description
         editors above. @assets self-dedupes and injects on the first Livewire
         component update too, so the editor works whether the builder is reached
         by a full page load (/admin/forms/create) or a wire:navigate transition.
         The tenant-admin dashboard layout does not bundle Trix, so we load it here
         — this is the same pattern the superadmin Custom Pages / Legal tabs use. --}}
    @assets
        <link rel="stylesheet" href="{{ asset('vendor/trix/trix.css') }}">
        <script src="{{ asset('vendor/trix/trix.umd.min.js') }}"></script>
    @endassets

    {{-- Light-theme polish: the shared Trix component ships dark-surface classes
         (built for the superadmin panel). On the tenant-admin white surface, keep
         the editor body/toolbar light and on-brand. Loaded inline (this scoped
         block has no animations, so the @push('head')-dropped caveat does not
         apply — a static <style> in the component body renders fine). --}}
    <style>
        .form-light-trix-scope trix-editor {
            min-height: 8rem;
            background-color: var(--color-surface, #fff);
            color: var(--color-text, #111827);
            border: 1px solid var(--color-border, #e5e7eb);
            border-top: 0;
            padding: 0.75rem;
            font-size: 0.875rem;
        }
        .form-light-trix-scope trix-toolbar {
            border: 1px solid var(--color-border, #e5e7eb);
            background-color: var(--color-surface-alt, #f9fafb);
        }
        .form-light-trix-scope trix-editor:focus {
            outline: none;
            border-color: var(--color-brand-primary, #2563eb);
        }
    </style>

    {{-- Drag-and-drop reorder for the field list. Mirrors FieldsConfig: HTML5
         drag + touch long-press, bound in @script so it re-binds across morphs.
         The reorder() Livewire method is the server-side persistence. --}}
    @script
    <script>
        const bindFormFieldDnd = () => {
            const list = document.getElementById('form-field-rows');
            if (!list || list.dataset.dndBound === '1') return;
            list.dataset.dndBound = '1';

            let draggedEl = null;
            let longPressTimer = null;

            const clearOutlines = () => list
                .querySelectorAll('[data-form-field-id]')
                .forEach(el => el.classList.remove('outline', 'outline-2', 'outline-brand-primary'));

            list.addEventListener('dragstart', (e) => {
                const row = e.target.closest('[data-form-field-id]');
                if (!row) return;
                draggedEl = row;
                row.style.opacity = '0.5';
                e.dataTransfer.effectAllowed = 'move';
            });

            list.addEventListener('dragend', () => {
                if (draggedEl) draggedEl.style.opacity = '';
                draggedEl = null;
                clearOutlines();
            });

            list.addEventListener('dragover', (e) => {
                e.preventDefault();
                const target = e.target.closest('[data-form-field-id]');
                if (!target || target === draggedEl) return;
                clearOutlines();
                target.classList.add('outline', 'outline-2', 'outline-brand-primary');
            });

            list.addEventListener('drop', (e) => {
                e.preventDefault();
                const target = e.target.closest('[data-form-field-id]');
                if (!target || !draggedEl || target === draggedEl) return;

                const rows = [...list.querySelectorAll('[data-form-field-id]')];
                const draggedIdx = rows.indexOf(draggedEl);
                const targetIdx = rows.indexOf(target);
                if (draggedIdx === -1 || targetIdx === -1) return;

                if (targetIdx > draggedIdx) {
                    target.after(draggedEl);
                } else {
                    target.before(draggedEl);
                }

                const orderedIds = [...list.querySelectorAll('[data-form-field-id]')]
                    .map(el => parseInt(el.dataset.formFieldId, 10));
                $wire.call('reorder', orderedIds);
            });

            list.addEventListener('touchstart', (e) => {
                const row = e.target.closest('[data-form-field-id]');
                if (!row) return;
                longPressTimer = setTimeout(() => {
                    row.style.opacity = '0.5';
                    draggedEl = row;
                }, 500);
            }, { passive: true });

            list.addEventListener('touchend', () => {
                clearTimeout(longPressTimer);
                if (draggedEl) draggedEl.style.opacity = '';
                draggedEl = null;
            }, { passive: true });

            list.addEventListener('touchmove', () => clearTimeout(longPressTimer), { passive: true });
        };

        bindFormFieldDnd();
        Livewire.hook('morph.updated', () => bindFormFieldDnd());
    </script>
    @endscript
</div>
