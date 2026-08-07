<div>
    {{-- Trigger button (matches the shell action-button styling) --}}
    <button type="button" wire:click="openModal"
        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        <x-icon name="plus" class="h-4 w-4 text-white" />
        {{ __('medicines.new_medicine_short') }}
    </button>

    @if ($open)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 backdrop-blur-sm px-4 py-10"
            role="dialog" aria-modal="true" aria-labelledby="quick-add-medicine-title"
            x-data x-on:keydown.escape.window="$wire.closeModal()">
            <div class="w-full max-w-md border border-border bg-white shadow-xl">
                {{-- Header --}}
                <div class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h3 id="quick-add-medicine-title" class="text-base font-semibold text-text">
                        {{ __('medicines.quick_add_title') }}
                    </h3>
                    <button type="button" wire:click="closeModal"
                        class="text-text-muted hover:text-text" aria-label="{{ __('medicines.cancel') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                            <path fill-rule="evenodd" d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="save" class="space-y-4 px-5 py-4">
                    <p class="text-xs text-text-muted">{{ __('medicines.quick_add_hint') }}</p>

                    {{-- Name --}}
                    <div>
                        <x-forms.label required>{{ __('medicines.name') }}</x-forms.label>
                        <input wire:model="name" type="text" autofocus
                            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('name') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- Company: searchable typeahead + inline add-new --}}
                    <div>
                        <x-forms.label required>{{ __('medicines.company') }}</x-forms.label>

                        @if ($companyId)
                            {{-- Selected chip --}}
                            <div class="flex items-center justify-between border border-border bg-surface-alt px-3 py-2 text-sm text-text">
                                <span>{{ $companySearch }}</span>
                                <button type="button" wire:click="clearCompany"
                                    class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.change') }}</button>
                            </div>
                        @elseif (! $showNewCompany)
                            <input wire:model.live.debounce.300ms="companySearch" type="text"
                                placeholder="{{ __('medicines.company_search_placeholder') }}"
                                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

                            @if ($companySearch !== '')
                                <div class="mt-1 max-h-44 overflow-y-auto border border-border bg-white">
                                    @forelse ($companies as $c)
                                        <button type="button" wire:click="selectCompany({{ $c->id }})"
                                            class="block w-full px-3 py-2 text-left text-sm text-text hover:bg-surface-alt">
                                            {{ $c->name }}
                                        </button>
                                    @empty
                                        <p class="px-3 py-2 text-sm text-text-muted">{{ __('medicines.no_companies_match') }}</p>
                                    @endforelse
                                </div>
                            @endif

                            <button type="button" wire:click="showNewCompanyForm"
                                class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
                                <x-icon name="plus" class="h-3.5 w-3.5" />
                                {{ __('medicines.add_new_company') }}
                            </button>
                        @endif

                        @if ($showNewCompany)
                            <div class="mt-1 space-y-2 border border-border bg-surface-alt p-3">
                                <x-forms.label required>{{ __('medicines.new_company_name') }}</x-forms.label>
                                <input wire:model="newCompanyName" type="text"
                                    wire:keydown.enter.prevent="createCompany"
                                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @error('newCompanyName') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                <div class="flex gap-2">
                                    <button type="button" wire:click="createCompany"
                                        class="bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-primary/90">
                                        {{ __('medicines.create_company') }}
                                    </button>
                                    <button type="button" wire:click="cancelNewCompany"
                                        class="border border-border bg-white px-3 py-1.5 text-xs font-medium text-text-muted transition hover:bg-surface">
                                        {{ __('medicines.cancel') }}
                                    </button>
                                </div>
                            </div>
                        @endif

                        @error('companyId') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    {{-- Actions --}}
                    <div class="flex items-center justify-end gap-2 border-t border-border pt-4">
                        <button type="button" wire:click="closeModal"
                            class="border border-border bg-white px-4 py-2 text-sm font-medium text-text-muted transition hover:bg-surface">
                            {{ __('medicines.cancel') }}
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="save"
                            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 disabled:cursor-wait disabled:opacity-75">
                            <x-loading.button-spinner target="save" />
                            {{ __('medicines.create_and_continue') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
