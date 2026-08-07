<div class="space-y-4">
    <div class="border border-border bg-white shadow-sm">
        <div class="flex items-center justify-between px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('accounting.categories.title') }}</h1>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['income' => $incomeCategories, 'expense' => $expenseCategories] as $listType => $list)
            <div class="border border-border bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-border bg-surface-alt px-4 py-2.5">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ $listType === 'income' ? __('accounting.categories.income') : __('accounting.categories.expense') }}
                    </h2>
                    <button type="button" wire:click="startCreate('{{ $listType }}')"
                            class="inline-flex items-center gap-1 bg-brand-primary px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-brand-primary/90">
                        <i class="ph ph-plus" aria-hidden="true"></i>
                        {{ $listType === 'income' ? __('accounting.categories.add_income') : __('accounting.categories.add_expense') }}
                    </button>
                </div>

                <ul class="divide-y divide-border">
                    @forelse ($list as $cat)
                        <li class="px-4 py-2.5">
                            <div class="flex items-center gap-2">
                                <div class="flex flex-col">
                                    <button type="button" wire:click="moveUp({{ $cat->id }})"
                                            aria-label="{{ __('accounting.categories.move_up') }}"
                                            class="text-text-muted hover:text-text">
                                        <i class="ph ph-caret-up text-xs"></i>
                                    </button>
                                    <button type="button" wire:click="moveDown({{ $cat->id }})"
                                            aria-label="{{ __('accounting.categories.move_down') }}"
                                            class="text-text-muted hover:text-text">
                                        <i class="ph ph-caret-down text-xs"></i>
                                    </button>
                                </div>

                                @if ($cat->color)
                                    <span class="inline-block h-3 w-3" style="background: {{ $cat->color }}"></span>
                                @endif

                                <div class="flex-1">
                                    <p class="text-sm font-semibold text-text">
                                        {{ $cat->name_en }}
                                        @if ($cat->is_system)
                                            <span class="ml-1 inline-block bg-surface-alt px-1.5 py-0.5 text-[10px] font-semibold uppercase text-text-muted" title="{{ __('accounting.categories.system_locked') }}">
                                                <i class="ph ph-lock-key"></i>
                                                {{ __('accounting.categories.system_badge') }}
                                            </span>
                                        @endif
                                        @unless ($cat->is_active)
                                            <span class="ml-1 inline-block bg-status-warning/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-status-warning">
                                                {{ __('accounting.categories.inactive_badge') }}
                                            </span>
                                        @endunless
                                    </p>
                                    @if ($cat->name_ne)
                                        <p class="text-xs text-text-muted">{{ $cat->name_ne }}</p>
                                    @endif
                                </div>

                                <button type="button" wire:click="toggleActive({{ $cat->id }})"
                                        aria-label="{{ __('accounting.labels.active') }}"
                                        title="{{ __('accounting.labels.active') }}"
                                        class="{{ $cat->is_active ? 'text-status-success' : 'text-text-muted' }} hover:opacity-80">
                                    <i class="ph {{ $cat->is_active ? 'ph-check-circle' : 'ph-circle' }} text-lg"></i>
                                </button>

                                <button type="button" wire:click="startEdit({{ $cat->id }})"
                                        class="text-xs font-semibold text-brand-primary hover:underline">
                                    {{ __('accounting.actions.update') }}
                                </button>

                                @unless ($cat->is_system)
                                    <button type="button"
                                            wire:click="delete({{ $cat->id }})"
                                            wire:confirm="{{ __('accounting.categories.confirm_delete') }}"
                                            class="text-xs font-semibold text-status-danger hover:underline">
                                        {{ __('accounting.actions.delete') }}
                                    </button>
                                @endunless
                            </div>

                            {{-- Children --}}
                            @if ($cat->children->isNotEmpty())
                                <ul class="ml-8 mt-2 space-y-1 border-l border-border pl-3">
                                    @foreach ($cat->children as $child)
                                        <li class="flex items-center gap-2">
                                            <div class="flex flex-col">
                                                <button type="button" wire:click="moveUp({{ $child->id }})"
                                                        aria-label="{{ __('accounting.categories.move_up') }}"
                                                        class="text-text-muted hover:text-text">
                                                    <i class="ph ph-caret-up text-xs"></i>
                                                </button>
                                                <button type="button" wire:click="moveDown({{ $child->id }})"
                                                        aria-label="{{ __('accounting.categories.move_down') }}"
                                                        class="text-text-muted hover:text-text">
                                                    <i class="ph ph-caret-down text-xs"></i>
                                                </button>
                                            </div>
                                            <p class="flex-1 text-sm text-text">└ {{ $child->name_en }}</p>
                                            <button type="button" wire:click="startEdit({{ $child->id }})"
                                                    class="text-xs font-semibold text-brand-primary hover:underline">
                                                {{ __('accounting.actions.update') }}
                                            </button>
                                            @unless ($child->is_system)
                                                <button type="button"
                                                        wire:click="delete({{ $child->id }})"
                                                        wire:confirm="{{ __('accounting.categories.confirm_delete') }}"
                                                        class="text-xs font-semibold text-status-danger hover:underline">
                                                    {{ __('accounting.actions.delete') }}
                                                </button>
                                            @endunless
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @empty
                        <li>
                            <x-admin.empty-state icon="ph-tag"
                                                 :title="__('accounting.categories.no_results')"
                                                 :description="__('accounting.empty.categories')" />
                        </li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </div>

    {{-- Inline edit / create form --}}
    @if ($editingId || $creatingType)
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-3">
                <h2 class="text-sm font-semibold text-text">
                    {{ $editingId ? __('accounting.categories.edit') : __('accounting.categories.new') }}
                </h2>
            </div>
            <form wire:submit.prevent="save" class="grid gap-3 px-4 py-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.name_en') }} <span class="text-status-danger">*</span></label>
                    <input type="text" wire:model="name_en"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('name_en') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.name_ne') }}</label>
                    <input type="text" wire:model="name_ne"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                @if ($koActive)
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.name_ko') }}</label>
                    <input type="text" wire:model="name_ko"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('name_ko') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                @endif
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.parent_category') }}</label>
                    <x-admin.select wire:model="parent_id"
                            class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('accounting.categories.none_parent') }}</option>
                        @foreach ($parentOptions as $opt)
                            @continue($editingId && $opt->id === $editingId)
                            <option value="{{ $opt->id }}">{{ $opt->name_en }}</option>
                        @endforeach
                    </x-admin.select>
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.color') }}</label>
                    <input type="color" wire:model="color"
                           class="mt-1 h-9 w-full border border-border bg-surface">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.icon') }}</label>
                    <input type="text" wire:model="icon" placeholder="heart, users, gift…"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div class="flex items-end">
                    <label class="inline-flex items-center gap-2 text-sm text-text">
                        <input type="checkbox" wire:model="is_active"
                               class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                        {{ __('accounting.labels.active') }}
                    </label>
                </div>
                <div class="sm:col-span-2 flex justify-end gap-2 border-t border-border pt-3">
                    <button type="button" wire:click="cancelEdit"
                            class="border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                        {{ __('accounting.actions.cancel') }}
                    </button>
                    <button type="submit"
                            class="bg-brand-primary px-4 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                        {{ __('accounting.actions.save') }}
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
