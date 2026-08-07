<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search
            wire:model.live.debounce.300ms="search"
            :placeholder="__('Search products…')"
            class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count product|:count products', $products->total(), ['count' => $products->total()]) }}</div>

        @if ($products->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($products as $mProduct)
                    @php
                        $mProdVariant = match ($mProduct->status) {
                            'active'   => 'success',
                            'pending'  => 'warning',
                            'rejected' => 'danger',
                            'unlisted' => 'muted',
                            default    => 'muted',
                        };
                        $mProdSub = trim(
                            ($mProduct->businessListing?->business_name ?? '')
                            . ($mProduct->price ? ' · NPR ' . number_format($mProduct->price, 2) : '')
                        ) ?: null;
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.product-listings.show', $mProduct)"
                        :title="$mProduct->name"
                        :subtitle="$mProdSub"
                        :avatar-url="$mProduct->primaryImage?->url ?: null"
                        :status="$mProdVariant"
                        :status-label="ucfirst($mProduct->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-package text-3xl"></i>
                    <p class="text-sm">{{ __('No product listings found.') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): page header, status tabs, search, table --}}
    <div class="hidden md:block">
    {{-- Page header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-text">{{ __('Product Listings') }}</h1>
            @if ($pendingCount > 0)
                <p class="text-sm text-text-muted">
                    {{ $pendingCount }} {{ __('pending review') }}
                </p>
            @endif
        </div>
    </div>

    {{-- Status filter tabs --}}
    <div class="flex flex-wrap gap-1 border-b border-border">
        @foreach (\App\Models\ProductListing::ALL_STATUSES as $s)
            <button wire:click="$set('status', '{{ $s }}')"
                    class="px-4 py-2 text-sm font-semibold border-b-2 -mb-px transition-colors
                        {{ $status === $s
                            ? 'border-brand-primary text-brand-primary'
                            : 'border-transparent text-text-muted hover:text-text hover:border-border' }}">
                {{ ucfirst($s) }}
            </button>
        @endforeach
    </div>

    {{-- Search box --}}
    <div class="max-w-sm">
        <input type="search"
               wire:model.live.debounce.300ms="search"
               placeholder="{{ __('Search products…') }}"
               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
    </div>

    {{-- Product table --}}
    @if ($products->isEmpty())
        <div class="border border-border bg-surface p-8 text-center text-sm text-text-muted">
            {{ __('No product listings found.') }}
        </div>
    @else
        <div class="border border-border bg-surface">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-border bg-surface-alt">
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Product') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Business') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Price') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Submitted') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($products as $product)
                        @php
                            $badgeClass = match ($product->status) {
                                'active'   => 'bg-status-success/10 text-status-success',
                                'pending'  => 'bg-status-warning/10 text-status-warning',
                                'rejected' => 'bg-status-danger/10 text-status-danger',
                                'unlisted' => 'bg-surface-alt text-text-muted',
                                default    => 'bg-surface-alt text-text-muted',
                            };
                        @endphp
                        <tr class="hover:bg-surface-alt transition-colors">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($product->primaryImage?->url)
                                        <img src="{{ $product->primaryImage->url }}"
                                             alt="{{ $product->name }}"
                                             class="h-10 w-10 border border-border object-cover flex-shrink-0">
                                    @else
                                        <div class="h-10 w-10 border border-border bg-surface-alt flex-shrink-0"></div>
                                    @endif
                                    <span class="font-medium text-text">{{ $product->name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-text-muted">
                                {{ $product->businessListing?->business_name ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-text-muted">
                                NPR {{ number_format($product->price, 2) }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}">
                                    {{ ucfirst($product->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-text-muted text-xs">
                                {{ $product->submitted_at?->diffForHumans() ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.product-listings.show', $product) }}"
                                   class="text-xs font-semibold text-brand-primary hover:underline">
                                    {{ __('Review') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    </div>{{-- /desktop --}}

    <div class="mt-4">
        {{ $products->links() }}
    </div>
</div>
