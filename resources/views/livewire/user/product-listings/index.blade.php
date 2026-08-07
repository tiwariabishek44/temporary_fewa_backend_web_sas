<section class="space-y-6">
    {{-- Page header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold text-text">{{ __('My Products') }}</h1>
        @if (! $showForm)
            <button wire:click="openCreate"
                    class="btn-primary text-sm">
                {{ __('Add Product') }}
            </button>
        @endif
    </div>

    {{-- Inline create / edit form --}}
    @if ($showForm)
        <div class="rounded-2xl border border-border bg-surface p-6 space-y-5">
            <h2 class="text-base font-semibold text-text">
                {{ $editingId ? __('Edit Product') : __('New Product') }}
            </h2>

            {{-- Name --}}
            <div>
                <label class="block text-sm font-medium text-text mb-1" for="pl-name">
                    {{ __('Product Name') }} <span class="text-status-danger">*</span>
                </label>
                <input id="pl-name"
                       type="text"
                       wire:model="name"
                       maxlength="160"
                       class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30 @error('name') border-status-danger @enderror" />
                @error('name')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Description --}}
            <div>
                <label class="block text-sm font-medium text-text mb-1" for="pl-desc">
                    {{ __('Description') }}
                </label>
                <textarea id="pl-desc"
                          wire:model="description"
                          rows="4"
                          class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30 @error('description') border-status-danger @enderror"></textarea>
                @error('description')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Price --}}
            <div>
                <label class="block text-sm font-medium text-text mb-1" for="pl-price">
                    {{ __('Price (NPR)') }}
                </label>
                <input id="pl-price"
                       type="number"
                       wire:model="price"
                       min="0"
                       step="0.01"
                       class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30 @error('price') border-status-danger @enderror" />
                @error('price')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Category --}}
            <div>
                <label class="block text-sm font-medium text-text mb-1" for="pl-category">
                    {{ __('Category') }}
                </label>
                <select id="pl-category"
                        wire:model="product_category_id"
                        class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30 @error('product_category_id') border-status-danger @enderror">
                    <option value="">{{ __('— Select category —') }}</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                    @endforeach
                </select>
                @error('product_category_id')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Toggles --}}
            <div class="flex flex-wrap gap-6">
                <label class="flex items-center gap-2 text-sm text-text cursor-pointer">
                    <input type="checkbox" wire:model="is_negotiable" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/30" />
                    {{ __('Price negotiable') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-text cursor-pointer">
                    <input type="checkbox" wire:model="is_available" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/30" />
                    {{ __('Available') }}
                </label>
            </div>

            {{-- Images --}}
            <div>
                <label class="block text-sm font-medium text-text mb-1" for="pl-images">
                    {{ __('Images') }} <span class="text-xs text-text-muted">({{ __('max 6, each ≤ 5 MB') }})</span>
                </label>
                <input id="pl-images"
                       type="file"
                       wire:model="newImages"
                       multiple
                       accept="image/*"
                       class="block w-full text-sm text-text-muted file:mr-3 file:border-0 file:bg-surface-2 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-text hover:file:bg-brand-primary/10" />
                @error('newImages')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
                @error('newImages.*')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            {{-- Form actions --}}
            <div class="flex gap-3 pt-2">
                <button wire:click="save"
                        wire:loading.attr="disabled"
                        class="btn-primary text-sm">
                    {{ __('Save') }}
                </button>
                <button wire:click="$set('showForm', false)"
                        class="btn-secondary text-sm">
                    {{ __('Cancel') }}
                </button>
            </div>
        </div>
    @endif

    {{-- Product list --}}
    @if ($products->isEmpty())
        <div class="rounded-2xl border border-dashed border-border bg-surface px-4 py-12 text-center text-sm text-text-muted">
            {{ __('You have not added any products yet.') }}
        </div>
    @else
        <div class="overflow-hidden rounded-2xl border border-border">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-2 text-xs uppercase tracking-wider text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('Product') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Price') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-white">
                    @foreach ($products as $product)
                        @php
                            $badgeClass = match ($product->status) {
                                'active'   => 'bg-status-success/10 text-status-success',
                                'pending'  => 'bg-status-warning/10 text-status-warning',
                                'rejected' => 'bg-status-danger/10 text-status-danger',
                                'unlisted' => 'bg-surface-2 text-text-muted',
                                default    => 'bg-surface-2 text-text-muted',
                            };
                        @endphp
                        <tr>
                            <td class="px-4 py-4">
                                <div class="flex items-center gap-3">
                                    @if ($product->primaryImage?->url)
                                        <img src="{{ $product->primaryImage->url }}"
                                             alt="{{ $product->name }}"
                                             class="h-12 w-12 border border-border object-cover flex-shrink-0" />
                                    @else
                                        <div class="h-12 w-12 border border-border bg-surface-2 flex-shrink-0"></div>
                                    @endif
                                    <div>
                                        <span class="font-medium text-text">{{ $product->name }}</span>
                                        @if ($product->isRejected() && $product->reject_reason)
                                            <p class="mt-0.5 text-xs text-status-danger">{{ __('Reason:') }} {{ $product->reject_reason }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-text-muted">
                                @if ($product->price !== null)
                                    NPR {{ number_format($product->price, 2) }}
                                    @if ($product->is_negotiable)
                                        <span class="ml-1 text-xs text-text-muted">({{ __('negotiable') }})</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}">
                                    {{ ucfirst($product->status) }}
                                </span>
                                @if (! $product->is_available)
                                    <span class="ml-1 inline-flex items-center px-2 py-0.5 text-xs bg-surface-2 text-text-muted">
                                        {{ __('Unavailable') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button wire:click="openEdit({{ $product->id }})"
                                            class="btn-secondary text-xs">
                                        {{ __('Edit') }}
                                    </button>
                                    <button wire:click="delete({{ $product->id }})"
                                            wire:confirm="{{ __('Delete this product? This cannot be undone.') }}"
                                            class="text-xs font-semibold text-status-danger hover:underline">
                                        {{ __('Delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
