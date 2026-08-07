@php
    use App\Models\Definition;

    // BLOCK form only, here and everywhere in this view. The inline
    // parenthesised directive mis-compiles to a bare `<?php(` in this codebase
    // and 500'd every generic and brand page during the Wave-1 deploy
    // (reference_blade_inline_php_mispair). MedicineViewsBladeFormTest greps the
    // raw source for it, so it must not appear even inside a comment.
    $groupLabels = [
        Definition::GROUP_LADDER => __('medicines.definitions_admin.group_ladder'),
        Definition::GROUP_OTHER_WORDS => __('medicines.definitions_admin.group_other_words'),
        Definition::GROUP_MEDICAL_DETAILS => __('medicines.definitions_admin.group_medical_details'),
    ];
@endphp

<div class="space-y-6 p-4" data-med-definitions>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-2xl">
            <h2 class="font-display text-lg font-semibold text-text">{{ __('medicines.definitions_admin.heading') }}</h2>
            <p class="mt-1 text-sm text-text-muted">{{ __('medicines.definitions_admin.intro') }}</p>
        </div>

        @unless ($showForm)
            <button type="button" wire:click="addTerm" data-med-definition-add
                class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <x-icon name="plus" class="h-4 w-4 text-white" />
                {{ __('medicines.definitions_admin.add_term') }}
            </button>
        @endunless
    </div>

    {{-- ── The add / edit form ── --}}
    @if ($showForm)
        <div class="border border-border bg-white p-4 space-y-4" data-med-definition-form>
            <h3 class="text-sm font-semibold text-text">
                {{ $editingId > 0 ? __('medicines.definitions_admin.edit_term') : __('medicines.definitions_admin.new_term') }}
            </h3>

            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="def-group" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.group') }}</label>
                    <select id="def-group" wire:model.live="group"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach ($groupLabels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('group') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                @if ($group === Definition::GROUP_LADDER)
                    <div>
                        <label for="def-level" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.level') }}</label>
                        <input id="def-level" type="number" min="1" max="5" wire:model="level"
                            class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <p class="mt-1 text-xs text-text-muted">{{ __('medicines.definitions_admin.level_hint') }}</p>
                        @error('level') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div>
                    <label for="def-sort" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.sort_order') }}</label>
                    <input id="def-sort" type="number" min="0" wire:model="sortOrder"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('sortOrder') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- English is NOT NULL at the DB level; Nepali is optional by design
                 and falls back to English on the public page. --}}
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="def-name-en" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.name_en') }}</label>
                    <input id="def-name-en" type="text" wire:model="nameEn" maxlength="160"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <p class="mt-1 text-xs text-text-muted">{{ __('medicines.definitions_admin.english_required') }}</p>
                    @error('nameEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="def-name-ne" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.name_ne') }}</label>
                    <input id="def-name-ne" type="text" wire:model="nameNe" maxlength="160"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <p class="mt-1 text-xs text-text-muted">{{ __('medicines.definitions_admin.nepali_optional') }}</p>
                    @error('nameNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="def-exp-en" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.explanation_en') }}</label>
                    <textarea id="def-exp-en" rows="4" wire:model="explanationEn"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('explanationEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="def-exp-ne" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.explanation_ne') }}</label>
                    <textarea id="def-exp-ne" rows="4" wire:model="explanationNe"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('explanationNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="def-ex-en" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.example_en') }}</label>
                    <textarea id="def-ex-en" rows="2" wire:model="exampleEn"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('exampleEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="def-ex-ne" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.example_ne') }}</label>
                    <textarea id="def-ex-ne" rows="2" wire:model="exampleNe"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('exampleNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="def-exx-en" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.example_explained_en') }}</label>
                    <textarea id="def-exx-en" rows="2" wire:model="exampleExplainedEn"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('exampleExplainedEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="def-exx-ne" class="block text-xs font-semibold text-text">{{ __('medicines.definitions_admin.example_explained_ne') }}</label>
                    <textarea id="def-exx-ne" rows="2" wire:model="exampleExplainedNe"
                        class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('exampleExplainedNe') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-text">
                <input type="checkbox" wire:model="isActive"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                {{ __('medicines.definitions_admin.active') }}
            </label>

            <div class="flex items-center gap-2 border-t border-border pt-4">
                <button type="button" wire:click="save" data-med-definition-save
                    class="inline-flex items-center bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('medicines.definitions_admin.save') }}
                </button>
                <button type="button" wire:click="closeForm"
                    class="inline-flex items-center border border-border px-4 py-2 text-sm font-semibold text-text transition hover:bg-surface-alt">
                    {{ __('medicines.definitions_admin.cancel') }}
                </button>
            </div>
        </div>
    @endif

    {{-- ── The glossary, one block per group, in teaching order ── --}}
    @foreach ($groups as $groupKey => $terms)
        <div class="space-y-2">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ $groupLabels[$groupKey] ?? $groupKey }}</h3>

            <div class="border border-border bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-3 text-left">{{ __('medicines.definitions_admin.term') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('medicines.definitions_admin.translated') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('medicines.definitions_admin.status') }}</th>
                                <th class="px-4 py-3 text-right">{{ __('medicines.col_actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($terms as $term)
                                <tr class="hover:bg-surface-alt/50" data-med-definition-row="{{ $term->id }}">
                                    <td class="px-4 py-3">
                                        {{-- localizedName() so an untranslated term still shows its
                                             English label rather than a blank cell. --}}
                                        <div class="font-semibold text-text">{{ $term->localizedName() }}</div>
                                        @if ($term->level !== null)
                                            <div class="mt-0.5 text-xs text-text-muted">{{ __('medicines.definitions_admin.level') }} {{ $term->level }}</div>
                                        @endif
                                    </td>

                                    {{-- The badge and the write path share
                                         Definition::isBlankTranslation(), so a Nepali box
                                         holding only U+00A0/U+200B/U+3000 reads as
                                         untranslated here exactly as it stores as blank. --}}
                                    <td class="px-4 py-3">
                                        @if ($term->isTranslatedInto('ne'))
                                            <span data-med-definition-translated="{{ $term->id }}"
                                                class="inline-flex items-center bg-status-success/10 px-2 py-0.5 text-xs font-semibold text-status-success">
                                                {{ __('medicines.definitions_admin.translated') }}
                                            </span>
                                        @else
                                            <span data-med-definition-untranslated="{{ $term->id }}"
                                                class="inline-flex items-center bg-surface-alt px-2 py-0.5 text-xs font-semibold text-text-muted">
                                                {{ __('medicines.definitions_admin.untranslated') }}
                                            </span>
                                        @endif
                                    </td>

                                    <td class="px-4 py-3">
                                        @if ($term->is_active)
                                            <span class="text-xs font-semibold text-text">{{ __('medicines.definitions_admin.active') }}</span>
                                        @else
                                            <span data-med-definition-hidden="{{ $term->id }}"
                                                class="text-xs font-semibold text-text-muted"
                                                title="{{ __('medicines.definitions_admin.hidden_note') }}">
                                                {{ __('medicines.definitions_admin.inactive') }}
                                            </span>
                                        @endif
                                    </td>

                                    {{-- NO DELETE. Deactivate is the removal affordance —
                                         a deleted term orphans the public page's inbound
                                         links. See DefinitionTable's docblock. --}}
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <button type="button" wire:click="moveUp({{ $term->id }})"
                                            title="{{ __('medicines.definitions_admin.move_up') }}"
                                            class="text-xs font-semibold text-text-muted hover:text-brand-primary">&uarr;</button>
                                        <button type="button" wire:click="moveDown({{ $term->id }})"
                                            title="{{ __('medicines.definitions_admin.move_down') }}"
                                            class="ml-2 text-xs font-semibold text-text-muted hover:text-brand-primary">&darr;</button>
                                        <button type="button" wire:click="editTerm({{ $term->id }})"
                                            data-med-definition-edit="{{ $term->id }}"
                                            class="ml-3 text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.definitions_admin.edit') }}</button>
                                        <button type="button" wire:click="toggleActive({{ $term->id }})"
                                            data-med-definition-toggle="{{ $term->id }}"
                                            class="ml-3 text-xs font-semibold text-text-muted hover:text-text hover:underline">
                                            {{ $term->is_active ? __('medicines.definitions_admin.deactivate') : __('medicines.definitions_admin.activate') }}
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-8 text-center text-text-muted">{{ __('medicines.definitions_admin.empty') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endforeach
</div>
