{{-- data-public-footer: stable hook for the tests that assert this footer is
     present on the public visitor site and ABSENT inside the /you app shell
     (layouts/you.blade.php). Marker only — no styling attached. --}}
<footer data-public-footer class="text-white" style="background-color: #1f1108;">
    <div class="px-4 sm:px-6 lg:px-8 xl:px-16 2xl:px-24">
        <!-- Main Footer Content -->
        <div class="grid gap-10 py-12 md:grid-cols-2 lg:grid-cols-4 lg:py-16">
            <!-- Brand Section -->
            <div class="space-y-5 lg:col-span-1">
                {{-- Logo: mirrors the top nav exactly — same source
                     (theme.logo.primary_path, passed as $logoUrl) and the same
                     height-capped box sized by the active navbar variant
                     ($logoHeightClass) × the tenant logo ratio
                     (var(--logo-aspect-ratio), set on :root in the public
                     layout). object-contain keeps the ratio-cropped logo
                     undistorted. --}}
                <div class="overflow-hidden {{ $logoHeightClass }}" style="aspect-ratio: var(--logo-aspect-ratio, 2 / 1);">
                    <img src="{{ $logoUrl }}" alt="{{ $orgName }}" class="h-full w-full object-contain">
                </div>
                <p class="text-sm leading-relaxed text-slate-400">
                    {{ __('footer.tagline', ['name' => $orgName]) }}
                </p>
            </div>

            <!-- Contact Info -->
            @if ($address || $contactNumbers || $email)
                <div class="space-y-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-white">{{ __('footer.get_in_touch') }}</h3>
                    <div class="space-y-3 text-sm text-slate-400">
                        @if ($address)
                            <div class="flex items-start gap-2">
                                <svg class="h-5 w-5 flex-shrink-0 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd" />
                                </svg>
                                <span>{{ $address }}</span>
                            </div>
                        @endif

                        @foreach ($contactNumbers as $number)
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $number) }}" class="flex items-center gap-2 hover:text-white">
                                <svg class="h-5 w-5 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z"></path>
                                </svg>
                                <span>{{ $number }}</span>
                            </a>
                        @endforeach

                        @if ($email)
                            <a href="mailto:{{ $email }}" class="flex items-center gap-2 hover:text-white">
                                <svg class="h-5 w-5 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"></path>
                                    <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"></path>
                                </svg>
                                <span>{{ $email }}</span>
                            </a>
                        @endif
                    </div>
                </div>
            @endif

            <!-- Quick Links -->
            <div class="space-y-4">
                <h3 class="text-sm font-bold uppercase tracking-wider text-white">{{ __('nav.public.quick_links') }}</h3>
                <ul class="space-y-2 text-sm">
                    @foreach ($quickLinks as $link)
                        <li>
                            <a href="{{ $link['href'] }}" class="text-slate-400 transition-colors hover:text-white">
                                {{ $link['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            <!-- Social Links -->
            <div class="space-y-4">
                <h3 class="text-sm font-bold uppercase tracking-wider text-white">{{ __('nav.public.follow_us') }}</h3>
                <p class="text-sm text-slate-400">{{ __('footer.social_tagline') }}</p>
                <div class="flex flex-col gap-2">
                    @foreach ($socialLinks as $network => $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="group flex items-center gap-3 text-sm text-slate-400 transition-colors hover:text-white">
                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-800 transition-colors group-hover:bg-brand-primary">
                                @switch($network)
                                    @case('facebook')
                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5h-3.808c-3.596 0-5.192 1.583-5.192 4.615v3.385z"/>
                                        </svg>
                                    @break
                                    @case('instagram')
                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                                        </svg>
                                    @break
                                    @case('youtube')
                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M19.615 3.184c-3.604-.246-11.631-.245-15.23 0-3.897.266-4.356 2.62-4.385 8.816.029 6.185.484 8.549 4.385 8.816 3.6.245 11.626.246 15.23 0 3.897-.266 4.356-2.62 4.385-8.816-.029-6.185-.484-8.549-4.385-8.816zm-10.615 12.816v-8l8 3.993-8 4.007z"/>
                                        </svg>
                                    @break
                                    @case('x')
                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>
                                        </svg>
                                    @break
                                    @case('tiktok')
                                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M19.59 6.69a4.83 4.83 0 01-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 01-5.2 1.74 2.89 2.89 0 012.31-4.64 2.93 2.93 0 01.88.13V9.4a6.84 6.84 0 00-1-.05A6.33 6.33 0 005 20.1a6.34 6.34 0 0010.86-4.43v-7a8.16 8.16 0 004.77 1.52v-3.4a4.85 4.85 0 01-1-.1z"/>
                                        </svg>
                                    @break
                                @endswitch
                            </span>
                            <span class="capitalize">{{ $network }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Associates (in-footer placement) -->
        @php
            // Fetch once here; pass into the block as :items so it skips its own query.
            $footerAssociates = \App\Support\Content\HomePageRepository::associatesForPlacement('in_footer', app()->getLocale());
        @endphp
        @if (! empty($footerAssociates))
            <div class="border-t border-white/10 py-8">
                <x-public.associates-block placement="in_footer" variant="footer" :items="$footerAssociates" />
            </div>
        @endif

        <!-- Bottom Bar -->
        <div class="border-t border-white/10 py-8">
            <div class="flex flex-col items-center justify-between gap-4 md:flex-row">
                <div class="flex flex-col items-center gap-2 text-center md:flex-row md:gap-4 md:text-left">
                    <p class="text-sm text-white/60">
                        {{ __('nav.footer_copyright', ['year' => now()->year, 'name' => $orgName]) }}
                    </p>
                    <span class="hidden text-white/30 md:inline">•</span>
                    <p class="text-xs text-white/40">
                        {{ __('footer.powered_by') }}
                    </p>
                </div>
                {{-- Legal links as evenly-aligned chips: a 2-col grid on mobile keeps
                     them straight under each other; bordered with a hover lift so each
                     reads as a discrete tappable target. --}}
                <div class="grid w-full grid-cols-2 gap-2.5 sm:flex sm:w-auto sm:flex-wrap sm:justify-center sm:gap-3">
                    <a href="{{ route('public.legal.privacy-policy') }}" class="group flex items-center justify-center gap-1.5 rounded-lg border border-white/15 px-3 py-2 text-xs font-medium text-white/70 transition-all duration-300 hover:border-white/40 hover:bg-white/5 hover:text-white">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 transition-transform duration-300 group-hover:scale-110">
                            <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" />
                        </svg>
                        {{ __('nav.public.privacy') }}
                    </a>
                    <a href="{{ route('public.legal.terms-and-conditions') }}" class="group flex items-center justify-center gap-1.5 rounded-lg border border-white/15 px-3 py-2 text-xs font-medium text-white/70 transition-all duration-300 hover:border-white/40 hover:bg-white/5 hover:text-white">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 transition-transform duration-300 group-hover:scale-110">
                            <path fill-rule="evenodd" d="M4.5 2A1.5 1.5 0 003 3.5v13A1.5 1.5 0 004.5 18h11a1.5 1.5 0 001.5-1.5V7.621a1.5 1.5 0 00-.44-1.06l-4.12-4.122A1.5 1.5 0 0011.378 2H4.5zm2.25 8.5a.75.75 0 000 1.5h6.5a.75.75 0 000-1.5h-6.5zm0 3a.75.75 0 000 1.5h6.5a.75.75 0 000-1.5h-6.5z" clip-rule="evenodd" />
                        </svg>
                        {{ __('nav.public.terms') }}
                    </a>
                    @if (\App\Support\Settings\Settings::get('removal.requests_enabled', true) && \App\Support\Settings\Settings::get('removal.account_enabled', true))
                        <a href="{{ route('public.account-deletion') }}" class="group flex items-center justify-center gap-1.5 rounded-lg border border-white/15 px-3 py-2 text-xs font-medium text-white/70 transition-all duration-300 hover:border-white/40 hover:bg-white/5 hover:text-white">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 transition-transform duration-300 group-hover:scale-110">
                                <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                            </svg>
                            {{ __('nav.public.account_deletion') }}
                        </a>
                    @endif
                    @if (\App\Support\Settings\Settings::get('removal.requests_enabled', true) && \App\Support\Settings\Settings::get('removal.data_enabled', true))
                        <a href="{{ route('public.data-deletion') }}" class="group flex items-center justify-center gap-1.5 rounded-lg border border-white/15 px-3 py-2 text-xs font-medium text-white/70 transition-all duration-300 hover:border-white/40 hover:bg-white/5 hover:text-white">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 transition-transform duration-300 group-hover:scale-110">
                                <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 006 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 10.23 1.482l.149-.022.841 10.518A2.75 2.75 0 007.596 19h4.807a2.75 2.75 0 002.742-2.53l.841-10.52.149.023a.75.75 0 00.23-1.482A41.03 41.03 0 0014 4.193V3.75A2.75 2.75 0 0011.25 1h-2.5zM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4z" clip-rule="evenodd" />
                            </svg>
                            {{ __('nav.public.data_deletion') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</footer>
