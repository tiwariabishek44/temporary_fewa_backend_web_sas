<form wire:submit="save" class="space-y-4 text-text">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$genericId ? __('medicines.edit_generic') : __('medicines.new_generic')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_320px] gap-6">

        <div class="space-y-3">
            <h1 class="hidden md:block font-display text-2xl font-semibold text-text">
                {{ $genericId ? __('medicines.edit_generic') : __('medicines.new_generic') }}
            </h1>

            {{-- Basic fields --}}
            <div>
                <x-forms.label required>{{ __('medicines.name') }}</x-forms.label>
                <input wire:model="name"
                       class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('name') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.therapeutic_class') }}</label>
                {{-- The :key embeds $therapeutic_id so that selecting a class from
                     the browse tiles below re-mounts the combobox, forcing its chip
                     to re-derive from the new value in mount(). Do NOT drop it — it
                     is the tile→chip sync (the frozen combobox is never edited). --}}
                <x-admin.combobox
                    source="medicine_therapeutic"
                    wire-model="therapeutic_id"
                    :placeholder="__('medicines.therapeutic_search_placeholder')"
                    :key="'combobox-therapeutic-'.($therapeutic_id ?? 'none')" />
                @error('therapeutic_id') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror

                @if ($otherTherapeutics !== [])
                    <p class="mt-1 text-xs text-text-muted">
                        {{ __('medicines.also_classified_under') }}: {{ implode(', ', $otherTherapeutics) }}
                    </p>
                @endif

                {{-- Browseable single-select list — restored alongside (not instead
                     of) the search combobox above. Highlight is derived from
                     $therapeutic_id so it is always correct on re-render, including
                     after a combobox pick. --}}
                <div class="mt-2">
                    <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.therapeutic_browse') }}</label>
                    <div class="max-h-72 overflow-y-auto border border-border bg-white divide-y divide-border">
                        @forelse($therapeutics as $t)
                            @php $isSelected = (int) $therapeutic_id === (int) $t->id; @endphp
                            <button type="button"
                                    wire:key="ther-{{ $t->id }}"
                                    wire:click="selectTherapeutic({{ $t->id }})"
                                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                    class="flex w-full items-center justify-between gap-3 px-4 py-2 text-left text-sm hover:bg-brand-primary/5 {{ $isSelected ? 'border-l-2 border-brand-primary bg-brand-primary/10 font-semibold text-brand-primary' : 'text-text' }}">
                                <span class="flex-1">{{ $t->name }}</span>
                                @if($isSelected)
                                    <span class="shrink-0 text-brand-primary" aria-hidden="true">&check;</span>
                                @endif
                            </button>
                        @empty
                            <p class="px-4 py-4 text-sm text-text-muted">{{ __('medicines.not_available_yet') }}</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Clinical section --}}
            <details class="border border-border bg-white">
                <summary class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase text-text-muted">{{ __('medicines.clinical_details') }}</summary>
                <div class="space-y-3 p-4">
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.description') }}</label>
                        <textarea wire:model="description" rows="3"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('description') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.adult_dose') }}</label>
                        <textarea wire:model="adult_dose" rows="2"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('adult_dose') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.child_dose') }}</label>
                        <textarea wire:model="child_dose" rows="2"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('child_dose') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.renal_dose') }}</label>
                        <textarea wire:model="renal_dose" rows="2"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('renal_dose') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.side_effects') }}</label>
                        <textarea wire:model="side_effects" rows="3"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('side_effects') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.precautions') }}</label>
                        <textarea wire:model="precautions" rows="3"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('precautions') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.administration') }}</label>
                        <textarea wire:model="administration" rows="2"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('administration') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-text-muted text-xs uppercase mb-1">{{ __('medicines.mode_of_action') }}</label>
                        <textarea wire:model="mode_of_action" rows="3"
                                  class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('mode_of_action') <p class="text-status-danger text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
            </details>

            {{-- Indications picker --}}
            <div>
                <h2 class="text-text-muted text-xs uppercase mb-2">{{ __('medicines.indications') }}</h2>

                {{-- Server-side search over ~1,654 active indications. An
                     already-selected indication stays in the list even when it
                     does not match the term (see GenericForm::render()). --}}
                <input wire:model.live.debounce.300ms="indicationSearch"
                       type="search"
                       placeholder="{{ __('medicines.indication_search_placeholder') }}"
                       class="mb-2 w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

                <div class="border border-border bg-white divide-y divide-border">
                    @forelse($indications as $i)
                        @php $selected = isset($selectedIndications[$i->id]); @endphp
                        <div class="flex items-center gap-3 px-4 py-2" wire:key="ind-{{ $i->id }}">
                            <span class="flex-1 text-sm text-text">{{ $i->name }}</span>

                            <button type="button"
                                    wire:click="toggleIndication({{ $i->id }})"
                                    class="text-xs px-2 py-1 border {{ $selected ? 'border-status-danger text-status-danger' : 'border-brand-primary text-brand-primary' }} hover:opacity-75">
                                {{ $selected ? __('medicines.remove') : __('medicines.add') }}
                            </button>

                            @if($selected)
                                <x-admin.select wire:change="setIndicationType({{ $i->id }}, $event.target.value)"
                                        class="border border-border bg-white px-2 py-1 text-xs focus:border-brand-primary focus:outline-none">
                                    <option value="indication" @selected($selectedIndications[$i->id] === 'indication')>{{ __('medicines.indication') }}</option>
                                    <option value="contra_indication" @selected($selectedIndications[$i->id] === 'contra_indication')>{{ __('medicines.contra_indication') }}</option>
                                </x-admin.select>
                            @else
                                <span class="text-xs text-text-muted w-32">—</span>
                            @endif
                        </div>
                    @empty
                        <p class="px-4 py-4 text-sm text-text-muted">
                            {{ trim($indicationSearch) !== '' ? __('medicines.no_indications_match') : __('medicines.no_indications') }}
                        </p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-3">
            <label class="inline-flex items-center text-sm text-text">
                <input type="checkbox" wire:model="is_active" class="mr-2"> {{ __('medicines.active') }}
            </label>

            <button type="submit"
                    wire:loading.attr="disabled" wire:target="save"
                    class="mt-4 inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600 disabled:cursor-wait disabled:opacity-75">
                <x-loading.button-spinner target="save" />
                {{ __('medicines.save') }}
            </button>

            {{-- "Back to list" must reach the generic LIST. The bare
                 admin.medicines.generics.index URL is shadowed by the tabbed host and
                 lands on the Generics → About overview instead; target the list sub-tab. --}}
            <a href="{{ route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']) }}"
               class="mt-2 inline-flex w-full items-center justify-center gap-2 border border-border bg-white px-4 py-2 text-sm text-text hover:bg-surface-alt">
                {{ __('medicines.back_to_list') }}
            </a>
        </div>
    </div>
</form>
