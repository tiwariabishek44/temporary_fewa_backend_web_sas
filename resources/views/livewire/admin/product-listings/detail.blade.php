<div class="space-y-6 max-w-4xl">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header
        :title="$product->name"
        :eyebrow="__('Product Listings')"
        :eyebrow-href="route('admin.product-listings.index')" />

    {{-- Back link (desktop only) --}}
    <div class="hidden md:block">
        <a href="{{ route('admin.product-listings.index') }}"
           class="inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
            <i class="ph ph-arrow-left"></i>
            {{ __('Back to product listings') }}
        </a>
    </div>

    {{-- Header card --}}
    <div class="border border-border bg-surface p-5 space-y-2">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="hidden md:block text-xl font-semibold text-text">{{ $product->name }}</h1>
                @if ($product->businessListing)
                    <p class="text-sm text-text-muted">{{ $product->businessListing->business_name }}</p>
                    <p class="text-sm text-text-muted">{{ $product->businessListing->phone_primary }}</p>
                @endif
                @if ($product->category)
                    <p class="text-sm text-text-muted">
                        {{ __('Category') }}: {{ $product->category->name_en ?? $product->category->name ?? '—' }}
                    </p>
                @endif
                @if ($product->price)
                    <p class="text-sm font-semibold text-text">NPR {{ number_format($product->price, 2) }}</p>
                @endif
            </div>
            @php
                $badgeClass = match ($product->status) {
                    'active'   => 'bg-status-success/10 text-status-success',
                    'pending'  => 'bg-status-warning/10 text-status-warning',
                    'rejected' => 'bg-status-danger/10 text-status-danger',
                    'unlisted' => 'bg-surface-alt text-text-muted',
                    default    => 'bg-surface-alt text-text-muted',
                };
            @endphp
            <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold {{ $badgeClass }}">
                {{ ucfirst($product->status) }}
            </span>
        </div>

        @if ($product->description)
            <p class="text-sm text-text-muted mt-2">{{ $product->description }}</p>
        @endif
    </div>

    {{-- Product images gallery --}}
    @if ($product->images->isNotEmpty())
        <div class="border border-border bg-surface p-5 space-y-3">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Images') }}</h2>
            <div class="flex flex-wrap gap-3">
                @foreach ($product->images as $image)
                    <img src="{{ $image->url }}"
                         alt="{{ $product->name }}"
                         class="h-32 w-32 border border-border object-cover">
                @endforeach
            </div>
        </div>
    @endif

    {{-- Moderation action bar (status-aware) --}}
    <div class="border border-border bg-surface p-5 space-y-4" data-testid="moderation-action-bar">
        @if ($product->isPending())
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('Pending Review') }}</h2>
                <p class="text-sm text-text-muted">{{ __('Review the product listing and approve or reject it.') }}</p>

                <button wire:click="approve"
                        wire:confirm="{{ __('Approve this product listing?') }}"
                        data-testid="approve-button"
                        class="inline-flex items-center gap-1.5 bg-status-success px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-success/90 focus:outline-none focus:ring-2 focus:ring-status-success/40">
                    <i class="ph ph-check"></i>
                    {{ __('Approve') }}
                </button>

                <div class="space-y-1 pt-3 border-t border-border">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('Rejection Reason') }}
                    </label>
                    <textarea wire:model="rejectReason"
                              data-testid="reject-reason"
                              rows="3"
                              placeholder="{{ __('Explain why this listing is being rejected…') }}"
                              class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('rejectReason')
                        <span class="text-xs text-status-danger">{{ $message }}</span>
                    @enderror
                    <div>
                        <button wire:click="reject"
                                wire:confirm="{{ __('Reject this product listing?') }}"
                                data-testid="reject-button"
                                class="inline-flex items-center gap-1.5 bg-status-danger px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-danger/90 focus:outline-none focus:ring-2 focus:ring-status-danger/40">
                            <i class="ph ph-x"></i>
                            {{ __('Reject') }}
                        </button>
                    </div>
                </div>
            </div>

        @elseif ($product->isActive())
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('Unlist Product') }}</h2>
                <p class="text-sm text-text-muted">{{ __('Remove this product listing from the public directory.') }}</p>
                <textarea wire:model="unlistReason"
                          data-testid="unlist-reason"
                          rows="3"
                          placeholder="{{ __('Reason for unlisting (optional)…') }}"
                          class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('unlistReason')
                    <span class="text-xs text-status-danger">{{ $message }}</span>
                @enderror
                <button wire:click="unlist"
                        wire:confirm="{{ __('Unlist this product listing?') }}"
                        data-testid="unlist-button"
                        class="inline-flex items-center gap-1.5 bg-status-danger px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-danger/90 focus:outline-none focus:ring-2 focus:ring-status-danger/40">
                    <i class="ph ph-eye-slash"></i>
                    {{ __('Unlist') }}
                </button>
            </div>

        @elseif ($product->isRejected())
            <div class="space-y-2">
                <h2 class="text-sm font-semibold text-text">{{ __('Rejected') }}</h2>
                @if ($product->reject_reason)
                    <p class="text-sm text-text-muted">{{ __('Rejected') }}: {{ $product->reject_reason }}</p>
                @endif
            </div>

        @elseif ($product->isUnlisted())
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('Unlisted') }}</h2>
                @if ($product->unlist_reason)
                    <div class="bg-surface-alt border-l-4 border-border px-3 py-2 text-sm text-text-muted">
                        <strong>{{ __('Reason') }}:</strong> {{ $product->unlist_reason }}
                    </div>
                @endif
                <button wire:click="relist"
                        data-testid="relist-button"
                        class="inline-flex items-center gap-1.5 bg-status-success px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-success/90 focus:outline-none focus:ring-2 focus:ring-status-success/40">
                    <i class="ph ph-arrow-counter-clockwise"></i>
                    {{ __('Relist') }}
                </button>
            </div>
        @endif
    </div>
</div>
