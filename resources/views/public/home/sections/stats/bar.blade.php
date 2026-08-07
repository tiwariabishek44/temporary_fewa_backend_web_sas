    {{-- Key Numbers — horizontal stat band (count-up on scroll) --}}
    @if (!empty($home['who_we_are']['stats']))
        <section data-section="stats" class="px-4 py-14 sm:px-6 sm:py-20 lg:px-8"
                 style="background: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary));">
            <div class="mx-auto max-w-7xl">
                <div class="overflow-hidden rounded-3xl bg-white/10 shadow-2xl ring-1 ring-white/20 backdrop-blur-sm">
                    <div class="grid grid-cols-2 divide-white/15 sm:grid-cols-3 sm:divide-x md:flex md:divide-x [&>*]:border-white/15">
                        @foreach ($home['who_we_are']['stats'] as $index => $stat)
                            @php
                                preg_match('/^(.*?)(\d[\d,]*)\s*(.*)$/u', trim($stat['value']), $parts);
                                $prefix = $parts[1] ?? '';
                                $rawNum = (int) str_replace(',', '', $parts[2] ?? '0');
                                $suffix = $parts[3] ?? '';
                                // If value has no parseable integer (e.g. Devanagari numerals), render as-is.
                                $hasNumber = isset($parts[2]) && $parts[2] !== '';
                            @endphp
                            <div class="stat-bar flex flex-1 flex-col items-center justify-center gap-2 px-6 py-8 text-center md:px-8 md:py-10"
                                 @if ($hasNumber)
                                     data-stat-target="{{ $rawNum }}"
                                     data-stat-prefix="{{ e($prefix) }}"
                                     data-stat-suffix="{{ e($suffix) }}"
                                 @endif>
                                <span class="stat-bar-value font-display text-4xl font-black leading-none tracking-tight text-white drop-shadow-sm sm:text-5xl lg:text-6xl">{{ $hasNumber ? '0' : $stat['value'] }}</span>
                                @if (!empty($stat['description']))
                                    <p class="max-w-[180px] text-sm font-semibold uppercase leading-snug tracking-wide text-white/80">{{ $stat['description'] }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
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

            document.querySelectorAll('.stat-bar[data-stat-target]').forEach(function (el) {
                var target = parseInt(el.dataset.statTarget, 10) || 0;
                var prefix = el.dataset.statPrefix || '';
                var suffix = el.dataset.statSuffix || '';
                var valEl = el.querySelector('.stat-bar-value');
                var animated = false;

                function animate() {
                    if (animated || !valEl) return;
                    animated = true;
                    var dur = 2000, start = null;
                    requestAnimationFrame(function tick(ts) {
                        if (!start) start = ts;
                        var t = Math.min((ts - start) / dur, 1);
                        var ease = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
                        var current = Math.round(target * ease);
                        valEl.textContent = prefix + fmtNum(current) + suffix;
                        if (t < 1) requestAnimationFrame(tick);
                    });
                }

                new IntersectionObserver(function (entries, obs) {
                    if (entries[0].isIntersecting) {
                        animate();
                        obs.disconnect();
                    }
                }, { threshold: 0.3 }).observe(el);
            });
        });
        </script>
        @endpush
    @endif
