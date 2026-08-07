<div class="space-y-4">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif

    <div>
        <h2 class="text-lg font-semibold text-text">{{ __('ncda_business_directory.admin.fields_title') }}</h2>
        <p class="text-sm text-text-muted">{{ __('ncda_business_directory.admin.fields_subtitle') }}</p>
    </div>

    <div class="border border-border bg-white shadow-sm">
        {{-- Sub-tab nav --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <button type="button" wire:click="setSubTab('list')"
                        class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 transition
                            {{ $subTab === 'list' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:text-text' }}">
                    {{ __('ncda_business_directory.admin.fields_subtab_list') }}
                </button>
                <button type="button" wire:click="setSubTab('form')"
                        class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 transition
                            {{ $subTab === 'form' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:text-text' }}">
                    {{ $editingId ? __('ncda_business_directory.admin.fields_subtab_edit') : __('ncda_business_directory.admin.fields_subtab_form') }}
                </button>
            </div>

            @if ($subTab === 'list')
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="resetToDefaults"
                            data-testid="reset-defaults-button"
                            onclick="return confirm('{{ __('ncda_business_directory.admin.reset_defaults_confirm') }}')"
                            class="inline-flex items-center gap-1.5 border border-border px-2.5 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                        <i class="ph ph-arrow-counter-clockwise"></i>
                        {{ __('ncda_business_directory.admin.reset_defaults') }}
                    </button>
                    <button type="button" wire:click="startNew"
                            class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <x-icon name="plus" class="h-4 w-4" />
                        {{ __('ncda_business_directory.admin.add_field') }}
                    </button>
                </div>
            @endif
        </div>

        <div class="border-t border-border"></div>

        @if ($subTab === 'list')
            {{-- ── LIST TAB ────────────────────────────────────────────── --}}
            <p class="px-4 pt-3 text-xs text-text-muted">{{ __('ncda_business_directory.admin.field_order_hint') }}</p>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="w-10 px-2 py-3"></th>
                            <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.field_key') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.field_label') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.field_type') }}</th>
                            <th class="px-4 py-3 text-center">{{ __('ncda_business_directory.admin.field_required') }}</th>
                            <th class="px-4 py-3 text-center">{{ __('ncda_business_directory.admin.field_public') }}</th>
                            <th class="px-4 py-3 text-center">{{ __('ncda_business_directory.admin.field_order') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border" id="ncda-business-field-rows">
                        @forelse ($fields as $f)
                            <tr class="hover:bg-surface-alt/50"
                                wire:key="ncda-business-field-{{ $f->id }}"
                                data-ncda-business-field-id="{{ $f->id }}"
                                draggable="true">
                                <td class="w-10 px-2 py-3 align-top text-center">
                                    <span class="inline-flex h-6 w-6 cursor-grab items-center justify-center text-text-muted active:cursor-grabbing"
                                          title="{{ __('ncda_business_directory.admin.field_drag_handle') }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                            <path d="M7 4a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm6-10a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm0 5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z"/>
                                        </svg>
                                    </span>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <code class="bg-surface-alt px-1.5 py-0.5 text-xs text-text">{{ $f->key }}</code>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <div class="font-medium text-text">{{ $f->label_en }}</div>
                                    <div class="text-xs text-text-muted">{{ $f->label_ne }}</div>
                                </td>
                                <td class="px-4 py-3 align-top text-text-muted">
                                    {{ __('ncda_business_directory.admin.field_type_'.$f->type) }}
                                </td>
                                <td class="px-4 py-3 align-top text-center">
                                    @if ($f->is_required)
                                        <i class="ph ph-check text-status-success"></i>
                                    @else
                                        <span class="text-text-muted">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top text-center">
                                    @if ($f->is_public)
                                        <i class="ph ph-check text-status-success"></i>
                                    @else
                                        <span class="text-text-muted">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top text-center">
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button" wire:click="moveUp({{ $f->id }})"
                                                class="p-1 text-text-muted hover:text-text"
                                                title="{{ __('ncda_business_directory.admin.field_move_up') }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                        <button type="button" wire:click="moveDown({{ $f->id }})"
                                                class="p-1 text-text-muted hover:text-text"
                                                title="{{ __('ncda_business_directory.admin.field_move_down') }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                                                <path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                                <td class="px-4 py-3 align-top text-right">
                                    <button wire:click="edit({{ $f->id }})"
                                            class="text-brand-primary hover:underline mr-3">
                                        {{ __('ncda_business_directory.admin.edit') }}
                                    </button>
                                    <button wire:click="delete({{ $f->id }})"
                                            onclick="return confirm('{{ __('ncda_business_directory.admin.delete_field_confirm') }}')"
                                            class="text-status-danger hover:underline">
                                        {{ __('ncda_business_directory.admin.delete') }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <x-admin.empty-state icon="ph-list-checks"
                                                          title="{{ __('ncda_business_directory.admin.no_fields') }}"
                                                          description="{{ __('ncda_business_directory.admin.fields_subtitle') }}">
                                        <button type="button" wire:click="startNew"
                                                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-primary/90">
                                            <x-icon name="plus" class="h-4 w-4" />
                                            {{ __('ncda_business_directory.admin.add_field') }}
                                        </button>
                                    </x-admin.empty-state>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        @else
            {{-- ── FORM TAB (create / edit) ────────────────────────────── --}}
            <form wire:submit.prevent="save" class="space-y-5 px-5 py-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('ncda_business_directory.admin.field_key') }}
                            <span class="font-normal normal-case text-text-muted/80">(snake_case)</span>
                        </label>
                        <input type="text" wire:model="form.key"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.key') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('ncda_business_directory.admin.field_type') }}
                        </label>
                        <x-admin.select wire:model.live="form.type"
                                data-testid="field-type-select"
                                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @foreach ($availableTypes as $type)
                                <option value="{{ $type }}">{{ __('ncda_business_directory.admin.field_type_'.$type) }}</option>
                            @endforeach
                        </x-admin.select>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('ncda_business_directory.admin.field_label') }} (EN)
                        </label>
                        <input type="text" wire:model="form.label_en"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.label_en') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('ncda_business_directory.admin.field_label') }} (NE)
                        </label>
                        <input type="text" wire:model="form.label_ne"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('form.label_ne') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                        <div class="space-y-1">
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                                {{ __('ncda_business_directory.admin.field_label') }} (KO)
                            </label>
                            <input type="text" wire:model="form.label_ko"
                                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('form.label_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    @endif
                </div>

                {{-- Options builder — only when type=select --}}
                @if ($form['type'] === 'select')
                    <div class="border border-border bg-surface-alt/40 p-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                                    {{ __('ncda_business_directory.admin.field_options_label') }}
                                </h3>
                                <p class="text-xs text-text-muted">{{ __('ncda_business_directory.admin.field_options_help') }}</p>
                            </div>
                            <button type="button" wire:click="addOption"
                                    class="inline-flex items-center gap-1.5 border border-border bg-white px-2.5 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                                <x-icon name="plus" class="h-3.5 w-3.5" />
                                {{ __('ncda_business_directory.admin.field_option_add') }}
                            </button>
                        </div>

                        @error('form.options_json')
                            <div class="border-l-4 border-status-danger bg-status-danger/10 px-3 py-2 text-xs text-status-danger">
                                {{ $message }}
                            </div>
                        @enderror

                        @if (empty($form['options_json']))
                            <p class="text-xs italic text-text-muted">
                                {{ __('ncda_business_directory.admin.no_fields') }}
                            </p>
                        @else
                            <div class="space-y-2">
                                @foreach ($form['options_json'] as $i => $opt)
                                    <div wire:key="opt-{{ $i }}"
                                         class="grid gap-2 md:grid-cols-[1fr_1fr_1fr_auto] items-start">
                                        <div>
                                            <input type="text" wire:model="form.options_json.{{ $i }}.value"
                                                   placeholder="{{ __('ncda_business_directory.admin.field_option_value') }}"
                                                   class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                            @error('form.options_json.'.$i.'.value')
                                                <span class="text-xs text-status-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div>
                                            <input type="text" wire:model="form.options_json.{{ $i }}.label_en"
                                                   placeholder="{{ __('ncda_business_directory.admin.field_option_label_en') }}"
                                                   class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                            @error('form.options_json.'.$i.'.label_en')
                                                <span class="text-xs text-status-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div>
                                            <input type="text" wire:model="form.options_json.{{ $i }}.label_ne"
                                                   placeholder="{{ __('ncda_business_directory.admin.field_option_label_ne') }}"
                                                   class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                            @error('form.options_json.'.$i.'.label_ne')
                                                <span class="text-xs text-status-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <button type="button" wire:click="removeOption({{ $i }})"
                                                title="{{ __('ncda_business_directory.admin.field_option_remove') }}"
                                                class="inline-flex h-[34px] items-center justify-center border border-border bg-white px-2 text-status-danger hover:border-status-danger hover:bg-status-danger/10">
                                            <i class="ph ph-trash"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Display order is no longer a manual numeric input: new fields
                     append to the end, and ordering is managed with the up/down
                     arrows + drag-and-drop on the list tab. --}}
                <div class="grid gap-4 md:grid-cols-2 items-end">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="form.is_required"
                               class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                        <span class="text-sm text-text">{{ __('ncda_business_directory.admin.field_required') }}</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="form.is_public"
                               class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                        <span class="text-sm text-text">{{ __('ncda_business_directory.admin.field_public') }}</span>
                    </label>
                </div>

                <div class="flex gap-2 border-t border-border pt-4">
                    <button type="submit"
                            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <i class="ph ph-check"></i>
                        {{ __('ncda_business_directory.admin.save') }}
                    </button>
                    <button type="button" wire:click="cancel"
                            class="inline-flex items-center border border-border px-4 py-2 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                        {{ __('ncda_business_directory.admin.cancel') }}
                    </button>
                </div>
            </form>
        @endif
    </div>

    {{-- Drag-and-drop reorder for the field list. Mirrors the Board MemberTable
         pattern (vanilla HTML5 drag + touch long-press), but lives in @script so
         it re-binds reliably across this nested component's Livewire morphs.
         The up/down arrows above are the no-JS / accessible fallback — they call
         moveUp/moveDown directly via wire:click and work without this script. --}}
    @script
    <script>
        const bindFieldDnd = () => {
            const list = document.getElementById('ncda-business-field-rows');
            if (!list || list.dataset.dndBound === '1') return;
            list.dataset.dndBound = '1';

            let draggedEl = null;
            let longPressTimer = null;

            const clearOutlines = () => list
                .querySelectorAll('[data-ncda-business-field-id]')
                .forEach(el => el.classList.remove('outline', 'outline-2', 'outline-brand-primary'));

            list.addEventListener('dragstart', (e) => {
                const row = e.target.closest('[data-ncda-business-field-id]');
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
                const target = e.target.closest('[data-ncda-business-field-id]');
                if (!target || target === draggedEl) return;
                clearOutlines();
                target.classList.add('outline', 'outline-2', 'outline-brand-primary');
            });

            list.addEventListener('drop', (e) => {
                e.preventDefault();
                const target = e.target.closest('[data-ncda-business-field-id]');
                if (!target || !draggedEl || target === draggedEl) return;

                // Reorder in the DOM, then send the full id order to the server.
                const rows = [...list.querySelectorAll('[data-ncda-business-field-id]')];
                const draggedIdx = rows.indexOf(draggedEl);
                const targetIdx = rows.indexOf(target);
                if (draggedIdx === -1 || targetIdx === -1) return;

                if (targetIdx > draggedIdx) {
                    target.after(draggedEl);
                } else {
                    target.before(draggedEl);
                }

                const orderedIds = [...list.querySelectorAll('[data-ncda-business-field-id]')]
                    .map(el => parseInt(el.dataset.ncdaBusinessFieldId, 10));
                $wire.call('reorder', orderedIds);
            });

            // Touch support (long-press to start dragging).
            list.addEventListener('touchstart', (e) => {
                const row = e.target.closest('[data-ncda-business-field-id]');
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

        bindFieldDnd();
        // Re-bind after Livewire morphs replace the list tbody.
        Livewire.hook('morph.updated', () => bindFieldDnd());
    </script>
    @endscript
</div>
