@props(['items' => [], 'route' => null, 'params' => []])

@php
    // Auto-generate breadcrumbs if route provided
    if ($route && empty($items)) {
        $items = \App\Support\Seo\SeoHelper::breadcrumbs($route, $params);
    }

    // Fallback to current route if nothing provided
    if (empty($items)) {
        $currentRoute = Route::currentRouteName() ?? 'public.home';
        $items = \App\Support\Seo\SeoHelper::breadcrumbs($currentRoute, $params);
    }
@endphp

@if(!empty($items) && count($items) > 1)
    <nav aria-label="Breadcrumb" class="bg-surface border-b border-border px-4 py-3 sm:px-6">
        <div class="mx-auto max-w-7xl">
            <ol class="flex flex-wrap items-center gap-2 text-sm" itemscope itemtype="https://schema.org/BreadcrumbList">
                @foreach($items as $index => $item)
                    <li class="flex items-center gap-2" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                        @if($item['url'])
                            <a href="{{ $item['url'] }}"
                               class="text-text-muted hover:text-brand-primary transition-colors duration-200"
                               itemprop="item">
                                <span itemprop="name">{{ $item['label'] }}</span>
                            </a>
                            <meta itemprop="position" content="{{ $index + 1 }}">
                        @else
                            <span class="text-text font-medium" itemprop="name">{{ $item['label'] }}</span>
                            <meta itemprop="position" content="{{ $index + 1 }}">
                        @endif

                        @if(!$loop->last)
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-text-muted" aria-hidden="true">
                                <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" />
                            </svg>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    </nav>
@endif
