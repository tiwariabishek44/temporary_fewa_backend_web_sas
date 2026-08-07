{{--
    Homepage-only auto-opening recall-notice modal.

    Renders the newest ACTIVE (published, not withdrawn) recall notice — passed
    in as $activeRecall from PublicHomeController — and pops up 5s after the
    homepage loads. Brings web to parity with the mobile app.

    Behaviour (user-locked):
      • Homepage ONLY (this partial is included solely by public/home.blade.php).
      • Once per active recall per visitor: gated by localStorage key
        `ncda_recall_seen_<id>`. A NEWER recall = a new id = a new key, so it
        re-appears only when a newer notice is published. Not naggy.
      • No modal at all when there is no active recall (the @if guard).

    Public-layout gotchas (see CLAUDE.md):
      • The public layout ships NO Alpine.js → vanilla JS only, no x-data.
      • @push('head') from a body-included view is silently dropped → custom CSS
        lives inline in this body <style> block; JS lives in @push('scripts')
        (the scripts stack flushes at the end of <body>, after this markup).
--}}
@if (!empty($activeRecall))
    @php
        $recallReason = trim((string) ($activeRecall['reason'] ?? '')) !== ''
            ? $activeRecall['reason']
            : ($activeRecall['description'] ?? '');
    @endphp

    <style>
        #recall-modal { position: fixed; inset: 0; z-index: 10000; display: none; }
        #recall-modal[data-open="true"] { display: block; }
        #recall-modal .recall-modal__backdrop {
            position: absolute; inset: 0;
            background: rgba(15, 23, 42, 0.55);
        }
        #recall-modal .recall-modal__dialog {
            position: relative;
            margin: auto;
            max-width: 32rem;
            width: calc(100% - 2rem);
            max-height: calc(100dvh - 4rem);
            overflow-y: auto;
        }
        #recall-modal .recall-modal__wrap {
            position: absolute; inset: 0;
            display: flex; align-items: center; justify-content: center;
            padding: 1.5rem 1rem;
        }
        body.recall-modal-open { overflow: hidden; }
    </style>

    <div
        id="recall-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="recall-modal-title"
        aria-hidden="true"
    >
        <div class="recall-modal__backdrop"></div>

        <div class="recall-modal__wrap">
            <div class="recall-modal__dialog bg-surface border border-border shadow-2xl">
                {{-- Header --}}
                <div class="flex items-start justify-between gap-4 border-b border-border px-5 py-4">
                    <span class="inline-flex items-center gap-2 bg-brand-primary/10 px-2.5 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">
                        <span aria-hidden="true" style="width:.5rem;height:.5rem;background:var(--color-brand-primary);border-radius:9999px;"></span>
                        {{ __('home.recall.badge') }}
                    </span>

                    <button
                        type="button"
                        data-recall-close
                        data-recall-focus
                        aria-label="{{ __('home.recall.dismiss') }}"
                        class="-mr-1 -mt-1 shrink-0 p-1 text-2xl leading-none text-text-muted hover:text-text"
                    >
                        &times;
                    </button>
                </div>

                {{-- Body --}}
                <div class="px-5 py-4">
                    <h2 id="recall-modal-title" class="text-lg font-semibold text-text">
                        {{ $activeRecall['title'] }}
                    </h2>

                    @if (!empty($activeRecall['medicine']))
                        <p class="mt-1 text-sm text-text-muted">
                            {{ $activeRecall['medicine'] }}
                        </p>
                    @endif

                    @if (trim((string) $recallReason) !== '')
                        <p class="mt-3 text-sm leading-relaxed text-text">
                            {{ \Illuminate\Support\Str::limit(strip_tags($recallReason), 220) }}
                        </p>
                    @endif
                </div>

                {{-- Footer / actions --}}
                <div class="flex flex-col-reverse gap-2 border-t border-border px-5 py-4 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        data-recall-close
                        class="px-4 py-2 text-sm font-medium text-text-muted border border-border hover:text-text hover:border-text-muted transition-colors"
                    >
                        {{ __('home.recall.dismiss') }}
                    </button>

                    <a
                        href="{{ $activeRecall['web_url'] }}"
                        class="px-4 py-2 text-sm font-semibold text-white bg-brand-primary hover:opacity-90 text-center transition-opacity"
                    >
                        {{ __('home.recall.view') }}
                    </a>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                var modal = document.getElementById('recall-modal');
                if (!modal) { return; } // no-op when the modal isn't present

                var key = 'ncda_recall_seen_' + {{ (int) $activeRecall['id'] }};
                var dialog = modal.querySelector('.recall-modal__dialog');
                var lastFocus = null;

                // Focusable elements inside the dialog, in DOM order, that are
                // actually reachable (visible + enabled). Drives both the
                // focus-in-on-open target and the Tab trap.
                function focusables() {
                    if (!dialog) { return []; }
                    return Array.prototype.slice.call(dialog.querySelectorAll(
                        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                    )).filter(function (el) { return el.offsetParent !== null; });
                }

                function openModal() {
                    lastFocus = document.activeElement;
                    modal.setAttribute('data-open', 'true');
                    modal.setAttribute('aria-hidden', 'false');
                    document.body.classList.add('recall-modal-open');

                    // Move focus into the dialog so keyboard/AT users don't tab
                    // through the page behind this aria-modal dialog.
                    var target = modal.querySelector('[data-recall-focus]') || modal.querySelector('[data-recall-close]');
                    if (target) { target.focus(); }
                }

                function closeModal() {
                    modal.removeAttribute('data-open');
                    modal.setAttribute('aria-hidden', 'true');
                    document.body.classList.remove('recall-modal-open');

                    // Restore focus to whatever was focused before the modal opened.
                    if (lastFocus && typeof lastFocus.focus === 'function' && document.contains(lastFocus)) {
                        lastFocus.focus();
                    }
                    lastFocus = null;
                }

                // Wire close controls: the × button and the Dismiss button carry
                // [data-recall-close].
                modal.querySelectorAll('[data-recall-close]').forEach(function (el) {
                    el.addEventListener('click', closeModal);
                });

                // Close on an outside click. The .recall-modal__wrap paints on top
                // of its .recall-modal__backdrop sibling and intercepts every click
                // in the dimmed margin, so the listener lives here — guarded by
                // e.target === wrap so clicks inside the dialog never close it.
                var wrap = modal.querySelector('.recall-modal__wrap');
                if (wrap) {
                    wrap.addEventListener('click', function (e) {
                        if (e.target === wrap) { closeModal(); }
                    });
                }

                // Keyboard handling while the modal is open: Escape closes it, and
                // Tab is trapped so focus cycles within the dialog.
                document.addEventListener('keydown', function (e) {
                    if (modal.getAttribute('data-open') !== 'true') { return; }

                    if (e.key === 'Escape') {
                        closeModal();
                        return;
                    }

                    if (e.key === 'Tab') {
                        var f = focusables();
                        if (f.length === 0) { return; }
                        var first = f[0];
                        var last = f[f.length - 1];
                        if (e.shiftKey && document.activeElement === first) {
                            e.preventDefault();
                            last.focus();
                        } else if (!e.shiftKey && document.activeElement === last) {
                            e.preventDefault();
                            first.focus();
                        }
                    }
                });

                function maybeShow() {
                    try {
                        if (window.localStorage && localStorage.getItem(key)) {
                            return; // already seen this recall on this device
                        }
                    } catch (err) { /* localStorage blocked → fall through & show */ }

                    // Mark seen ON SHOW (not on dismiss) so it never re-nags even if
                    // the visitor navigates away without interacting with the modal.
                    try {
                        if (window.localStorage) { localStorage.setItem(key, '1'); }
                    } catch (err) { /* ignore quota / privacy-mode errors */ }

                    openModal();
                }

                document.addEventListener('DOMContentLoaded', function () {
                    setTimeout(maybeShow, 5000);
                });
            })();
        </script>
    @endpush
@endif
