@extends('layouts.public')

@section('title', __('nav.public.members'))

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('members.hero.title') }}</h1>
            <p class="mt-2 text-base text-text-muted">{{ __('members.hero.description') }}</p>
        </div>
    </section>

    @php
        // Map a curated type's color_token to a card/avatar style bundle. Falls
        // back to brand-primary for an unknown/empty token. Mirrors the
        // membership-group $styleVariants palette below for visual consistency.
        $curatedVariants = [
            'brand-primary' => [
                'tab' => 'border-brand-primary/40 text-brand-primary hover:bg-brand-primary/10',
                'accent' => 'bg-brand-primary',
                'avatar' => 'from-brand-primary/10 via-white to-brand-secondary/10 text-brand-primary',
                'label' => 'text-brand-primary',
            ],
            'brand-secondary' => [
                'tab' => 'border-brand-secondary/40 text-brand-secondary hover:bg-brand-secondary/10',
                'accent' => 'bg-brand-secondary',
                'avatar' => 'from-brand-secondary/10 via-white to-brand-primary/10 text-brand-secondary',
                'label' => 'text-brand-secondary',
            ],
            'brand-accent' => [
                'tab' => 'border-brand-accent/40 text-brand-accent hover:bg-brand-accent/10',
                'accent' => 'bg-brand-accent',
                'avatar' => 'from-brand-accent/10 via-white to-brand-primary/10 text-brand-accent',
                'label' => 'text-brand-accent',
            ],
            'brand-neutral' => [
                'tab' => 'border-border text-text hover:bg-surface',
                'accent' => 'bg-brand-primary/70',
                'avatar' => 'from-surface via-white to-surface text-text',
                'label' => 'text-text',
            ],
        ];

        // Resolve the human-facing "name" field per entry (first public field,
        // by convention the most prominent one). Used as the card heading.
        $primaryFieldSlug = fn (array $section) => $section['fields'][0]['slug'] ?? null;

        // Resolve a "role / position / title" value for the card subtitle.
        // Heuristic: among the public fields, pick the one whose slug or label
        // looks like a role/title/position/designation, preferring the variant
        // for the current locale (e.g. role_title_ne in Nepali, role_title_en in
        // English) and falling back to any non-empty role field. Returns null
        // when the type has no role-like field (then no subtitle is shown).
        $roleValue = function (array $section, array $entry) {
            $locale = app()->getLocale();
            $roleFields = array_values(array_filter($section['fields'], function (array $field): bool {
                $haystack = mb_strtolower(($field['slug'] ?? '').' '.($field['label'] ?? ''));

                return (bool) preg_match('/role|title|position|designation|post|पद|भूमिका/u', $haystack);
            }));

            if ($roleFields === []) {
                return null;
            }

            $preferred = null;
            foreach ($roleFields as $field) {
                if (str_ends_with((string) $field['slug'], '_'.$locale)) {
                    $preferred = $field;
                    break;
                }
            }
            $preferred ??= $roleFields[0];

            $value = $entry['values'][$preferred['slug']] ?? null;
            if (! is_string($value) || $value === '') {
                foreach ($roleFields as $field) {
                    $candidate = $entry['values'][$field['slug']] ?? null;
                    if (is_string($candidate) && $candidate !== '') {
                        $value = $candidate;
                        break;
                    }
                }
            }

            return is_string($value) && $value !== '' ? $value : null;
        };
    @endphp

    {{-- Type navigation — plain anchor links (no Alpine). A tiny vanilla-JS
         scroll-spy in @push('scripts') highlights the active section; without JS
         the links still jump to each anchor (graceful degradation). --}}
    @if (! empty($curatedSections) || ! empty($membershipGroups))
        <nav data-member-nav aria-label="{{ __('members.nav.aria_label') }}" style="top: var(--header-height, 0px)" class="sticky z-20 border-b border-border bg-white/90 backdrop-blur supports-[backdrop-filter]:bg-white/70">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-4 py-3 sm:px-6 lg:px-8">
                @foreach ($curatedSections as $section)
                    @php $variant = $curatedVariants[$section['color_token']] ?? $curatedVariants['brand-primary']; @endphp
                    <a href="#type-{{ $section['slug'] }}"
                       data-member-nav-link="type-{{ $section['slug'] }}"
                       class="rounded-full border bg-white px-4 py-1.5 text-sm font-semibold transition {{ $variant['tab'] }}">
                        {{ $section['name'] ?: __('members.nav.unnamed_type') }}
                    </a>
                @endforeach
                @if (! empty($membershipGroups))
                    <a href="#type-directory"
                       data-member-nav-link="type-directory"
                       class="rounded-full border border-border bg-white px-4 py-1.5 text-sm font-semibold text-text transition hover:bg-surface">
                        {{ __('members.sections.directory') }}
                    </a>
                @endif
            </div>
        </nav>
    @endif

    {{-- Curated member types — board, founding, and any new configurable type.
         Each renders its published entries; empty types are already filtered out
         by the service so there is no empty section to show. --}}
    @foreach ($curatedSections as $section)
        @php
            $variant = $curatedVariants[$section['color_token']] ?? $curatedVariants['brand-primary'];
            $nameSlug = $primaryFieldSlug($section);
            $isOddSection = $loop->iteration % 2 === 0;
        @endphp
        <section id="type-{{ $section['slug'] }}" class="relative px-3 py-8 sm:px-6 sm:py-12 lg:px-8 {{ $isOddSection ? 'bg-surface' : 'bg-white' }}">
            <div class="absolute right-0 top-0 h-96 w-96 -translate-y-1/2 translate-x-1/2 rounded-full bg-brand-primary/5 blur-3xl"></div>
            <div class="relative mx-auto max-w-7xl">
                <div class="mb-10 flex items-end justify-between gap-4">
                    <div>
                        <h2 class="section-title text-left">{{ $section['name'] ?: __('members.nav.unnamed_type') }}</h2>
                        <p class="mt-2 text-sm text-text-muted">{{ trans_choice('nav.public.count_members', count($section['entries']), ['count' => count($section['entries'])]) }}</p>
                    </div>
                </div>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($section['entries'] as $entry)
                        @php
                            $primaryName = $nameSlug ? ($entry['values'][$nameSlug] ?? null) : null;
                            $primaryName = is_string($primaryName) && $primaryName !== '' ? $primaryName : __('members.directory.not_provided');
                        @endphp
                        <article class="group flex h-full flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg">
                            <div class="relative aspect-square w-full overflow-hidden bg-gradient-to-br {{ $variant['avatar'] }}">
                                @if (! empty($entry['photo_url']))
                                    <img src="{{ $entry['photo_url'] }}" alt="{{ $primaryName }}" loading="lazy"
                                        data-lightbox-src="{{ $entry['photo_url'] }}" data-lightbox-alt="{{ $primaryName }}"
                                        role="button" tabindex="0" aria-label="{{ __('common.view_image') }}"
                                        class="h-full w-full cursor-zoom-in object-cover transition-transform duration-500 group-hover:scale-105">
                                @else
                                    {{-- On-brand initials placeholder (not the alcohol stock image).
                                         aria-hidden: the <h3> name below is the accessible label. --}}
                                    <div aria-hidden="true" class="flex h-full w-full items-center justify-center text-4xl font-bold">
                                        {{ \Illuminate\Support\Str::of($primaryName)->substr(0, 2)->upper() }}
                                    </div>
                                @endif
                            </div>
                            {{-- Body shows the member name + their role/position only (no
                                 address/phone label rows). Slim, centered, vertically balanced
                                 so cards keep a consistent height alongside the square photo. --}}
                            @php $primaryRole = $roleValue($section, $entry); @endphp
                            <div class="flex flex-1 flex-col items-center justify-center gap-0.5 px-5 py-4">
                                <h3 class="text-center text-base font-semibold text-text">{{ $primaryName }}</h3>
                                @if ($primaryRole)
                                    <p class="text-center text-sm font-medium {{ $variant['label'] }}">{{ $primaryRole }}</p>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endforeach

    {{-- Members Directory — only rendered when there are membership groups; the
         nav link above is already gated the same way. --}}
    @if (! empty($membershipGroups))
    <section id="type-directory" class="relative bg-surface px-3 py-8 sm:px-6 sm:py-12 lg:px-8">
        {{-- Decorative Element --}}
        <div class="absolute left-0 bottom-0 h-96 w-96 -translate-x-1/2 translate-y-1/2 rounded-full bg-brand-accent/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-7xl space-y-10">
            <div class="flex items-center justify-between gap-4">
                <h2 class="section-title text-left">{{ __('members.sections.directory') }}</h2>
                <span class="text-sm text-text-muted">{{ __('nav.public.directory_updated') }}</span>
            </div>
            @php
                $styleVariants = [
                    'brand-primary' => [
                        'card' => 'border-brand-primary/40 shadow-brand-primary/10',
                        'indicator' => 'bg-brand-primary',
                        'badge' => 'bg-brand-primary/10 text-brand-primary',
                        'avatar_ring' => 'ring-2 ring-brand-primary/40',
                    ],
                    'brand-secondary' => [
                        'card' => 'border-brand-secondary/40 shadow-brand-secondary/10',
                        'indicator' => 'bg-brand-secondary',
                        'badge' => 'bg-brand-secondary/10 text-brand-secondary',
                        'avatar_ring' => 'ring-2 ring-brand-secondary/40',
                    ],
                    'brand-accent' => [
                        'card' => 'border-brand-accent/40 shadow-brand-accent/10',
                        'indicator' => 'bg-brand-accent',
                        'badge' => 'bg-brand-accent/10 text-brand-accent',
                        'avatar_ring' => 'ring-2 ring-brand-accent/40',
                    ],
                    'brand-neutral' => [
                        'card' => 'border-border shadow-brand-primary/5',
                        'indicator' => 'bg-brand-primary/70',
                        'badge' => 'bg-surface text-text',
                        'avatar_ring' => 'ring-2 ring-border',
                    ],
                ];
            @endphp
            @forelse ($membershipGroups as $group)
                @php
                    /** @var \Illuminate\Support\Collection $members */
                    $members = $group['members'];
                    $perPage = $group['per_page'] ?? 20;
                    $pageKey = $group['page_name'] ?? ('page_'.$group['type_id']);
                    $total = $group['member_count'] ?? $members->count();
                    $totalPages = $group['total_pages'] ?? max(1, (int) ceil(max(1, $total) / $perPage));
                    $currentPage = max(1, min($totalPages, (int) request()->query($pageKey, 1)));
                    $items = $members->slice(($currentPage - 1) * $perPage, $perPage)->values();
                    $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
                        $items,
                        $total,
                        $perPage,
                        $currentPage,
                        [
                            'path' => request()->url(),
                            'pageName' => $pageKey,
                            'query' => request()->query(),
                        ]
                    );
                    $styleToken = $group['style_token'] ?? 'brand-primary';
                    $variant = $styleVariants[$styleToken] ?? $styleVariants['brand-primary'];
                    $hasRecords = $paginator->total() > 0;
                @endphp

                <section aria-labelledby="group-heading-{{ $group['type_id'] }}" class="card overflow-hidden border border-border shadow-sm transition-shadow duration-300 hover:shadow-md {{ $variant['card'] }}">
                    <div class="relative border-b border-border bg-surface px-6 py-4">
                        <div class="absolute inset-x-0 top-0 h-1 {{ $variant['indicator'] }}"></div>
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                            <h3 id="group-heading-{{ $group['type_id'] }}" class="font-display text-xl font-bold text-text">{{ $group['type_name'] ?: __('members.nav.unnamed_type') }}</h3>
                            <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-wide {{ $variant['badge'] }}">
                                {{ trans_choice('members.directory.count', $total, ['count' => $total]) }}
                            </span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table aria-labelledby="group-heading-{{ $group['type_id'] }}" class="admin-table--cards min-w-full divide-y divide-border">
                            <thead class="bg-surface">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider text-text">{{ __('members.directory.table.member_name') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border bg-white">
                                @foreach ($items as $member)
                                    <tr class="transition-colors hover:bg-surface">
                                        <td data-label="{{ __('members.directory.table.member_name') }}" class="px-6 py-4 text-sm text-text">
                                            <div class="flex items-center gap-3">
                                                <x-public.member-avatar
                                                    :name="$member['name'] ?? __('members.directory.not_provided')"
                                                    :photo-url="$member['photo_url'] ?? null"
                                                    :has-photo="$member['has_custom_photo'] ?? false"
                                                    :ring-class="$variant['avatar_ring'] ?? ''"
                                                />
                                                <div class="min-w-0">
                                                    @if (isset($member['id']))
                                                        <a href="{{ route('public.members.show', $member['id']) }}"
                                                           class="font-semibold text-brand-primary hover:underline">{{ $member['name'] ?? __('members.directory.not_provided') }}</a>
                                                    @else
                                                        <p class="font-semibold text-text">{{ $member['name'] ?? '—' }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                @if ($items->isEmpty())
                                    <tr>
                                        <td colspan="3" class="px-6 py-12 text-center text-sm text-text-muted">
                                            {{ __('members.directory.table_empty') }}
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                    <div class="flex flex-col gap-3 border-t border-border bg-surface px-6 py-4 text-sm text-text-muted sm:flex-row sm:items-center sm:justify-between">
                        <span>
                            @if ($hasRecords)
                                {{ __('pagination.showing', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}
                            @else
                                {{ __('members.directory.table_empty') }}
                            @endif
                        </span>
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                            @if ($paginator->onFirstPage())
                                <span role="button" tabindex="-1" class="cursor-not-allowed rounded-lg border border-border bg-white px-4 py-2 text-sm text-text-muted" aria-disabled="true">{{ __('pagination.previous') }}</span>
                            @else
                                <a href="{{ $paginator->previousPageUrl() }}" class="rounded-lg border border-border bg-white px-4 py-2 text-sm font-semibold text-brand-primary transition hover:border-brand-primary hover:bg-brand-primary hover:text-white">{{ __('pagination.previous') }}</a>
                            @endif

                            @if ($paginator->lastPage() > 1)
                                @php
                                    // Windowed pagination: always show page 1 + last page, plus
                                    // current ± 2. Collect the visible page numbers, then walk the
                                    // sorted list inserting an ellipsis marker (0) wherever there is
                                    // a gap. Keeps the control compact for large member counts.
                                    $lastPage = $paginator->lastPage();
                                    $current = $paginator->currentPage();
                                    $window = collect(range(max(1, $current - 2), min($lastPage, $current + 2)))
                                        ->push(1)
                                        ->push($lastPage)
                                        ->unique()
                                        ->sort()
                                        ->values();
                                    $pageElements = [];
                                    $previous = 0;
                                    foreach ($window as $page) {
                                        if ($previous !== 0 && $page - $previous > 1) {
                                            $pageElements[] = '...';
                                        }
                                        $pageElements[] = $page;
                                        $previous = $page;
                                    }
                                @endphp
                                <div class="flex items-center gap-1">
                                    @foreach ($pageElements as $page)
                                        @if ($page === '...')
                                            <span aria-hidden="true" class="px-2 py-1 text-sm text-text-muted">&hellip;</span>
                                        @else
                                            @php $isCurrent = $page === $paginator->currentPage(); @endphp
                                            <a
                                                href="{{ $paginator->url($page) }}"
                                                @if ($isCurrent) aria-current="page" @endif
                                                class="rounded-lg px-3 py-1 text-sm font-semibold transition {{ $isCurrent ? 'bg-brand-primary text-white shadow shadow-brand-primary/30' : 'border border-border bg-white text-text hover:border-brand-primary hover:text-brand-primary' }}"
                                            >
                                                {{ $page }}
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            @if ($paginator->hasMorePages())
                                <a href="{{ $paginator->nextPageUrl() }}" class="rounded-lg border border-border bg-white px-4 py-2 text-sm font-semibold text-brand-primary transition hover:border-brand-primary hover:bg-brand-primary hover:text-white">{{ __('pagination.next') }}</a>
                            @else
                                <span role="button" tabindex="-1" class="cursor-not-allowed rounded-lg border border-border bg-white px-4 py-2 text-sm text-text-muted" aria-disabled="true">{{ __('pagination.next') }}</span>
                            @endif
                        </div>
                    </div>
                </section>
            @empty
                <div class="rounded-xl border-2 border-dashed border-border bg-white p-12 text-center text-sm text-text-muted">
                    {{ __('members.directory.empty') }}
                </div>
            @endforelse
        </div>
    </section>
    @endif
@endsection

@push('scripts')
    {{-- Member-type nav scroll-spy. Plain vanilla JS (public pages have NO
         Alpine). Highlights the nav link whose section is in view via
         IntersectionObserver; smooths anchor jumps. Degrades gracefully — with
         JS off, the anchor links still work and sections still render. --}}
    <script>
        (function () {
            var nav = document.querySelector('[data-member-nav]');
            if (!nav) {
                return;
            }

            var links = Array.prototype.slice.call(nav.querySelectorAll('[data-member-nav-link]'));
            if (!links.length) {
                return;
            }

            var byId = {};
            links.forEach(function (link) {
                byId[link.getAttribute('data-member-nav-link')] = link;
            });

            var activeClass = 'is-active';

            function setActive(id) {
                links.forEach(function (link) {
                    var on = link.getAttribute('data-member-nav-link') === id;
                    link.classList.toggle(activeClass, on);
                    link.classList.toggle('ring-2', on);
                    link.classList.toggle('ring-current', on);
                    if (on) {
                        link.setAttribute('aria-current', 'location');
                    } else {
                        link.removeAttribute('aria-current');
                    }
                });
            }

            if ('IntersectionObserver' in window) {
                var observer = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        if (entry.isIntersecting && byId[entry.target.id]) {
                            setActive(entry.target.id);
                        }
                    });
                }, { rootMargin: '-30% 0px -60% 0px', threshold: 0 });

                links.forEach(function (link) {
                    var section = document.getElementById(link.getAttribute('data-member-nav-link'));
                    if (section) {
                        observer.observe(section);
                    }
                });
            }
        })();
    </script>
@endpush
