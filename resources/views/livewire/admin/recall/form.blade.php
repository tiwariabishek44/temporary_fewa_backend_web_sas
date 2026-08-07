{{-- resources/views/livewire/admin/recall/form.blade.php --}}
<div class="max-w-4xl space-y-4 text-text">
    <h1 class="font-display text-2xl font-semibold text-text">
        {{ $notice ? __('recall.edit_recall') : __('recall.new_recall_heading') }}
    </h1>

    <div class="border border-border bg-white p-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.title_en') }}</label>
                <input wire:model="titleEn" type="text" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                @error('titleEn')<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.title_ne') }}</label>
                <input wire:model="titleNe" type="text" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                @error('titleNe')<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            @if ($koActive)
                <div>
                    <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.title_ko') }}</label>
                    <input wire:model="titleKo" type="text" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                    @error('titleKo')<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            @endif
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.description_en') }}</label>
                <textarea wire:model="descriptionEn" rows="3" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            </div>
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.description_ne') }}</label>
                <textarea wire:model="descriptionNe" rows="3" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            </div>
            @if ($koActive)
                <div>
                    <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.description_ko') }}</label>
                    <textarea wire:model="descriptionKo" rows="3" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                </div>
            @endif
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.reason_en') }}</label>
                <input wire:model="reasonEn" type="text" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
            </div>
            <div>
                <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.reason_ne') }}</label>
                <input wire:model="reasonNe" type="text" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
            </div>
            @if ($koActive)
                <div>
                    <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.reason_ko') }}</label>
                    <input wire:model="reasonKo" type="text" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                </div>
            @endif
        </div>
    </div>

    {{-- Medicine catalog picker --}}
    <div class="border border-border bg-white p-4">
        <h2 class="font-display text-sm font-semibold text-text mb-3">{{ __('recall.link_medicine_heading') }}</h2>
        <div class="relative">
            <label class="block text-text-muted text-xs uppercase mb-1">{{ __('recall.search_catalog') }}</label>
            <input type="text" wire:model.live.debounce.300ms="medicineQuery"
                   wire:keyup="searchMedicines"
                   class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                   placeholder="{{ __('recall.catalog_placeholder') }}">
            @if (! empty($medicineSuggestions))
                <div class="absolute z-10 w-full bg-white border border-border shadow-md">
                    @foreach ($medicineSuggestions as $sug)
                        <button type="button"
                            wire:click="selectMedicine({{ $sug['id'] }}, '{{ addslashes($sug['name'] . ' ' . $sug['strength']) }}')"
                            class="block w-full text-left px-3 py-2 text-sm text-text hover:bg-brand-primary/10 border-b border-border last:border-b-0">
                            {{ $sug['name'] }} {{ $sug['strength'] }}
                            <span class="text-text-muted text-xs">({{ $sug['company'] }})</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
        @if ($medicine_id)
            <p class="mt-2 text-xs text-text-muted">
                {{ __('recall.catalog_medicine_linked') }} <strong class="text-text">#{{ $medicine_id }}</strong>
            </p>
        @endif
    </div>

    <div>
        <h2 class="font-display text-lg font-semibold text-text mb-2">{{ __('recall.recalled_medicines') }}</h2>
        @error('items')<p class="text-status-danger text-xs mb-2">{{ $message }}</p>@enderror

        @foreach ($items as $idx => $item)
            <div class="border border-border bg-white p-4 mb-3" wire:key="item-{{ $idx }}">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs text-text-muted mb-1">{{ __('recall.medicine_name') }}</label>
                        <input wire:model="items.{{ $idx }}.medicine_name" type="text" class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                        @error("items.{$idx}.medicine_name")<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs text-text-muted mb-1">{{ __('recall.batch_number') }}</label>
                        <input wire:model="items.{{ $idx }}.batch_number" type="text" class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                        @error("items.{$idx}.batch_number")<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs text-text-muted mb-1">{{ __('recall.manufacturer') }}</label>
                        <input wire:model="items.{{ $idx }}.manufacturer_name" type="text" class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                        @error("items.{$idx}.manufacturer_name")<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs text-text-muted mb-1">{{ __('recall.mfg_date') }}</label>
                        <input wire:model="items.{{ $idx }}.mfg_date" type="date" class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                    </div>
                    <div>
                        <label class="block text-xs text-text-muted mb-1">{{ __('recall.exp_date') }}</label>
                        <input wire:model="items.{{ $idx }}.exp_date" type="date" class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                        @error("items.{$idx}.exp_date")<p class="text-status-danger text-xs mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs text-text-muted mb-1">{{ __('recall.item_reason') }}</label>
                        <input wire:model="items.{{ $idx }}.item_reason" type="text" class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
                    </div>
                </div>
                @if (count($items) > 1)
                    <div class="mt-3 flex justify-end">
                        <button type="button" wire:click="removeItem({{ $idx }})" class="text-status-danger text-xs font-semibold hover:underline">{{ __('recall.remove') }}</button>
                    </div>
                @endif
            </div>
        @endforeach

        <button type="button" wire:click="addItem"
                class="border border-border bg-white px-3 py-2 text-sm text-text hover:bg-surface">{{ __('recall.add_another_medicine') }}</button>
    </div>

    <div class="flex flex-wrap gap-3 pt-2">
        <button type="button" wire:click="saveDraft"
                class="border border-border bg-white px-4 py-2 text-sm font-semibold text-text hover:bg-surface">{{ __('recall.save_draft') }}</button>
        <button type="button" wire:click="publishNow"
                class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">{{ __('recall.publish_now') }}</button>
    </div>
</div>
