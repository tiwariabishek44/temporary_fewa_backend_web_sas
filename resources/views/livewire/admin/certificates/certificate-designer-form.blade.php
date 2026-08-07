<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$templateId ? ($templateForm['name'] ?: __('certificates.designer.page_title_edit_fallback')) : __('certificates.designer.page_title_create')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden md:flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.certificates.index', ['tab' => 'design']) }}"
                class="inline-flex items-center gap-1 text-sm font-semibold text-brand-primary hover:underline">
                <i class="ph ph-arrow-left"></i>
                {{ __('certificates.designer.actions.back_to_list') }}
            </a>
            <span class="text-text-muted">/</span>
            <h1 class="text-lg font-semibold text-text">
                {{ $templateId ? ($templateForm['name'] ?: __('certificates.designer.page_title_edit_fallback')) : __('certificates.designer.page_title_create') }}
            </h1>
        </div>
    </div>

    {{-- Form + Preview --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <form wire:submit.prevent="saveTemplate" class="space-y-6">
                <div class="border border-border bg-white p-6 shadow-sm space-y-4">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.name') }} <span class="text-status-danger">*</span>
                            </label>
                            <input type="text" wire:model.live="templateForm.name"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('templateForm.name')
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.slug') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.slug"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('templateForm.slug')
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-4">
                        <label class="inline-flex items-center gap-2 text-sm font-medium text-text">
                            <input type="checkbox" wire:model.live="templateForm.is_default"
                                class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary">
                            {{ __('certificates.designer.fields.set_default') }}
                        </label>
                        <div class="flex items-center gap-2 text-sm text-text-muted">
                            <span>{{ __('certificates.designer.fields.dimensions') }}</span>
                            <span class="border border-border px-2 py-1 font-mono text-xs">
                                {{ $templateForm['width'] ?? 1600 }} &times; {{ $templateForm['height'] ?? 1200 }} px
                            </span>
                        </div>
                    </div>
                </div>

                <div class="border border-border bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-lg font-semibold text-text">{{ __('certificates.designer.sections.header') }}</h2>
                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.header_left_title') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.header.zones.left.title_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.header_center_heading_ne') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.header.zones.center.heading_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.header_center_heading_en') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.header.zones.center.heading_en"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.header_center_tagline_ne') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.header.zones.center.tagline_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.header_left_subtitle') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.header.zones.left.subtitle_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                    </div>
                    <div class="grid gap-4 md:grid-cols-3">
                        <x-image-cropper
                            name="logoUpload"
                            :label="__('certificates.designer.fields.logo_upload')"
                        />
                        <x-image-cropper
                            name="sealUpload"
                            :label="__('certificates.designer.fields.seal_upload')"
                        />
                        <x-image-cropper
                            name="backgroundUpload"
                            :label="__('certificates.designer.fields.background_upload')"
                        />
                    </div>
                </div>

                <div class="border border-border bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-lg font-semibold text-text">{{ __('certificates.designer.sections.title') }}</h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2 md:col-span-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.title_ne') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.title.text_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.title_font') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.title.font_family"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                    {{ __('certificates.designer.fields.title_size') }}
                                </label>
                                <input type="number" min="24" max="160" wire:model.live="templateForm.title.size"
                                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                            <div class="space-y-2">
                                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                    {{ __('certificates.designer.fields.title_weight') }}
                                </label>
                                <input type="number" min="100" max="900" step="100"
                                    wire:model.live="templateForm.title.weight"
                                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </div>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('certificates.designer.fields.title_gradient') }}
                        </label>
                        <div class="flex flex-wrap gap-3">
                            @foreach ($templateForm['title']['gradient'] as $index => $color)
                                <div class="flex items-center gap-2">
                                    <input type="color"
                                        wire:model.live="templateForm.title.gradient.{{ $index }}"
                                        class="h-10 w-16 border border-border">
                                    <input type="text"
                                        wire:model.live="templateForm.title.gradient.{{ $index }}"
                                        class="w-24 border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                            @endforeach
                        </div>
                        @error('templateForm.title.gradient.*')
                            <p class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="border border-border bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-lg font-semibold text-text">{{ __('certificates.designer.sections.body') }}</h2>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="space-y-2 md:col-span-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.statement_ne') }}
                            </label>
                            <textarea rows="3" wire:model.live="templateForm.body.statement_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        </div>
                        <div class="space-y-2 md:col-span-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.statement_en') }}
                            </label>
                            <textarea rows="3" wire:model.live="templateForm.body.statement_en"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.line_style') }}
                            </label>
                            <x-admin.select wire:model.live="templateForm.body.line_style"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <option value="dotted">{{ __('certificates.designer.options.line_dotted') }}</option>
                                <option value="solid">{{ __('certificates.designer.options.line_solid') }}</option>
                            </x-admin.select>
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.background_color') }}
                            </label>
                            <input type="color" wire:model.live="templateForm.options.background_color"
                                class="h-10 w-full border border-border">
                            @error('templateForm.options.background_color')
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="border border-border bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-lg font-semibold text-text">{{ __('certificates.designer.sections.footer') }}</h2>
                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.signature_left') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.footer.signatures.left.label_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.signature_center') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.footer.signatures.center.label_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.signature_right') }}
                            </label>
                            <input type="text" wire:model.live="templateForm.footer.signatures.right.label_ne"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        <div class="space-y-2 md:col-span-3">
                            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('certificates.designer.fields.divider_color') }}
                            </label>
                            <input type="color" wire:model.live="templateForm.footer.divider_color"
                                class="h-10 w-full border border-border">
                            @error('templateForm.footer.divider_color')
                                <p class="text-xs text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <x-image-cropper
                            name="chiefSignatureUpload"
                            :label="__('certificates.designer.fields.chief_signature_upload')"
                        />
                        <x-image-cropper
                            name="presidentSignatureUpload"
                            :label="__('certificates.designer.fields.president_signature_upload')"
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                        {{ __('certificates.designer.actions.save_template') }}
                    </button>
                </div>
            </form>

            <form wire:submit.prevent="saveFields" class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-text">{{ __('certificates.designer.sections.fields') }}</h2>
                    <button type="button" wire:click="addField" class="btn-secondary">
                        {{ __('certificates.designer.actions.add_field') }}
                    </button>
                </div>
                <div class="space-y-4">
                    @forelse ($fieldForm as $index => $field)
                        <div class="border border-border bg-white p-4 shadow-sm space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-text">{{ $field['label_ne'] ?: $field['key'] }}</p>
                                    <p class="text-xs text-text-muted">Key: {{ $field['key'] }}</p>
                                </div>
                                <button type="button" wire:confirm="Are you sure you want to remove this field?" wire:click="removeField({{ $index }})"
                                    class="text-xs font-medium text-danger hover:underline">
                                    {{ __('certificates.designer.actions.remove_field') }}
                                </button>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ __('certificates.designer.fields.label_ne') }}
                                    </label>
                                    <input type="text" wire:model.live="fieldForm.{{ $index }}.label_ne"
                                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("fieldForm.{$index}.label_ne") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ __('certificates.designer.fields.label_en') }}
                                    </label>
                                    <input type="text" wire:model.live="fieldForm.{{ $index }}.label_en"
                                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("fieldForm.{$index}.label_en") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ __('certificates.designer.fields.placeholder_ne') }}
                                    </label>
                                    <input type="text" wire:model.live="fieldForm.{{ $index }}.placeholder_ne"
                                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("fieldForm.{$index}.placeholder_ne") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ __('certificates.designer.fields.placeholder_en') }}
                                    </label>
                                    <input type="text" wire:model.live="fieldForm.{{ $index }}.placeholder_en"
                                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("fieldForm.{$index}.placeholder_en") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-3">
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ __('certificates.designer.fields.type') }}
                                    </label>
                                    <x-admin.select wire:model.live="fieldForm.{{ $index }}.type"
                                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="text_line">{{ __('certificates.designer.options.field_text_line') }}</option>
                                        <option value="paragraph">{{ __('certificates.designer.options.field_paragraph') }}</option>
                                        <option value="date">{{ __('certificates.designer.options.field_date') }}</option>
                                    </x-admin.select>
                                    @error("fieldForm.{$index}.type") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ __('certificates.designer.fields.order_index') }}
                                    </label>
                                    <input type="number" wire:model.live="fieldForm.{{ $index }}.order_index"
                                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("fieldForm.{$index}.order_index") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                </div>
                                <div class="flex items-center gap-2 pt-6">
                                    <input type="checkbox" wire:model.live="fieldForm.{{ $index }}.is_required"
                                        class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary">
                                    <span class="text-sm text-text">{{ __('certificates.designer.fields.is_required') }}</span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="border border-dashed border-border bg-surface-2 px-4 py-6 text-center text-sm text-text-muted">
                            {{ __('certificates.designer.messages.no_fields') }}
                        </p>
                    @endforelse
                </div>
                <div class="flex items-center justify-between gap-4 border-t border-border pt-4">
                    <div class="text-xs text-text-muted">
                        {{ __('certificates.designer.notes.reorder_hint') }}
                    </div>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                        {{ __('certificates.designer.actions.save_fields') }}
                    </button>
                </div>
            </form>
        </div>

        <aside class="space-y-4">
            <div class="border border-border bg-white p-6 shadow-sm">
                <h3 class="text-lg font-semibold text-text">
                    {{ __('certificates.designer.sections.preview') }}
                </h3>
                <p class="text-xs text-text-muted">
                    {{ __('certificates.designer.notes.preview_ratio') }}
                </p>
                <div class="relative mt-4 overflow-hidden border border-border" style="aspect-ratio: 4 / 3; background-color: {{ \Illuminate\Support\Arr::get($templateForm, 'options.background_color', '#FFFFFF') }};">
                    @if ($assetPreview['background'])
                        <img src="{{ $assetPreview['background'] }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-70">
                    @endif
                    <div class="relative flex h-full flex-col justify-between bg-gradient-to-b from-white/80 to-white/10 px-6 py-6">
                        <div class="relative flex items-start justify-between">
                            <div class="w-1/3 text-left text-xs text-text">
                                @if (\Illuminate\Support\Arr::get($templateForm, 'header.zones.left.title_ne'))
                                    <p class="font-semibold text-brand-primary">
                                        {{ \Illuminate\Support\Arr::get($templateForm, 'header.zones.left.title_ne') }}
                                    </p>
                                @endif
                                @if (\Illuminate\Support\Arr::get($templateForm, 'header.zones.left.subtitle_ne'))
                                    <p class="text-[10px] text-text-muted">
                                        {{ \Illuminate\Support\Arr::get($templateForm, 'header.zones.left.subtitle_ne') }}
                                    </p>
                                @endif
                            </div>
                            <div class="flex flex-1 flex-col items-center space-y-1 text-center">
                                <p class="text-sm font-semibold text-danger">
                                    {{ \Illuminate\Support\Arr::get($templateForm, 'header.zones.center.heading_ne') }}
                                </p>
                                <p class="text-xs uppercase tracking-wide text-text-muted">
                                    {{ \Illuminate\Support\Arr::get($templateForm, 'header.zones.center.heading_en') }}
                                </p>
                                <p class="text-[10px] text-text-muted">
                                    {{ \Illuminate\Support\Arr::get($templateForm, 'header.zones.center.tagline_ne') }}
                                </p>
                            </div>
                            <div class="w-1/3 text-right">
                                @if ($assetPreview['logo'])
                                    <img src="{{ $assetPreview['logo'] }}" alt="" class="ml-auto h-14 w-24 object-contain">
                                @endif
                            </div>
                        </div>
                        <div class="space-y-2 text-center">
                            <p class="font-display text-xl font-semibold text-brand-primary">
                                {{ \Illuminate\Support\Arr::get($templateForm, 'title.text_ne') }}
                            </p>
                            <div class="space-y-1 text-left text-xs text-text">
                                @foreach ($fieldForm as $field)
                                    <p>
                                        <span class="font-semibold">{{ $field['label_ne'] }}</span>
                                        <span class="text-text-muted">: {{ $field['placeholder_ne'] }}</span>
                                    </p>
                                @endforeach
                            </div>
                            <div class="mt-2 text-[11px] text-text-muted">
                                {{ \Illuminate\Support\Arr::get($templateForm, 'body.statement_ne') }}
                            </div>
                        </div>
                        <div class="space-y-2 text-center">
                            <hr class="border-t-2" style="border-color: {{ \Illuminate\Support\Arr::get($templateForm, 'footer.divider_color', '#C49B2A') }};">
                            <div class="grid grid-cols-3 text-[10px] font-semibold uppercase tracking-wide text-text">
                                <p>{{ \Illuminate\Support\Arr::get($templateForm, 'footer.signatures.left.label_ne') }}</p>
                                <p>{{ \Illuminate\Support\Arr::get($templateForm, 'footer.signatures.center.label_ne') }}</p>
                                <p>{{ \Illuminate\Support\Arr::get($templateForm, 'footer.signatures.right.label_ne') }}</p>
                            </div>
                            <div class="mt-3 grid grid-cols-3 items-center text-center">
                                <div>
                                    @if ($assetPreview['chief_signature'])
                                        <img src="{{ $assetPreview['chief_signature'] }}" alt="" class="mx-auto h-12 object-contain">
                                    @endif
                                </div>
                                <div>
                                    @if ($assetPreview['seal'])
                                        <img src="{{ $assetPreview['seal'] }}" alt="" class="mx-auto h-20 w-20 object-contain">
                                    @endif
                                </div>
                                <div>
                                    @if ($assetPreview['president_signature'])
                                        <img src="{{ $assetPreview['president_signature'] }}" alt="" class="mx-auto h-12 object-contain">
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="border border-border bg-surface-2 p-4 text-xs text-text-muted">
                {!! __('certificates.designer.notes.help_text') !!}
            </div>
        </aside>
    </div>
</div>
