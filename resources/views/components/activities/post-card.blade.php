@props([
    'activity',       // App\Models\Activity
    'locale' => null, // string|null — falls back to app()->getLocale()
])

@php
    use App\Support\Activities\ActivityMedia;
    use App\Support\Settings\Settings;

    $locale   ??= app()->getLocale();
    $images     = ActivityMedia::images($activity);
    $tags       = ActivityMedia::tags($activity);
    $imgCount   = count($images);

    // Timestamp: event_date if set, else created_at
    $timestamp  = $activity->event_date ?? $activity->created_at;
    $timeCarbon = $timestamp instanceof \Illuminate\Support\Carbon
        ? $timestamp
        : \Illuminate\Support\Carbon::parse($timestamp);
    $timeFormatted = $timeCarbon->translatedFormat('M j, Y');
    $timeIso    = $timeCarbon->toDateString();

    // Org identity for header (FB-style author)
    $orgName    = Settings::get("org.name_{$locale}", Settings::get('org.name_en'));
    $logoUrl    = \App\Support\Theme\Theme::all()['theme.logo.primary_path'] ?? asset('icons/logo.png');

    // Title and description
    $title      = $locale === 'ne' && $activity->title_ne ? $activity->title_ne : $activity->title_en;
    $description = $locale === 'ne' && $activity->description_ne ? $activity->description_ne : $activity->description_en;

    // Category
    $category   = $activity->category;
    $categoryName = $category
        ? ($locale === 'ne' && $category->name_ne ? $category->name_ne : $category->name_en)
        : null;

    // Tags (participants) — Facebook-style "with A, B and N others"
    $tagCount   = count($tags);

    // Unique group key for lightbox so multiple cards on the same page don't mix
    $lightboxGroup = 'act-' . $activity->id;
@endphp

<article class="fb-post-card bg-white rounded-2xl shadow-md overflow-hidden border border-border transition-shadow duration-300 hover:shadow-xl" data-activity-id="{{ $activity->id }}">

    {{-- Post header: avatar + org name + timestamp + category badge --}}
    <div class="flex items-start gap-3 px-4 pt-4 pb-3">
        {{-- Org avatar / logo --}}
        <a href="{{ route('public.activities.show', $activity->slug) }}" class="shrink-0" aria-label="{{ $orgName }}">
            <img src="{{ $logoUrl }}"
                 alt="{{ $orgName }}"
                 class="h-11 w-11 rounded-full object-cover border border-border bg-surface ring-2 ring-white"
                 loading="lazy">
        </a>

        <div class="flex-1 min-w-0">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                <span class="font-semibold text-text text-sm leading-tight">{{ $orgName }}</span>
                @if ($categoryName)
                    <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-brand-primary">
                        {{ $categoryName }}
                    </span>
                @endif
            </div>
            <div class="flex items-center gap-1 mt-0.5">
                <time datetime="{{ $timeIso }}" class="text-xs text-text-muted">{{ $timeFormatted }}</time>
                {{-- Small globe icon to signal public post --}}
                <svg class="h-3 w-3 text-text-muted" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM4.332 8.027a6.012 6.012 0 011.912-2.706C6.512 5.73 6.974 6 7.5 6A1.5 1.5 0 019 7.5V8a2 2 0 004 0 2 2 0 011.523-1.943A5.977 5.977 0 0116 10c0 .34-.028.675-.083 1H15a2 2 0 00-2 2v2.197A5.973 5.973 0 0110 16v-2a2 2 0 00-2-2 2 2 0 01-2-2 2 2 0 00-1.668-1.973z" clip-rule="evenodd"/>
                </svg>
            </div>
        </div>
    </div>

    {{-- Post body: title + description --}}
    <div class="px-4 pb-3">
        <h2 class="font-bold text-text text-base leading-snug">
            <a href="{{ route('public.activities.show', $activity->slug) }}" class="hover:text-brand-primary transition-colors duration-200">
                {{ $title }}
            </a>
        </h2>
        @if ($description)
            {{-- clean() (mews/purifier) preserves safe formatting AND sanitizes (XSS-safe);
                 line-clamp-3 keeps the feed card compact. --}}
            <div class="prose prose-sm mt-1.5 max-w-none text-text-muted leading-relaxed line-clamp-3">
                {!! clean($description) !!}
            </div>
        @endif
    </div>

    {{-- Photo mosaic — CSS-grid layout driven by image count --}}
    @if ($imgCount > 0)
        @php
            // Clamp display to 4 tiles; the 4th shows "+N" overlay when total > 4
            $displayImages = array_slice($images, 0, 4);
            $extraCount    = max(0, $imgCount - 4);
        @endphp
        <div
            class="fb-mosaic w-full overflow-hidden"
            data-count="{{ $imgCount }}"
            data-lightbox-group="{{ $lightboxGroup }}"
        >
            {{-- 1 image: full-width --}}
            @if ($imgCount === 1)
                <div class="mosaic-1">
                    @include('components.activities._tile', ['img' => $images[0], 'idx' => 0, 'group' => $lightboxGroup, 'extra' => 0])
                </div>

            {{-- 2 images: two equal columns --}}
            @elseif ($imgCount === 2)
                <div class="mosaic-2">
                    @foreach ($displayImages as $idx => $img)
                        @include('components.activities._tile', ['img' => $img, 'idx' => $idx, 'group' => $lightboxGroup, 'extra' => 0])
                    @endforeach
                </div>

            {{-- 3 images: one large left + two stacked right --}}
            @elseif ($imgCount === 3)
                <div class="mosaic-3">
                    @include('components.activities._tile', ['img' => $images[0], 'idx' => 0, 'group' => $lightboxGroup, 'extra' => 0, 'large' => true])
                    <div class="mosaic-3-stack">
                        @include('components.activities._tile', ['img' => $images[1], 'idx' => 1, 'group' => $lightboxGroup, 'extra' => 0])
                        @include('components.activities._tile', ['img' => $images[2], 'idx' => 2, 'group' => $lightboxGroup, 'extra' => 0])
                    </div>
                </div>

            {{-- 4+ images: 2x2 grid, 4th tile may show "+N" overlay --}}
            @else
                <div class="mosaic-4">
                    @foreach ($displayImages as $idx => $img)
                        @include('components.activities._tile', [
                            'img'   => $img,
                            'idx'   => $idx,
                            'group' => $lightboxGroup,
                            'extra' => ($idx === 3) ? $extraCount : 0,
                        ])
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Inline styles for the mosaic grids (NOT @push('head') — head flushes before body).
             @once so a feed of many cards emits the shared CSS exactly one time. --}}
        @once
        <style>
            .fb-mosaic { background: #f0f2f5; }
            .mosaic-1 { display: block; }
            .mosaic-1 .mosaic-tile { aspect-ratio: 16/9; }
            .mosaic-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 2px; }
            .mosaic-2 .mosaic-tile { aspect-ratio: 1/1; }
            .mosaic-3 { display: grid; grid-template-columns: 1fr 1fr; gap: 2px; }
            .mosaic-3-stack { display: grid; grid-template-rows: 1fr 1fr; gap: 2px; }
            .mosaic-3 .mosaic-tile { aspect-ratio: 1/1; }
            .mosaic-3 .mosaic-tile.mosaic-tile-large { aspect-ratio: auto; height: 100%; }
            .mosaic-4 { display: grid; grid-template-columns: 1fr 1fr; gap: 2px; }
            .mosaic-4 .mosaic-tile { aspect-ratio: 1/1; }
            .mosaic-tile { position: relative; overflow: hidden; cursor: pointer; }
            .mosaic-tile img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform 0.3s ease; }
            .mosaic-tile:hover img { transform: scale(1.04); }
            .mosaic-tile-overlay { position: absolute; inset: 0; background: rgba(0,0,0,0.45); display: flex; align-items: center; justify-content: center; }
            .mosaic-tile-overlay span { color: #fff; font-size: 1.75rem; font-weight: 700; line-height: 1; }
            @media (max-width: 480px) {
                .mosaic-2, .mosaic-4 { grid-template-columns: 1fr 1fr; }
                .mosaic-3 { grid-template-columns: 1fr 1fr; }
            }
        </style>
        @endonce
    @endif

    {{-- Full gallery JSON for lightbox (all images, not just the 4 visible tiles) --}}
    @if ($imgCount > 0)
        <script type="application/json" data-activity-gallery="{{ $lightboxGroup }}">{!! json_encode(array_values(array_map(fn($img) => ['url' => $img['url'], 'caption' => $img['caption'] ?? ''], $images)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    @endif

    {{-- Tag line: "with A, B and N others" --}}
    @if ($tagCount > 0)
        <div class="px-4 pt-2 pb-1 text-xs text-text-muted">
            {{ __('activities.with') }}
            @foreach ($tags as $i => $tag)
                @if ($i < 2)
                    @if ($tag['member_id'])
                        <a href="{{ route('public.members.show', $tag['member_id']) }}" class="font-semibold text-text hover:text-brand-primary hover:underline">{{ $tag['name'] }}</a>
                    @else
                        <strong class="font-semibold text-text">{{ $tag['name'] }}</strong>
                    @endif
                    @if ($i === 0 && $tagCount >= 2), @endif
                @endif
            @endforeach
            @if ($tagCount > 2)
                {{ $tagCount - 2 === 1 ? __('activities.and_one_other') : __('activities.and_n_others', ['count' => $tagCount - 2]) }}
            @endif
        </div>
    @endif

    {{-- Footer: view link --}}
    <div class="border-t border-border px-4 py-2.5 flex items-center justify-between">
        <a href="{{ route('public.activities.show', $activity->slug) }}"
           class="text-sm font-semibold text-brand-primary hover:text-brand-primary/80 transition-colors duration-200 inline-flex items-center gap-1">
            {{ __('activities.view_details') }}
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
            </svg>
        </a>
    </div>

</article>
