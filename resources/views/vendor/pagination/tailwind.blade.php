@php
    // Livewire-awareness: when this pagination view is rendered inside a Livewire
    // component (every admin table uses WithPagination), $this is bound to the
    // component instance. In that case we must page in-place via
    // wire:click="previousPage|nextPage|gotoPage" instead of emitting full-page
    // <a href="{{ $paginator->nextPageUrl() }}"> navigation links — those resolve
    // to a wrong/doubled path (e.g. /admin/admin/membership?page=2 → 404) inside a
    // nested Livewire component and break the SPA experience. For plain
    // controller-rendered Blade views (public/frontend pages) $this is unset, so
    // we fall back to the standard <a href> links.
    // Empirically verified: inside Livewire $this === the component; in a plain
    // Blade render $this is not set.
    $livewire = isset($this) && $this instanceof \Livewire\Component;
    $pageName = $paginator->getPageName();
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination Navigation" class="flex items-center justify-between">
        <div class="flex justify-between flex-1 sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="relative inline-flex items-center rounded-md border border-border px-4 py-2 text-sm font-medium text-text-muted cursor-default leading-5 select-none">
                    {{ __('pagination.previous') }}
                </span>
            @elseif ($livewire)
                <button type="button" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled" class="relative inline-flex items-center rounded-md border border-border px-4 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary">
                    {{ __('pagination.previous') }}
                </button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="relative inline-flex items-center rounded-md border border-border px-4 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary">
                    {{ __('pagination.previous') }}
                </a>
            @endif

            @if ($paginator->hasMorePages())
                @if ($livewire)
                    <button type="button" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled" class="relative ml-3 inline-flex items-center rounded-md border border-border px-4 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary">
                        {{ __('pagination.next') }}
                    </button>
                @else
                    <a href="{{ $paginator->nextPageUrl() }}" class="relative ml-3 inline-flex items-center rounded-md border border-border px-4 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary">
                        {{ __('pagination.next') }}
                    </a>
                @endif
            @else
                <span class="relative ml-3 inline-flex items-center rounded-md border border-border px-4 py-2 text-sm font-medium text-text-muted cursor-default leading-5 select-none">
                    {{ __('pagination.next') }}
                </span>
            @endif
        </div>

        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-text-muted">
                    {{ __('pagination.showing', [
                        'from' => $paginator->firstItem() ?? 0,
                        'to' => $paginator->lastItem() ?? 0,
                        'total' => $paginator->total(),
                    ]) }}
                </p>
            </div>

            <div>
                <span class="relative z-0 inline-flex rounded-md shadow-sm">
                    {{-- Previous Page Link --}}
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
                            <span class="relative inline-flex items-center rounded-l-md border border-border px-2 py-2 text-sm font-medium text-text-muted cursor-default leading-5 select-none" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @elseif ($livewire)
                        <button type="button" wire:click="previousPage('{{ $pageName }}')" wire:loading.attr="disabled" rel="prev" class="relative inline-flex items-center rounded-l-md border border-border px-2 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:z-10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary" aria-label="{{ __('pagination.previous') }}">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="relative inline-flex items-center rounded-l-md border border-border px-2 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:z-10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary" aria-label="{{ __('pagination.previous') }}">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @endif

                    {{-- Pagination Elements --}}
                    @foreach ($elements as $element)
                        {{-- "Three Dots" Separator --}}
                        @if (is_string($element))
                            <span aria-disabled="true">
                                <span class="relative -ml-px inline-flex items-center border border-border bg-white px-4 py-2 text-sm font-medium text-text-muted cursor-default leading-5 select-none">{{ $element }}</span>
                            </span>
                        @endif

                        {{-- Array Of Links --}}
                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page" @if ($livewire) wire:key="paginator-{{ $pageName }}-page{{ $page }}" @endif>
                                        <span class="relative -ml-px inline-flex items-center border border-brand-primary bg-brand-primary px-4 py-2 text-sm font-semibold text-white leading-5 cursor-default select-none">{{ $page }}</span>
                                    </span>
                                @elseif ($livewire)
                                    <button type="button" wire:key="paginator-{{ $pageName }}-page{{ $page }}" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" class="relative -ml-px inline-flex items-center border border-border bg-white px-4 py-2 text-sm font-medium text-text leading-5 hover:bg-brand-primary/10 focus:z-10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                        {{ $page }}
                                    </button>
                                @else
                                    <a href="{{ $url }}" class="relative -ml-px inline-flex items-center border border-border bg-white px-4 py-2 text-sm font-medium text-text leading-5 hover:bg-brand-primary/10 focus:z-10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary">
                                        {{ $page }}
                                    </a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next Page Link --}}
                    @if ($paginator->hasMorePages())
                        @if ($livewire)
                            <button type="button" wire:click="nextPage('{{ $pageName }}')" wire:loading.attr="disabled" rel="next" class="relative -ml-px inline-flex items-center rounded-r-md border border-border px-2 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:z-10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary" aria-label="{{ __('pagination.next') }}">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        @else
                            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="relative -ml-px inline-flex items-center rounded-r-md border border-border px-2 py-2 text-sm font-medium text-brand-primary leading-5 hover:bg-brand-primary/10 focus:z-10 focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-brand-primary" aria-label="{{ __('pagination.next') }}">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                </svg>
                            </a>
                        @endif
                    @else
                        <span aria-disabled="true" aria-label="{{ __('pagination.next') }}">
                            <span class="relative -ml-px inline-flex items-center rounded-r-md border border-border px-2 py-2 text-sm font-medium text-text-muted cursor-default leading-5 select-none" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @endif
                </span>
            </div>
        </div>
    </nav>
@endif
