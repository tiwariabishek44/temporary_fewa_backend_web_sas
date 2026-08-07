<div class="space-y-5">
    {{-- Header + add button --}}
    <div class="admin-toolbar flex items-center justify-between">
        <div>
            <h2 class="font-display text-lg font-semibold text-text">{{ __('associates.associates.heading') }}</h2>
            <p class="text-sm text-text-muted">{{ __('associates.associates.subheading') }}</p>
        </div>
        @unless ($showForm)
            <button type="button" wire:click="add" @disabled($types->isEmpty())
                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-50">
                {{ __('associates.actions.add') }}
            </button>
        @endunless
    </div>

    {{-- No types yet — associates require a type --}}
    @if ($types->isEmpty() && ! $showForm)
        <div class="border border-border bg-surface/40 px-4 py-3 text-sm text-text-muted">
            {{ __('associates.types.none_available') }}
        </div>
    @endif

    {{-- Inline add/edit form --}}
    @if ($showForm)
        <form wire:submit.prevent="save" class="border border-border bg-surface/40 p-5 space-y-4">
            <h3 class="text-sm font-semibold text-text">
                {{ $editingId ? __('associates.associates.edit_heading') : __('associates.associates.add_heading') }}
            </h3>

            <div class="flex flex-col gap-4 md:flex-row md:items-start">
                {{-- Logo upload + preview --}}
                <div class="flex shrink-0 flex-col items-center gap-2">
                    <div class="flex h-24 w-24 items-center justify-center overflow-hidden border border-dashed border-border bg-white p-1">
                        @if ($logoUpload)
                            <img src="{{ $logoUpload->temporaryUrl() }}" alt="" class="h-full w-full object-contain">
                        @elseif (! empty($form['logo_path']))
                            <img src="{{ $this->resolveMediaUrl($form['logo_path']) }}" alt="" class="h-full w-full object-contain">
                        @else
                            <i class="ph ph-image text-2xl text-text-muted"></i>
                        @endif
                    </div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.logo') }}</label>
                    <input type="file" wire:model="logoUpload" accept="image/jpeg,image/png,image/webp"
                        class="block w-44 text-xs text-text-muted file:mr-2 file:border file:border-border file:bg-white file:px-2 file:py-1 file:text-xs file:font-semibold file:text-text">
                    <p class="text-[11px] text-text-muted">{{ __('associates.fields.logo_hint') }}</p>
                    <div wire:loading wire:target="logoUpload" class="text-[11px] text-text-muted">…</div>
                    @error('logoUpload') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                {{-- Fields --}}
                <div class="flex-1 space-y-4">
                    <div>
                        <label for="assoc-type" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.type') }}</label>
                        <x-admin.select id="assoc-type" wire:model.defer="form.associate_type_id"
                            class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @foreach ($types as $type)
                                <option value="{{ $type->id }}">{{ $type->name_en }}</option>
                            @endforeach
                        </x-admin.select>
                        @error('form.associate_type_id') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="assoc-name-en" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.name_en') }}</label>
                            <input id="assoc-name-en" type="text" maxlength="160" wire:model.defer="form.name_en"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.name_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="assoc-name-ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.name_ne') }}</label>
                            <input id="assoc-name-ne" type="text" maxlength="160" wire:model.defer="form.name_ne"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                        @if ($koActive)
                            <div>
                                <label for="assoc-name-ko" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.name_ko') }}</label>
                                <input id="assoc-name-ko" type="text" maxlength="160" wire:model.defer="form.name_ko"
                                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('form.name_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <div class="md:col-span-2">
                            <label for="assoc-link" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.link_url') }}</label>
                            <input id="assoc-link" type="url" maxlength="500" wire:model.defer="form.link_url" placeholder="https://example.com"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.link_url') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="assoc-order" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('associates.fields.order_index') }}</label>
                            <input id="assoc-order" type="number" min="0" max="65535" wire:model.defer="form.order_index"
                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-sm font-semibold text-text" for="assoc-active">
                        <input id="assoc-active" type="checkbox" wire:model.defer="form.is_active"
                            class="h-5 w-5 border border-border text-brand-primary focus:ring-brand-primary">
                        {{ __('associates.fields.is_active') }}
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" wire:click="cancel"
                    class="inline-flex items-center px-3 py-1.5 text-sm font-semibold text-text-muted transition hover:text-text">
                    {{ __('associates.actions.cancel') }}
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="save"
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('associates.actions.save') }}
                </button>
            </div>
        </form>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count associate|:count associates', $associates->count(), ['count' => $associates->count()]) }}</div>
        @if ($associates->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($associates as $mAssociate)
                    @php
                        $mVariant = $mAssociate->is_active ? 'success' : 'muted';
                        $mType = $mAssociate->associateType?->name_en;
                        $mSub = trim(($mType ? $mType : '') . ($mAssociate->link_url ? ($mType ? ' · ' : '') . $mAssociate->link_url : ''));
                    @endphp
                    <x-admin.mobile.list-row
                        wire:key="m-associate-{{ $mAssociate->id }}"
                        :title="$mAssociate->name_en ?? '—'"
                        :subtitle="$mSub ?: null"
                        :avatar-url="$this->resolveMediaUrl($mAssociate->logo_path) ?: null"
                        :chevron="false">
                        <span class="am-status am-status--{{ $mVariant }}"><span class="am-status__dot"></span>{{ $mAssociate->is_active ? __('associates.status.active') : __('associates.status.inactive') }}</span>
                        <button type="button" wire:click="edit({{ $mAssociate->id }})" class="ml-2 text-text-muted hover:text-brand-primary" aria-label="{{ __('associates.actions.edit') }}">
                            <i aria-hidden="true" class="ph ph-pencil-simple text-lg"></i>
                        </button>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @elseif (! $types->isEmpty())
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-handshake text-3xl"></i>
                    <p class="text-sm">{{ __('associates.associates.empty_title') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- List --}}
    @if ($associates->isEmpty())
        @unless ($types->isEmpty())
            <div class="hidden md:block">
                <x-admin.empty-state icon="ph-handshake" :title="__('associates.associates.empty_title')" :description="__('associates.associates.empty_body')" />
            </div>
        @endunless
    @else
        <div class="hidden md:block overflow-x-auto border border-border">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface/60 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-2.5">{{ __('associates.table.logo') }}</th>
                        <th class="px-4 py-2.5">{{ __('associates.table.name') }}</th>
                        <th class="px-4 py-2.5">{{ __('associates.table.type') }}</th>
                        <th class="px-4 py-2.5">{{ __('associates.table.status') }}</th>
                        <th class="px-4 py-2.5 text-right">{{ __('associates.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($associates as $associate)
                        <tr wire:key="associate-{{ $associate->id }}" class="bg-white">
                            <td data-label="{{ __('associates.table.logo') }}" class="px-4 py-3">
                                <div class="flex h-10 w-16 items-center justify-center overflow-hidden border border-border bg-white">
                                    <img src="{{ $this->resolveMediaUrl($associate->logo_path) }}" alt="{{ $associate->name_en ?? $associate->associateType?->name_en }}" class="h-full w-full object-contain">
                                </div>
                            </td>
                            <td data-label="{{ __('associates.table.name') }}" class="px-4 py-3">
                                <p class="font-semibold text-text">{{ $associate->name_en ?? '—' }}</p>
                                @if ($associate->link_url)
                                    <a href="{{ $associate->link_url }}" target="_blank" rel="noopener" class="text-xs text-brand-primary hover:underline">{{ $associate->link_url }}</a>
                                @endif
                            </td>
                            <td data-label="{{ __('associates.table.type') }}" class="px-4 py-3 text-text-muted">{{ $associate->associateType?->name_en }}</td>
                            <td data-label="{{ __('associates.table.status') }}" class="px-4 py-3">
                                <x-admin.status-badge :status="$associate->is_active ? 'active' : 'inactive'"
                                    :label="$associate->is_active ? __('associates.status.active') : __('associates.status.inactive')" />
                            </td>
                            <td data-actions class="px-4 py-3">
                                <div class="flex items-center justify-end gap-3">
                                    <button type="button" wire:click="edit({{ $associate->id }})"
                                        class="text-sm font-semibold text-brand-primary hover:underline">
                                        {{ __('associates.actions.edit') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $associate->id }})"
                                        wire:confirm="{{ __('associates.actions.remove') }}?"
                                        class="text-sm font-semibold text-status-danger hover:underline">
                                        {{ __('associates.actions.remove') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
