    {{-- Key Numbers (before footer) --}}
    @if (!empty($home['who_we_are']['stats']))
        <section data-section="stats" class="bg-white px-4 py-10 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-7xl">
                <div class="grid grid-cols-2 gap-5 sm:grid-cols-3 sm:gap-8 md:flex md:justify-between md:gap-0">
                    @foreach ($home['who_we_are']['stats'] as $index => $stat)
                        @php
                            $colors = [
                                ['from' => '#3B82F6', 'to' => '#8B5CF6', 'glow' => '59,130,246'],
                                ['from' => '#F59E0B', 'to' => '#EF4444', 'glow' => '245,158,11'],
                                ['from' => '#10B981', 'to' => '#06B6D4', 'glow' => '16,185,129'],
                                ['from' => '#EC4899', 'to' => '#8B5CF6', 'glow' => '236,72,153'],
                                ['from' => '#F97316', 'to' => '#F59E0B', 'glow' => '249,115,22'],
                                ['from' => '#6366F1', 'to' => '#3B82F6', 'glow' => '99,102,241'],
                            ];
                            $c = $colors[$index % count($colors)];
                            preg_match('/^(.*?)(\d[\d,]*)\s*(.*)$/u', trim($stat['value']), $parts);
                            $prefix = $parts[1] ?? '';
                            $rawNum = (int) str_replace(',', '', $parts[2] ?? '0');
                            $suffix = $parts[3] ?? '';
                            $R = 52;
                            $circ = round(2 * M_PI * $R, 2);
                        @endphp
                        <div class="stat-ring group flex flex-col items-center gap-3 text-center sm:gap-5"
                             data-stat-target="{{ $rawNum }}"
                             data-stat-prefix="{{ e($prefix) }}"
                             data-stat-suffix="{{ e($suffix) }}"
                             data-stat-circ="{{ $circ }}"
                             >
                            <div class="relative flex h-24 w-24 cursor-default items-center justify-center sm:h-40 sm:w-40">
                                <div class="absolute -inset-6 rounded-full opacity-0 blur-3xl transition-all duration-700 group-hover:opacity-100"
                                     style="background: radial-gradient(circle, rgba({{ $c['glow'] }},0.55), transparent 55%)"></div>

                                <div class="absolute inset-5 scale-50 rounded-full opacity-0 transition-all duration-500 group-hover:scale-100 group-hover:opacity-100"
                                     style="background: radial-gradient(circle, rgba({{ $c['glow'] }},0.15), rgba({{ $c['glow'] }},0.04) 65%, transparent)"></div>

                                <svg class="absolute inset-0 h-full w-full transition-transform duration-500 ease-out group-hover:scale-110" viewBox="0 0 140 140">
                                    <defs>
                                        <linearGradient id="sg2-{{ $index }}" x1="0%" y1="0%" x2="100%" y2="100%">
                                            <stop offset="0%" stop-color="{{ $c['from'] }}" />
                                            <stop offset="100%" stop-color="{{ $c['to'] }}" />
                                        </linearGradient>
                                        <linearGradient id="sg2-{{ $index }}-dim" x1="0%" y1="0%" x2="100%" y2="100%">
                                            <stop offset="0%" stop-color="{{ $c['from'] }}" stop-opacity="0.12" />
                                            <stop offset="100%" stop-color="{{ $c['to'] }}" stop-opacity="0.12" />
                                        </linearGradient>
                                        <filter id="sf2-{{ $index }}" x="-30%" y="-30%" width="160%" height="160%">
                                            <feGaussianBlur stdDeviation="6" result="b" />
                                            <feMerge><feMergeNode in="b" /><feMergeNode in="SourceGraphic" /></feMerge>
                                        </filter>
                                    </defs>

                                    <circle cx="70" cy="70" r="66" fill="none" stroke="url(#sg2-{{ $index }}-dim)" stroke-width="1" />
                                    <circle cx="70" cy="70" r="{{ $R }}" fill="none" stroke="url(#sg2-{{ $index }}-dim)" stroke-width="14" />

                                    <circle class="stat-arc" cx="70" cy="70" r="{{ $R }}" fill="none"
                                            stroke="url(#sg2-{{ $index }})"
                                            stroke-linecap="round"
                                            stroke-width="14"
                                            transform="rotate(-90 70 70)"
                                            stroke-dasharray="{{ $circ }}"
                                            stroke-dashoffset="{{ $circ }}"
                                            data-hover-filter="url(#sf2-{{ $index }})"
                                            style="transition: stroke-width 0.6s cubic-bezier(0.34,1.56,0.64,1), filter 0.5s ease" />

                                    <circle cx="70" cy="70" r="38" fill="none" stroke="url(#sg2-{{ $index }}-dim)" stroke-width="0.5" />
                                </svg>

                                <div class="relative flex flex-col items-center transition-transform duration-500 ease-out group-hover:scale-110">
                                    <span class="stat-value font-display text-2xl font-black leading-none tracking-tight sm:text-4xl"
                                          style="background: linear-gradient(135deg, {{ $c['from'] }}, {{ $c['to'] }}); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">0</span>
                                </div>
                            </div>

                            @if (!empty($stat['description']))
                                <p class="max-w-[160px] text-sm font-semibold leading-snug text-text-muted transition-all duration-300 group-hover:text-text">{{ $stat['description'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        @push('scripts')
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            function fmtNum(n) {
                if (n >= 10000) return (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'K';
                return n.toLocaleString();
            }

            document.querySelectorAll('.stat-ring').forEach(function (el) {
                var target = parseInt(el.dataset.statTarget, 10) || 0;
                var prefix = el.dataset.statPrefix || '';
                var suffix = el.dataset.statSuffix || '';
                var circ = parseFloat(el.dataset.statCirc) || 327;
                var arc = el.querySelector('.stat-arc');
                var valEl = el.querySelector('.stat-value');
                var hoverFilter = arc ? (arc.dataset.hoverFilter || '') : '';
                var animated = false;

                el.addEventListener('mouseenter', function () {
                    if (arc) {
                        arc.setAttribute('stroke-width', '16');
                        if (hoverFilter) arc.setAttribute('filter', hoverFilter);
                    }
                });
                el.addEventListener('mouseleave', function () {
                    if (arc) {
                        arc.setAttribute('stroke-width', '14');
                        arc.removeAttribute('filter');
                    }
                });

                function animate() {
                    if (animated) return;
                    animated = true;
                    var dur = 2200, start = null;
                    requestAnimationFrame(function tick(ts) {
                        if (!start) start = ts;
                        var t = Math.min((ts - start) / dur, 1);
                        var ease = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
                        var current = Math.round(target * ease);
                        if (valEl) valEl.textContent = prefix + fmtNum(current) + suffix;
                        if (arc) arc.setAttribute('stroke-dashoffset', String(circ * (1 - ease)));
                        if (t < 1) requestAnimationFrame(tick);
                    });
                }

                new IntersectionObserver(function (entries, obs) {
                    if (entries[0].isIntersecting) {
                        animate();
                        obs.disconnect();
                    }
                }, { threshold: 0.2 }).observe(el);
            });
        });
        </script>
        @endpush
    @endif
