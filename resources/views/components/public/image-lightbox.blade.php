{{--
    Public-site click-to-enlarge image lightbox.

    Mirrors the sanakishan mobile app's ZoomableImage overlay: tapping a member
    photo or gallery photo opens the full image centered on a dimmed backdrop
    above the whole page, with a gentle pop-in, and mouse-wheel / pinch zoom +
    click-drag / touch-drag pan. Just the photo — no name/caption.

    Included ONCE in layouts.public (near end of body) so every public page gets
    it. Triggers opt in purely with markup: any element carrying
    [data-lightbox-src] (optionally [data-lightbox-alt]) becomes clickable and
    keyboard-activatable via the single delegated handler below — no per-image
    JS. See resources/views/public/members.blade.php,
    components/public/member-avatar.blade.php and public/media/show.blade.php.

    Public-layout gotchas (see CLAUDE.md):
      • The public layout ships NO Alpine.js → pure vanilla JS, no x-data.
      • @push('head') from a body-included view is silently dropped → the CSS
        lives inline in this body <style> block; the JS lives in @push('scripts')
        (that stack flushes at the end of <body>, after this markup).
      • @once guards against double-inclusion so the singleton overlay, its CSS
        and its script render exactly once per request.

    Accessibility + dismissal mirror public/home/recall-modal.blade.php:
    role="dialog" aria-modal, backdrop-click / Escape / close-button dismissal,
    body scroll-lock, focus trap on the close button, focus restore to the
    trigger on close.
--}}
@once
    <style>
        #image-lightbox { position: fixed; inset: 0; z-index: 10000; display: none; }
        #image-lightbox[data-open="true"] { display: block; }

        #image-lightbox .image-lightbox__backdrop {
            position: absolute; inset: 0;
            background: rgba(2, 6, 23, 0.7);
            opacity: 0;
            transition: opacity 200ms ease;
        }
        #image-lightbox[data-open="true"] .image-lightbox__backdrop { opacity: 1; }

        #image-lightbox .image-lightbox__wrap {
            position: absolute; inset: 0;
            display: flex; align-items: center; justify-content: center;
            padding: 1.5rem;
        }

        /* Rounded, soft-shadowed white card that shrink-wraps the contained
           image and clips the zoomed/panned photo to its rounded bounds. */
        #image-lightbox .image-lightbox__card {
            position: relative;
            overflow: hidden;
            background: #fff;
            border-radius: 1.25rem;
            box-shadow: 0 18px 60px rgba(0, 0, 0, 0.55);
            max-width: 86vw;
            max-height: 85vh;
            line-height: 0;
        }
        /* Pop-in: fade + scale 0.85 -> 1 with a gentle easeOutBack overshoot.
           Lives on the CARD so it never collides with the zoom/pan transform
           the JS writes onto the IMG. */
        #image-lightbox[data-open="true"] .image-lightbox__card {
            animation: image-lightbox-pop 220ms cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }

        #image-lightbox .image-lightbox__img {
            display: block;
            max-width: 86vw;
            max-height: 85vh;
            width: auto; height: auto;
            object-fit: contain;
            transform: translate(0px, 0px) scale(1);
            transform-origin: center center;
            cursor: zoom-in;
            touch-action: none;      /* let the JS own pinch/pan gestures */
            user-select: none;
            -webkit-user-select: none;
            -webkit-user-drag: none;
        }
        #image-lightbox .image-lightbox__img.is-zoomed { cursor: grab; }
        #image-lightbox .image-lightbox__img.is-panning { cursor: grabbing; }

        #image-lightbox .image-lightbox__close {
            position: absolute;
            top: 1rem; right: 1rem;
            width: 2.75rem; height: 2.75rem;
            display: inline-flex; align-items: center; justify-content: center;
            border: none;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
            font-size: 1.75rem; line-height: 1;
            cursor: pointer;
            transition: background-color 150ms ease;
            -webkit-backdrop-filter: blur(4px);
            backdrop-filter: blur(4px);
        }
        #image-lightbox .image-lightbox__close:hover { background: rgba(255, 255, 255, 0.28); }
        #image-lightbox .image-lightbox__close:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }

        @keyframes image-lightbox-pop {
            from { opacity: 0; transform: scale(0.85); }
            to   { opacity: 1; transform: scale(1); }
        }

        body.image-lightbox-open { overflow: hidden; }
    </style>

    <div
        id="image-lightbox"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('common.image_viewer') }}"
        aria-hidden="true"
    >
        <div class="image-lightbox__backdrop"></div>

        <div class="image-lightbox__wrap">
            <div class="image-lightbox__card">
                <img class="image-lightbox__img" src="" alt="" draggable="false">
            </div>

            <button
                type="button"
                class="image-lightbox__close"
                data-lightbox-close
                aria-label="{{ __('common.close') }}"
            >&times;</button>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                var overlay = document.getElementById('image-lightbox');
                if (!overlay) { return; }

                var wrap  = overlay.querySelector('.image-lightbox__wrap');
                var img   = overlay.querySelector('.image-lightbox__img');
                var closeBtn = overlay.querySelector('[data-lightbox-close]');

                var MIN_SCALE = 1;
                var MAX_SCALE = 4;
                var DOUBLE_TAP_SCALE = 2.5;

                var scale = 1, panX = 0, panY = 0;
                var lastTrigger = null;

                // Active pointers (id -> {x, y}) so mouse-drag and touch pinch/pan
                // share one code path via the Pointer Events API.
                var pointers = {};
                var pointerCount = 0;
                var lastPanX = 0, lastPanY = 0;   // last single-pointer position
                var pinchStartDist = 0;           // distance between two pointers

                function clampPan() {
                    // Base (unscaled) size is the layout box; transforms don't change
                    // clientWidth/Height. Overflow past the card each side = (s-1)*dim/2.
                    var maxX = Math.max(0, (scale - 1) * img.clientWidth / 2);
                    var maxY = Math.max(0, (scale - 1) * img.clientHeight / 2);
                    panX = Math.max(-maxX, Math.min(maxX, panX));
                    panY = Math.max(-maxY, Math.min(maxY, panY));
                }

                function applyTransform() {
                    clampPan();
                    img.style.transform = 'translate(' + panX + 'px, ' + panY + 'px) scale(' + scale + ')';
                    img.classList.toggle('is-zoomed', scale > 1.001);
                }

                function resetZoom() {
                    scale = 1; panX = 0; panY = 0;
                    img.style.transform = 'translate(0px, 0px) scale(1)';
                    img.classList.remove('is-zoomed', 'is-panning');
                }

                // Zoom toward a viewport point (mx, my) by multiplying scale by
                // `factor`, keeping the content under the cursor fixed.
                function zoomAt(factor, mx, my) {
                    var newScale = Math.max(MIN_SCALE, Math.min(MAX_SCALE, scale * factor));
                    if (newScale === scale) { return; }

                    var rect = img.getBoundingClientRect();
                    var cx = rect.left + rect.width / 2;   // current visual centre = base centre + pan
                    var cy = rect.top + rect.height / 2;
                    var px = (mx - cx) / scale;            // content offset from centre, base coords
                    var py = (my - cy) / scale;

                    // Keep p under the cursor: new pan = mx - baseCentre - p*newScale,
                    // where baseCentre = currentVisualCentre - pan.
                    panX = mx - (cx - panX) - px * newScale;
                    panY = my - (cy - panY) - py * newScale;
                    scale = newScale;
                    applyTransform();
                }

                var focusables = function () {
                    return [closeBtn].filter(function (el) { return el && el.offsetParent !== null; });
                };

                function openLightbox(src, alt, trigger) {
                    if (!src) { return; }
                    lastTrigger = trigger || null;

                    resetZoom();
                    img.setAttribute('src', src);
                    img.setAttribute('alt', alt || '');

                    overlay.setAttribute('data-open', 'true');
                    overlay.setAttribute('aria-hidden', 'false');
                    document.body.classList.add('image-lightbox-open');

                    if (closeBtn) { closeBtn.focus(); }
                }

                function closeLightbox() {
                    overlay.removeAttribute('data-open');
                    overlay.setAttribute('aria-hidden', 'true');
                    document.body.classList.remove('image-lightbox-open');
                    // Drop the src so a large image isn't held in memory while hidden.
                    img.setAttribute('src', '');
                    resetZoom();
                    pointers = {}; pointerCount = 0;

                    if (lastTrigger && typeof lastTrigger.focus === 'function' && document.contains(lastTrigger)) {
                        lastTrigger.focus();
                    }
                    lastTrigger = null;
                }

                function isOpen() { return overlay.getAttribute('data-open') === 'true'; }

                // ---- Dismissal ------------------------------------------------
                if (closeBtn) { closeBtn.addEventListener('click', closeLightbox); }

                // Outside click: the wrap paints over the backdrop and catches every
                // click in the dimmed margin. Guard e.target === wrap so clicks on
                // the card / image never dismiss.
                if (wrap) {
                    wrap.addEventListener('click', function (e) {
                        if (e.target === wrap) { closeLightbox(); }
                    });
                }

                document.addEventListener('keydown', function (e) {
                    if (!isOpen()) { return; }

                    if (e.key === 'Escape') { closeLightbox(); return; }

                    if (e.key === 'Tab') {
                        // Only the close button is focusable inside the dialog, so
                        // trap focus onto it.
                        var f = focusables();
                        if (f.length === 0) { return; }
                        e.preventDefault();
                        f[0].focus();
                    }
                });

                // ---- Zoom + pan on the enlarged image -------------------------
                // Wheel to zoom toward the cursor.
                img.addEventListener('wheel', function (e) {
                    e.preventDefault();
                    var factor = e.deltaY < 0 ? 1.12 : 1 / 1.12;
                    zoomAt(factor, e.clientX, e.clientY);
                }, { passive: false });

                // Double-click / double-tap toggles between fit and a zoomed view.
                img.addEventListener('dblclick', function (e) {
                    e.preventDefault();
                    if (scale > 1.001) {
                        resetZoom();
                    } else {
                        zoomAt(DOUBLE_TAP_SCALE, e.clientX, e.clientY);
                    }
                });

                function pointerDist() {
                    var ids = Object.keys(pointers);
                    if (ids.length < 2) { return 0; }
                    var a = pointers[ids[0]], b = pointers[ids[1]];
                    var dx = a.x - b.x, dy = a.y - b.y;
                    return Math.sqrt(dx * dx + dy * dy);
                }

                function pointerMid() {
                    var ids = Object.keys(pointers);
                    var a = pointers[ids[0]], b = pointers[ids[1]];
                    return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
                }

                img.addEventListener('pointerdown', function (e) {
                    // A press on the image must never bubble to the wrap's
                    // outside-click dismissal.
                    e.preventDefault();
                    pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
                    pointerCount = Object.keys(pointers).length;
                    if (img.setPointerCapture) {
                        try { img.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
                    }

                    if (pointerCount === 1) {
                        lastPanX = e.clientX; lastPanY = e.clientY;
                        if (scale > 1.001) { img.classList.add('is-panning'); }
                    } else if (pointerCount === 2) {
                        pinchStartDist = pointerDist();
                    }
                });

                img.addEventListener('pointermove', function (e) {
                    if (!(e.pointerId in pointers)) { return; }
                    pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
                    pointerCount = Object.keys(pointers).length;

                    if (pointerCount >= 2) {
                        // Pinch: scale by the incremental distance change, zooming
                        // toward the midpoint of the two touches.
                        var dist = pointerDist();
                        if (pinchStartDist > 0 && dist > 0) {
                            var mid = pointerMid();
                            zoomAt(dist / pinchStartDist, mid.x, mid.y);
                            pinchStartDist = dist;
                        }
                        return;
                    }

                    // Single pointer: pan only when zoomed in.
                    if (scale > 1.001) {
                        panX += (e.clientX - lastPanX);
                        panY += (e.clientY - lastPanY);
                        lastPanX = e.clientX; lastPanY = e.clientY;
                        applyTransform();
                    }
                });

                function endPointer(e) {
                    if (e.pointerId in pointers) { delete pointers[e.pointerId]; }
                    pointerCount = Object.keys(pointers).length;
                    if (pointerCount < 2) { pinchStartDist = 0; }
                    if (pointerCount === 1) {
                        // Re-seat the remaining pointer as the pan anchor.
                        var id = Object.keys(pointers)[0];
                        lastPanX = pointers[id].x; lastPanY = pointers[id].y;
                    }
                    if (pointerCount === 0) { img.classList.remove('is-panning'); }
                }
                img.addEventListener('pointerup', endPointer);
                img.addEventListener('pointercancel', endPointer);

                // Swallow bare clicks on the image so they never reach the wrap
                // (defence-in-depth alongside the e.target === wrap guard).
                img.addEventListener('click', function (e) { e.stopPropagation(); });

                // ---- Delegated triggers --------------------------------------
                // ONE document-level handler opens the overlay for any element
                // carrying [data-lightbox-src].
                document.addEventListener('click', function (e) {
                    var trigger = e.target.closest ? e.target.closest('[data-lightbox-src]') : null;
                    if (!trigger) { return; }
                    e.preventDefault();
                    openLightbox(trigger.getAttribute('data-lightbox-src'), trigger.getAttribute('data-lightbox-alt'), trigger);
                });

                // Keyboard activation (Enter / Space) for the same triggers.
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') { return; }
                    var trigger = e.target.closest ? e.target.closest('[data-lightbox-src]') : null;
                    if (!trigger) { return; }
                    e.preventDefault();
                    openLightbox(trigger.getAttribute('data-lightbox-src'), trigger.getAttribute('data-lightbox-alt'), trigger);
                });
            })();
        </script>
    @endpush
@endonce
