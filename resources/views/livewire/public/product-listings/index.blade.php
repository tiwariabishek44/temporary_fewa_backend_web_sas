<div class="mx-auto max-w-6xl px-4 pb-20 pt-6 sm:px-6 sm:py-10 lg:px-8">
    <header class="mb-5 sm:mb-6">
        <h1 class="font-display text-2xl font-semibold leading-tight text-text sm:text-3xl">Products</h1>
        <p class="mt-2 text-sm leading-relaxed text-text-muted">Browse products listed by our members.</p>
    </header>

    <form wire:submit.prevent class="mb-6 grid grid-cols-1 gap-3 rounded-2xl border border-border bg-white p-3 shadow-sm sm:grid-cols-2 lg:p-4" role="search">
        <label for="pl-search" class="sr-only">Search products</label>
        <input
            id="pl-search"
            type="search"
            wire:model.live.debounce.500ms="search"
            placeholder="Search products…"
            aria-label="Search products"
            class="min-h-11 w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-text outline-none transition focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20"
        >

        <label for="pl-category" class="sr-only">Category</label>
        <select
            id="pl-category"
            wire:model.live="product_category_id"
            aria-label="Category"
            class="min-h-11 w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-text outline-none transition focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20"
        >
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name_en }}</option>
            @endforeach
        </select>
    </form>

    @if ($products->isEmpty())
        <div class="rounded-2xl border border-dashed border-border bg-white px-5 py-14 text-center text-sm leading-relaxed text-text-muted">
            No products found.
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($products as $product)
                <a
                    href="{{ route('public.products.show', $product) }}"
                    class="block rounded-2xl border border-border bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-brand-primary/50 hover:shadow-md"
                    data-testid="product-card"
                >
                    @if ($product->primaryImage)
                        <img
                            src="{{ $product->primaryImage->url }}"
                            alt="{{ $product->name }}"
                            class="h-44 w-full rounded-t-2xl object-cover"
                            loading="lazy"
                        >
                    @else
                        <div class="flex h-44 w-full items-center justify-center rounded-t-2xl bg-surface text-text-muted">
                            <svg class="h-10 w-10 opacity-30" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3 21h18M21 3H3M6.75 6.75h.008v.008H6.75V6.75z"/>
                            </svg>
                        </div>
                    @endif

                    <div class="p-4">
                        <h2 class="break-words text-base font-semibold leading-snug text-text">{{ $product->name }}</h2>

                        @if ($product->businessListing)
                            <p class="mt-1 text-xs text-text-muted">{{ $product->businessListing->business_name }}</p>
                        @endif

                        <p class="mt-2 text-sm font-semibold text-brand-primary">
                            @if ($product->price)
                                NPR {{ number_format($product->price, 2) }}
                                @if ($product->is_negotiable)
                                    <span class="ml-1 text-xs font-normal text-text-muted">(Negotiable)</span>
                                @endif
                            @else
                                <span class="text-text-muted">Price on request</span>
                            @endif
                        </p>

                        @if (! $product->is_available)
                            <span class="mt-2 inline-block rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Unavailable</span>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-6 overflow-x-auto pb-2">
            {{ $products->links() }}
        </div>
    @endif
</div>
