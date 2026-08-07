@props([
    'cover' => null,
    'avatar' => null,
    'avatarShape' => 'circle',
    'name' => '',
    'breadcrumbs' => [],
])

@php
    $avatarRadius = $avatarShape === 'circle' ? 'rounded-full' : 'rounded-2xl';
    $initial = \Illuminate\Support\Str::of((string) $name)->trim()->substr(0, 1)->upper();
@endphp

<div class="mx-auto max-w-4xl px-4">
    @if (! empty($breadcrumbs))
        <nav aria-label="Breadcrumb" class="py-4">
            <ol class="flex flex-wrap items-center gap-2 text-sm text-text-muted" itemscope itemtype="https://schema.org/BreadcrumbList">
                @foreach ($breadcrumbs as $crumb)
                    <li class="flex items-center gap-2" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                        @if (! empty($crumb['url']) && ! $loop->last)
                            <a href="{{ $crumb['url'] }}" class="transition hover:text-brand-primary" itemprop="item">
                                <span itemprop="name">{{ $crumb['label'] }}</span>
                            </a>
                            <meta itemprop="position" content="{{ $loop->iteration }}">
                            <span aria-hidden="true" class="text-text-muted/60">/</span>
                        @else
                            <span class="font-medium text-text" aria-current="page" itemprop="name">{{ $crumb['label'] }}</span>
                            <meta itemprop="position" content="{{ $loop->iteration }}">
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
    @endif

    <div class="card overflow-hidden border border-border">
        <div class="h-44 w-full sm:h-60 @if (! $cover) bg-gradient-to-br from-brand-primary to-brand-secondary @else bg-cover bg-center @endif"
             @if ($cover) style="background-image: url('{{ $cover }}')" @endif
             role="img" aria-label="{{ $name }}"></div>

        <div class="px-5 pb-5 sm:px-7 sm:pb-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-end">
                    @if ($avatar)
                        <img src="{{ $avatar }}" alt="{{ $name }}"
                             class="-mt-14 h-28 w-28 border-4 border-white bg-white object-cover shadow-md sm:-mt-16 sm:h-32 sm:w-32 {{ $avatarRadius }}">
                    @else
                        <div class="-mt-14 flex h-28 w-28 items-center justify-center border-4 border-white bg-brand-primary text-4xl font-bold text-white shadow-md sm:-mt-16 sm:h-32 sm:w-32 {{ $avatarRadius }}">
                            {{ $initial }}
                        </div>
                    @endif
                    <div class="pb-1">
                        <h1 class="text-2xl font-bold text-text sm:text-3xl">{{ $name }}</h1>
                        @isset($subtitle)
                            <div class="mt-1 text-sm">{{ $subtitle }}</div>
                        @endisset
                    </div>
                </div>
                @isset($actions)
                    <div class="flex flex-wrap gap-2 pb-1">{{ $actions }}</div>
                @endisset
            </div>
            @isset($meta)
                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-border pt-4 text-sm text-text-muted">{{ $meta }}</div>
            @endisset
        </div>
    </div>
</div>
