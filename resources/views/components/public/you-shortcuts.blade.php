{{-- Member shortcut grid for the /you page. Reads the gated MemberShortcuts
     SSOT and renders icon tiles: 3-up on mobile, 6-up on desktop. Tokens only.
     Renders nothing for guests / when no shortcut is available. --}}
@php
    $items = \App\Support\Members\MemberShortcuts::for(auth()->guard('web')->user());
@endphp

@if (! empty($items))
    <nav aria-label="{{ __('nav.you.menu') }}" class="px-4 sm:px-6">
        <ul class="grid grid-cols-3 gap-3 sm:grid-cols-6">
            @foreach ($items as $item)
                <li>
                    {{-- data-you-shortcut pins WHICH tiles exist. The Profile tile
                         was removed when the profile moved into /you itself; a test
                         asserts this attribute is present for `notifications` and
                         absent for `profile`, because "the grid rendered" would stay
                         green either way. --}}
                    <a
                        href="{{ route($item['route'], $item['params'] ?? []) }}"
                        data-you-shortcut="{{ $item['key'] }}"
                        class="relative flex flex-col items-center gap-2 rounded-2xl border border-border bg-surface-alt px-2 py-4 text-center transition hover:-translate-y-0.5 hover:border-brand-primary/40"
                    >
                        @if (! empty($item['badge']))
                            <span class="absolute right-2 top-2 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-primary px-1 text-[10px] font-bold text-white">
                                {{ $item['badge'] > 99 ? '99+' : $item['badge'] }}
                            </span>
                        @endif
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-primary/10 text-brand-primary">
                            <x-public.you-icon :name="$item['icon']" class="h-6 w-6" />
                        </span>
                        <span class="text-xs font-semibold text-text">{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
