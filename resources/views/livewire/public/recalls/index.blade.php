@php $locale = app()->getLocale(); @endphp

<div class="container mx-auto px-4 py-8">
    <header class="mb-6">
        <h1 class="text-2xl font-semibold text-text">
            {{ $locale === 'ne' ? 'रिकल सूचनाहरू' : 'Recall Notices' }}
        </h1>
        <p class="text-sm text-text-muted mt-1">
            {{ $locale === 'ne' ? 'प्रकाशित औषधि रिकल सूचनाहरू' : 'Published medicine recall notices' }}
        </p>
    </header>

    <div class="mb-4" role="search">
        <label for="recalls-search" class="sr-only">{{ $locale === 'ne' ? 'रिकल खोज्नुहोस्' : 'Search recalls' }}</label>
        <input
            id="recalls-search"
            type="search"
            wire:model.live.debounce.400ms="search"
            placeholder="{{ $locale === 'ne' ? 'खोज्नुहोस्...' : 'Search recalls...' }}"
            aria-label="{{ $locale === 'ne' ? 'रिकल खोज्नुहोस्' : 'Search recalls' }}"
            class="w-full md:w-80 border border-border rounded px-3 py-2 text-sm text-text bg-white focus:outline-none focus:ring-1 focus:ring-brand-primary"
        >
    </div>

    @if ($recalls->isEmpty())
        <p class="text-text-muted text-sm">
            {{ $locale === 'ne' ? 'कुनै रिकल सूचना फेला परेन।' : 'No recall notices found.' }}
        </p>
    @else
        <div class="space-y-3">
            @foreach ($recalls as $notice)
                <a
                    href="{{ route('public.recalls.show', $notice) }}"
                    class="block border border-border rounded p-4 hover:border-brand-primary transition-colors"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="font-medium text-text">
                                {{ $locale === 'ne' && $notice->title_ne ? $notice->title_ne : $notice->title_en }}
                            </p>
                            @if ($notice->description_en || $notice->description_ne)
                                <p class="text-sm text-text-muted mt-1 line-clamp-2">
                                    {{ $locale === 'ne' && $notice->description_ne ? $notice->description_ne : $notice->description_en }}
                                </p>
                            @endif
                        </div>
                        <span class="shrink-0 text-xs text-text-muted whitespace-nowrap">
                            {{ $notice->published_at?->format('Y-m-d') }}
                        </span>
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <span class="inline-block text-xs px-2 py-0.5 rounded bg-red-50 text-red-700 border border-red-200">
                            {{ $locale === 'ne' ? 'रिकल' : 'RECALL' }}
                        </span>
                        <span class="text-xs text-text-muted">
                            {{ $notice->items_count }} {{ $locale === 'ne' ? 'उत्पाद' : 'product(s)' }}
                        </span>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $recalls->links() }}
        </div>
    @endif
</div>
