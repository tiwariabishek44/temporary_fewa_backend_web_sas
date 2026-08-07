import './bootstrap';
import Sortable from 'sortablejs';
import Cropper from 'cropperjs';
// Public form-generator page: location cascade + file preview (vanilla, no Alpine).
// Self-initializes on DOMContentLoaded; the import is for the side effect/bundle.
import './forms-public';
// Public Availability Networks map: district click/keyboard drill-down AJAX
// (vanilla, no Alpine). Self-initializes on DOMContentLoaded; import for side effect.
import './availability-public';
// Composite day/month/year date widget (AD + BS). Vanilla JS, no Alpine.
// Self-initializes on DOMContentLoaded + livewire:update; import for side effect.
import './composite-date';
// Admin/dashboard form auto-save: persists form input to localStorage as the user
// types and offers a "restore unsaved changes" banner after a refresh / lost
// connection. Activates only on pages whose layout marks <main data-autosave-root>.
import './admin-autosave';

// Resolve CSS custom properties at runtime for theme consistency
const resolveColor = (varName, fallback) => {
    const value = getComputedStyle(document.documentElement).getPropertyValue(varName).trim();
    return value || fallback;
};

const TOAST_VARIANTS = {
    success: {
        get accentFrom() { return resolveColor('--color-success', '#34d399'); },
        get accentTo() { return resolveColor('--color-success', '#059669'); },
        iconClass: 'ph-fill ph-check-circle',
        get iconColor() { return resolveColor('--color-success', '#047857'); },
        get iconBackground() { return `color-mix(in srgb, ${resolveColor('--color-success', '#10B981')} 12%, transparent)`; },
        defaultDuration: 3200,
    },
    error: {
        get accentFrom() { return resolveColor('--color-danger', '#f87171'); },
        get accentTo() { return resolveColor('--color-danger', '#dc2626'); },
        iconClass: 'ph-fill ph-x-circle',
        get iconColor() { return resolveColor('--color-danger', '#b91c1c'); },
        get iconBackground() { return `color-mix(in srgb, ${resolveColor('--color-danger', '#EF4444')} 12%, transparent)`; },
        defaultDuration: 3200,
    },
    warning: {
        get accentFrom() { return resolveColor('--color-warning', '#fbbf24'); },
        get accentTo() { return resolveColor('--color-warning', '#d97706'); },
        iconClass: 'ph-fill ph-warning-circle',
        get iconColor() { return resolveColor('--color-warning', '#b45309'); },
        get iconBackground() { return `color-mix(in srgb, ${resolveColor('--color-warning', '#F59E0B')} 16%, transparent)`; },
        defaultDuration: 3200,
    },
    info: {
        accentFrom: '#38bdf8',
        accentTo: '#0ea5e9',
        iconClass: 'ph-fill ph-info',
        iconColor: '#0284c7',
        iconBackground: 'rgba(14, 165, 233, 0.12)',
        defaultDuration: 3200,
    },
};

const createToastManager = () => {
    const root = document.querySelector('[data-toast-root]');
    const stack = root?.querySelector('[data-toast-stack]');
    const template = root?.querySelector('[data-toast-template]');

    if (!(root instanceof HTMLElement) || !(stack instanceof HTMLElement) || !(template instanceof HTMLTemplateElement)) {
        return null;
    }

    const activeToasts = new Set();
    const translations = (() => {
        if (!(root instanceof HTMLElement)) {
            return {};
        }

        const { toastTranslations } = root.dataset ?? {};
        if (!toastTranslations) {
            return {};
        }

        try {
            return JSON.parse(toastTranslations);
        } catch (error) {
            console.warn('Failed to parse toast translations', error);
            return {};
        }
    })();
    const translate = (key, fallback, replacements = {}) => {
        const template = (translations && Object.prototype.hasOwnProperty.call(translations, key))
            ? translations[key]
            : fallback;

        if (typeof template !== 'string') {
            return fallback;
        }

        return Object.entries(replacements).reduce(
            (carry, [needle, value]) => carry.replace(new RegExp(`:${needle}`, 'g'), String(value)),
            template,
        );
    };

    const removeToast = (toast) => {
        if (!toast?.element) {
            return;
        }

        toast.element.classList.add('translate-x-full', 'opacity-0');
        window.setTimeout(() => {
            toast.element.remove();
        }, 260);

        if (toast.timeoutId) {
            window.clearTimeout(toast.timeoutId);
        }

        activeToasts.delete(toast);
    };

    const scheduleRemoval = (toast, duration) => {
        if (toast.timeoutId) {
            window.clearTimeout(toast.timeoutId);
        }

        toast.timeoutId = window.setTimeout(() => removeToast(toast), duration);
    };

    const showToast = ({ message, detail = '', type = 'info', duration }) => {
        if (typeof message !== 'string' || message.trim() === '') {
            return;
        }

        const variant = TOAST_VARIANTS[type] ?? TOAST_VARIANTS.info;
        const toastNode = template.content.firstElementChild.cloneNode(true);
        const accent = toastNode.querySelector('[data-toast-accent]');
        const iconHolder = toastNode.querySelector('[data-toast-icon]');
        const messageNode = toastNode.querySelector('[data-toast-message]');
        const detailNode = toastNode.querySelector('[data-toast-detail]');
        const closeButton = toastNode.querySelector('[data-toast-close]');

        toastNode.setAttribute('data-toast-type', type);
        toastNode.classList.add('will-change-transform', 'transition-all', 'duration-300', 'ease-in-out');

        if (accent instanceof HTMLElement) {
            accent.style.backgroundImage = `linear-gradient(135deg, ${variant.accentFrom}, ${variant.accentTo})`;
        }

        if (iconHolder instanceof HTMLElement) {
            iconHolder.innerHTML = '';
            const icon = document.createElement('i');
            icon.className = `${variant.iconClass}`;
            iconHolder.style.backgroundColor = variant.iconBackground;
            iconHolder.style.color = variant.iconColor;
            iconHolder.append(icon);
        }

        if (messageNode instanceof HTMLElement) {
            messageNode.textContent = message.trim();
        }

        if (detailNode instanceof HTMLElement) {
            if (typeof detail === 'string' && detail.trim() !== '') {
                detailNode.textContent = detail.trim();
                detailNode.classList.remove('hidden');
            } else {
                detailNode.textContent = '';
                detailNode.classList.add('hidden');
            }
        }

        const durationToUse = Number.isFinite(duration) && duration !== undefined
            ? Math.max(2000, Number(duration))
            : variant.defaultDuration;

        const toast = { element: toastNode, timeoutId: null };

        toastNode.addEventListener('pointerenter', () => {
            if (toast.timeoutId) {
                window.clearTimeout(toast.timeoutId);
                toast.timeoutId = null;
            }
        });

        toastNode.addEventListener('pointerleave', () => {
            scheduleRemoval(toast, durationToUse);
        });

        if (closeButton instanceof HTMLElement) {
            closeButton.addEventListener('click', (event) => {
                event.preventDefault();
                removeToast(toast);
            });
        }

        toastNode.classList.add('translate-x-full', 'opacity-0');
        stack.prepend(toastNode);
        window.requestAnimationFrame(() => {
            toastNode.classList.remove('translate-x-full', 'opacity-0');
        });

        activeToasts.add(toast);
        scheduleRemoval(toast, durationToUse);

        while (stack.children.length > 4) {
            const lastChild = stack.lastElementChild;
            if (lastChild instanceof HTMLElement) {
                const existingToast = Array.from(activeToasts).find((entry) => entry.element === lastChild);
                removeToast(existingToast);
            } else {
                lastChild?.remove();
            }
        }
    };

    const handleNotify = (event) => {
        if (!event?.detail || event.defaultPrevented) {
            return;
        }

        const { message, detail, type, duration } = event.detail;
        showToast({ message, detail, type, duration });
    };

    window.addEventListener('notify', handleNotify);

    return {
        show: showToast,
        translate,
        teardown: () => window.removeEventListener('notify', handleNotify),
    };
};

const extractFirstValidationError = (errors) => {
    if (!errors || typeof errors !== 'object') {
        return null;
    }

    for (const [field, messages] of Object.entries(errors)) {
        if (Array.isArray(messages) && messages.length > 0) {
            const message = messages[0];
            if (typeof message === 'string') {
                return { message, field };
            }
        }
    }

    return null;
};

let csrfRecoveryInFlight = false;
// Count CONSECUTIVE recovery attempts that did not resolve into a successful
// (non-419) Livewire request. /session/csrf returns 200 even for a dead/guest
// session (it never 401s), so a genuinely-expired session would otherwise loop
// forever: 419 → refresh → retry → 419 → … The in-flight flag only blocks
// CONCURRENT calls, not this sequential loop — so we cap it here and reset the
// counter on any successful request (see registerLivewireFailureHook).
let consecutiveCsrfRecoveries = 0;
const MAX_CSRF_RECOVERIES = 2;

const resetCsrfRecoveryCounter = () => {
    consecutiveCsrfRecoveries = 0;
};

// On a Livewire 419 (expired CSRF token) pull a fresh token from the server and
// point Livewire at it so the next submit goes through with the user's form data
// intact. This is bounded: after MAX_CSRF_RECOVERIES consecutive attempts that
// still 419, we STOP refreshing and surface a terminal "session expired" state
// instead of looping (a truly-dead session can never be recovered by a fresh
// token, and /session/csrf will not tell us it is dead). The toast manager is
// OPTIONAL: public pages (e.g. the /register wizard) render no toast root, but
// the token refresh + page-expiry suppression must still run there — so we
// degrade to silent recovery when it is absent.
const recoverFromExpiredCsrf = (toastManager, translate) => {
    if (csrfRecoveryInFlight) {
        return;
    }

    const notify = (key, fallback, type, duration) => {
        if (toastManager && typeof toastManager.show === 'function') {
            const text = typeof translate === 'function' ? translate(key, fallback) : fallback;
            toastManager.show({ message: text, detail: '', type, duration });
        }
    };

    // Bounded guard: if we have already refreshed MAX_CSRF_RECOVERIES times in a
    // row without a successful request in between, the session is genuinely gone.
    // Stop looping and tell the user to reload / sign in again.
    if (consecutiveCsrfRecoveries >= MAX_CSRF_RECOVERIES) {
        notify('sessionExpired', 'Your session has expired. Please reload the page or sign in again.', 'error', 9000);

        return;
    }

    csrfRecoveryInFlight = true;
    consecutiveCsrfRecoveries += 1;

    const p = window.location.pathname;
    const csrfEndpoint = (p.startsWith('/admin') || p.startsWith('/superadmin')) ? '/admin/session/csrf' : '/session/csrf';

    fetch(csrfEndpoint, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    })
        .then((response) => {
            // The admin endpoint is auth-gated (401 on a dead session); the public
            // endpoint always 200s. A non-OK response means a genuinely dead
            // session — surface it as terminal rather than retrying.
            if (!response.ok) {
                throw new Error('session-dead');
            }

            return response.json();
        })
        .then((data) => {
            const token = data && data.token;
            if (!token) {
                throw new Error('no-token');
            }

            // Livewire reads the CSRF token from window.livewireScriptConfig.csrf
            // (or a <meta name="csrf-token"> when one is present) on every request.
            if (window.livewireScriptConfig) {
                window.livewireScriptConfig.csrf = token;
            }
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) {
                meta.setAttribute('content', token);
            }

            notify('sessionRefreshed', 'Session refreshed — please try that again.', 'success', 6000);
        })
        .catch(() => {
            // A dead session can't be recovered — don't leave the counter primed
            // for another doomed attempt; mark it exhausted so the next 419 (if
            // any) lands on the terminal branch immediately.
            consecutiveCsrfRecoveries = MAX_CSRF_RECOVERIES;
            notify('sessionExpired', 'Your session has expired. Please reload the page or sign in again.', 'error', 9000);
        })
        .finally(() => {
            csrfRecoveryInFlight = false;
        });
};

// Register the Livewire request-failure hook. Split out from the toast wiring so
// it runs on EVERY page that boots Livewire — including public pages (the
// /register wizard) that do not render the toast root. The hook's two critical
// jobs are token-agnostic: (1) preventDefault() the 419 so Livewire's native
// handlePageExpiry() (a confirm()+window.location.reload()) never fires — on a
// guest-only public route that reload bounces a freshly-authenticated user to
// /dashboard with their work lost; (2) refresh the CSRF token in place so the
// retry succeeds. `toastManager` is optional — error/refresh toasts are shown
// only when a toast root exists.
const registerLivewireFailureHook = (toastManager) => {
    const translate = toastManager && typeof toastManager.translate === 'function'
        ? toastManager.translate
        : (key, fallback) => fallback;

    const registerHooks = () => {
        if (!window.Livewire || typeof window.Livewire.hook !== 'function') {
            return;
        }

        window.Livewire.hook('request', ({ succeed, fail }) => {
            // Any successful (non-419) Livewire request clears the consecutive
            // recovery counter, so a later, unrelated 419 still gets its normal
            // one-shot recovery (the bound only trips on a genuine refresh→419 loop).
            succeed(() => {
                resetCsrfRecoveryCounter();
            });

            fail(({ status, preventDefault }) => {
                // Validation errors are handled by Livewire (and surfaced as toasts
                // elsewhere) — let them pass through untouched.
                if (status === 422) {
                    return;
                }

                if (status === 419) {
                    // A stale CSRF token (e.g. the /register wizard's in-flow login
                    // rotated the session, or a form left open past the session
                    // lifetime). Suppress Livewire's native page-expiry reload ONLY
                    // here — on a guest-only public route that reload bounces the
                    // freshly-authenticated applicant to /dashboard with their work
                    // lost — then refresh the token in place so the next submit
                    // succeeds. preventDefault() is scoped to 419 so genuine
                    // 500/503/network failures still reach Livewire's own modal.
                    if (typeof preventDefault === 'function') {
                        preventDefault();
                    }
                    recoverFromExpiredCsrf(toastManager, translate);
                    return;
                }

                // Genuine server/network failure (500/503/0). Do NOT preventDefault:
                // on pages WITHOUT a toast root (public) we let Livewire show its own
                // failure modal rather than swallowing the error silently. On pages
                // WITH a toast root (admin/portal) we add our friendlier toast.
                if (!toastManager) {
                    return;
                }

                if (typeof preventDefault === 'function') {
                    preventDefault();
                }

                const message = !status
                    ? translate('networkError', 'Network error. Check your connection.')
                    : translate('genericError', 'Something went wrong. Please try again.');
                const detail = status ? translate('httpStatus', `HTTP ${status}`, { status }) : '';

                toastManager.show({ message, detail, type: 'error', duration: 7000 });
            });
        });
    };

    if (window.Livewire && typeof window.Livewire.hook === 'function') {
        registerHooks();
    } else {
        window.addEventListener('livewire:init', registerHooks, { once: true });
    }
};

// Surface the first Livewire validation error as a toast. Toast-dependent, so
// this is only wired when a toast root exists (admin/portal pages).
const registerLivewireValidationToasts = (toastManager) => {
    const registerHooks = () => {
        if (!window.Livewire || typeof window.Livewire.hook !== 'function') {
            return;
        }

        window.Livewire.hook('effects', (component, effects) => {
            if (!effects?.errors) {
                // clear memo to allow future errors to surface
                if (component) {
                    delete component.__toastLastErrors;
                }

                return;
            }

            const signature = JSON.stringify(effects.errors);
            if (component && component.__toastLastErrors === signature) {
                return;
            }

            if (component) {
                component.__toastLastErrors = signature;
            }

            const result = extractFirstValidationError(effects.errors);
            if (!result) {
                return;
            }

            toastManager.show({
                message: result.message,
                detail: '',
                type: 'error',
                duration: 6500,
            });
        });
    };

    if (window.Livewire && typeof window.Livewire.hook === 'function') {
        registerHooks();
    } else {
        window.addEventListener('livewire:init', registerHooks, { once: true });
    }
};

const initCharCounters = (root = document) => {
    const inputs = root.querySelectorAll('[data-char-input]');

    inputs.forEach((input) => {
        if (!(input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement)) {
            return;
        }

        if (input.dataset.charBound === '1') {
            return;
        }

        const maxAttr = input.getAttribute('maxlength');
        const max = Number.parseInt(maxAttr ?? '', 10);

        if (!Number.isFinite(max) || max <= 0) {
            return;
        }

        let indicator = input.nextElementSibling;
        if (!(indicator instanceof HTMLElement) || indicator.dataset.charIndicator !== 'true') {
            indicator = document.createElement('div');
            indicator.dataset.charIndicator = 'true';
            indicator.className = 'mt-1 text-right text-xs text-text-muted';
            input.insertAdjacentElement('afterend', indicator);
        }

        const update = () => {
            const value = typeof input.value === 'string' ? input.value : '';
            const length = Array.from(value).length;

            indicator.textContent = `${length} / ${max}`;

            if (length >= max) {
                indicator.classList.add('text-danger');
                indicator.classList.remove('text-text-muted');
            } else {
                indicator.classList.remove('text-danger');
                indicator.classList.add('text-text-muted');
            }
        };

        input.addEventListener('input', update);
        update();

        input.dataset.charBound = '1';
    });
};

const initDocumentPreviewModal = (root = document) => {
    const modal = document.querySelector('[data-document-modal]');
    if (!(modal instanceof HTMLElement)) {
        return;
    }

    if (!modal.__documentModal) {
        const frame = modal.querySelector('[data-document-modal-frame]');
        const downloadLink = modal.querySelector('[data-document-modal-download]');
        const titleNode = modal.querySelector('[data-document-modal-title]');
        const closeButtons = modal.querySelectorAll('[data-document-modal-close]');
        const backdrop = modal.querySelector('[data-document-modal-backdrop]');
        const body = document.body;

        const close = () => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');

            if (frame instanceof HTMLIFrameElement) {
                frame.src = 'about:blank';
            }

            if (titleNode instanceof HTMLElement) {
                titleNode.textContent = '';
            }

            if (downloadLink instanceof HTMLAnchorElement) {
                downloadLink.href = '#';
            }

            body.classList.remove('overflow-hidden');
        };

        const open = ({ url, title, downloadUrl }) => {
            if (!url) {
                return;
            }

            if (frame instanceof HTMLIFrameElement) {
                frame.src = url;
            }

            if (titleNode instanceof HTMLElement) {
                titleNode.textContent = title ?? '';
            }

            if (downloadLink instanceof HTMLAnchorElement) {
                if (downloadUrl) {
                    downloadLink.href = downloadUrl;
                    downloadLink.classList.remove('pointer-events-none', 'opacity-40');
                } else {
                    downloadLink.href = '#';
                    downloadLink.classList.add('pointer-events-none', 'opacity-40');
                }
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            body.classList.add('overflow-hidden');

            modal.focus({ preventScroll: true });
        };

        modal.__documentModal = { open, close };

        closeButtons.forEach((button) => {
            button.addEventListener('click', () => close());
        });

        if (backdrop instanceof HTMLElement) {
            backdrop.addEventListener('click', () => close());
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                close();
            }
        });
    }

    const { open } = modal.__documentModal;

    root.querySelectorAll('[data-document-preview-trigger]').forEach((trigger) => {
        if (!(trigger instanceof HTMLElement)) {
            return;
        }

        if (trigger.dataset.documentPreviewBound === '1') {
            return;
        }

        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            const url = trigger.getAttribute('data-document-preview-url');
            if (!url) {
                return;
            }

            const title = trigger.getAttribute('data-document-preview-title') ?? '';
            const downloadUrl = trigger.getAttribute('data-document-preview-download') ?? url;
            open({ url, title, downloadUrl });
        });

        trigger.dataset.documentPreviewBound = '1';
    });
};

// Menu Builder drag-and-drop. The blade renders two zones (navbar/footer) and
// nested child drop-zones for dropdowns. On every drop we serialize the whole
// post-drop DOM and hand it to the MenuBuilder Livewire component's
// applyTreeOrder() method (sibling reorder/move) — UNLESS the cursor was in
// an item's "nest zone" (right ~40% OR top ~30%), in which case we send a
// single nestUnder(sourceId, targetId) call instead and let the backend
// auto-convert page/link targets to dropdowns.
const initMenuBuilderDnd = (root = document) => {
    const dndRoot = (root.querySelector && root.querySelector('[data-menu-dnd-root]'))
        || document.querySelector('[data-menu-dnd-root]');

    if (!(dndRoot instanceof HTMLElement)) {
        return;
    }

    const wireEl = dndRoot.closest('[wire\\:id]');
    const componentId = wireEl ? wireEl.getAttribute('wire:id') : null;

    const serialize = () => {
        const payload = [];
        dndRoot.querySelectorAll('[data-zone]').forEach((zone) => {
            const placement = zone.getAttribute('data-zone');
            zone.querySelectorAll(':scope > [data-node-id]').forEach((item) => {
                const children = [];
                const childZone = item.querySelector('[data-sortable="children"]');
                if (childZone) {
                    childZone.querySelectorAll(':scope > [data-node-id]').forEach((child) => {
                        children.push(child.getAttribute('data-node-id'));
                    });
                }
                payload.push({ id: item.getAttribute('data-node-id'), placement, children });
            });
        });
        return payload;
    };

    const callLivewire = (method, ...args) => {
        if (!componentId || !window.Livewire) {
            return false;
        }
        const component = window.Livewire.find(componentId);
        if (!component) {
            return false;
        }
        component.call(method, ...args);
        return true;
    };

    const persist = () => callLivewire('applyTreeOrder', serialize());

    // Shared across all per-zone Sortable instances so onMove on one list and
    // onEnd on another (cross-zone drop) still agree on the nest target.
    let currentNestTarget = null;

    const clearNestTargets = () => {
        dndRoot.querySelectorAll('[data-nest-target="true"]').forEach((el) => {
            el.removeAttribute('data-nest-target');
        });
        currentNestTarget = null;
    };

    dndRoot.querySelectorAll('[data-sortable]').forEach((list) => {
        if (list._menuSortable) {
            try {
                list._menuSortable.destroy();
            } catch (error) {
                // stale instance after a morph — ignore
            }
            list._menuSortable = null;
        }

        list._menuSortable = Sortable.create(list, {
            group: {
                name: 'menu',
                put: (to, _from, dragEl) => {
                    // Child zones accept page/link only — never another dropdown
                    // (enforces MenuTree's one-level nesting limit client-side).
                    if (to.el.getAttribute('data-sortable') === 'children') {
                        return dragEl.getAttribute('data-node-type') !== 'dropdown';
                    }
                    return true;
                },
            },
            handle: '[data-drag-handle]',
            draggable: '[data-node-id]',
            animation: 150,
            ghostClass: 'opacity-40',
            fallbackOnBody: true,

            onStart: () => clearNestTargets(),

            onMove: (evt) => {
                const related = evt.related;
                const dragged = evt.dragged;

                // Nest only makes sense over a sibling item, not the empty zone tail.
                if (!related || !related.hasAttribute('data-node-id')) {
                    if (currentNestTarget) {
                        clearNestTargets();
                    }
                    return true;
                }

                // Dropdowns can't be nested (backend would reject), and you
                // can't nest into yourself.
                const sourceType = dragged.getAttribute('data-node-type');
                if (sourceType === 'dropdown' || dragged === related) {
                    if (currentNestTarget) {
                        clearNestTargets();
                    }
                    return true;
                }

                const rect = evt.relatedRect;
                const origEvent = evt.originalEvent || {};
                const clientX = typeof origEvent.clientX === 'number' ? origEvent.clientX : 0;
                const clientY = typeof origEvent.clientY === 'number' ? origEvent.clientY : 0;

                const inRightZone = clientX > rect.left + rect.width * 0.6;
                const inTopZone = clientY < rect.top + rect.height * 0.3;

                if (inRightZone || inTopZone) {
                    if (currentNestTarget !== related) {
                        clearNestTargets();
                        related.setAttribute('data-nest-target', 'true');
                        currentNestTarget = related;
                    }
                    // Cancel sibling-mode insertion so the ghost doesn't snap
                    // into the list while we're in nest-intent state.
                    return false;
                }

                if (currentNestTarget) {
                    clearNestTargets();
                }
                return true;
            },

            onEnd: (evt) => {
                if (currentNestTarget) {
                    const sourceId = evt.item.getAttribute('data-node-id');
                    const targetId = currentNestTarget.getAttribute('data-node-id');
                    clearNestTargets();

                    if (sourceId && targetId && sourceId !== targetId
                        && callLivewire('nestUnder', sourceId, targetId)) {
                        return;
                    }
                }
                persist();
            },
        });
    });
};

// Progressive-enhancement image cropper. Wraps any file input flagged with
// `data-image-cropper` (with `data-cropper-aspect` = numeric aspect ratio and
// an optional `data-cropper-target` = the Livewire property to upload to).
//
// CRITICAL no-JS fallback: the native `<input type="file" wire:model>` keeps
// working on its own. This script only ENHANCES it — when a file is picked we
// open a crop modal, then upload the cropped result through Livewire's JS
// upload API (@this.upload). If this script/asset never loads, or Livewire is
// unavailable, the browser submits the original file via wire:model as usual.
const initImageCroppers = (root = document) => {
    const inputs = (root.querySelectorAll
        ? root.querySelectorAll('input[type="file"][data-image-cropper]')
        : []);

    inputs.forEach((input) => {
        if (!(input instanceof HTMLInputElement) || input.dataset.cropperBound === '1') {
            return;
        }
        input.dataset.cropperBound = '1';

        const aspect = Number.parseFloat(input.getAttribute('data-cropper-aspect') || '');
        const targetProp = input.getAttribute('data-cropper-target') || input.getAttribute('wire:model') || '';

        // Locate the owning Livewire component so we can call upload() on it.
        const wireEl = input.closest('[wire\\:id]');
        const getComponent = () => {
            if (!wireEl || !window.Livewire) return null;
            return window.Livewire.find(wireEl.getAttribute('wire:id')) || null;
        };

        input.addEventListener('change', (event) => {
            const file = input.files && input.files[0];
            // If Livewire isn't available we cannot intercept cleanly — let the
            // native wire:model upload proceed (no-JS / no-Livewire fallback).
            if (!file || !file.type.startsWith('image/') || !window.Livewire || !targetProp) {
                return;
            }

            const component = getComponent();
            if (!component) {
                return; // fallback: native upload handles it
            }

            // Intercept: stop Livewire from uploading the raw (uncropped) file.
            event.stopImmediatePropagation();

            openCropperModal(file, aspect, (croppedFile) => {
                if (!croppedFile) {
                    input.value = '';
                    return;
                }
                component.upload(
                    targetProp,
                    croppedFile,
                    () => {},               // success
                    () => { input.value = ''; }, // error → clear so user can retry
                    () => {},               // progress
                );
            }, () => {
                input.value = ''; // cancelled
            });
        }, true); // capture phase so we run before Livewire's own change handler
    });
};

// Build (once) and drive a shared crop modal. Returns nothing; communicates via
// the onConfirm(file)/onCancel callbacks.
const openCropperModal = (file, aspect, onConfirm, onCancel) => {
    let modal = document.querySelector('[data-image-cropper-modal]');
    if (!modal) {
        modal = document.createElement('div');
        modal.setAttribute('data-image-cropper-modal', '');
        modal.className = 'fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 p-4';
        modal.innerHTML = `
            <div class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden border border-border bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-border px-4 py-3">
                    <h2 class="text-sm font-semibold text-text" data-cropper-title>Crop image</h2>
                    <button type="button" data-cropper-cancel class="text-text-muted hover:text-text" aria-label="Close">
                        <i class="ph ph-x"></i>
                    </button>
                </div>
                <div class="flex-1 overflow-hidden bg-surface-alt p-3">
                    <div class="max-h-[60vh]">
                        <img data-cropper-image alt="" class="block max-w-full" />
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-border px-4 py-3">
                    <button type="button" data-cropper-cancel
                            class="inline-flex items-center border border-border px-4 py-2 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                        Cancel
                    </button>
                    <button type="button" data-cropper-confirm
                            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90">
                        <i class="ph ph-check"></i> Apply crop
                    </button>
                </div>
            </div>`;
        document.body.appendChild(modal);
    }

    const image = modal.querySelector('[data-cropper-image]');
    const confirmBtn = modal.querySelector('[data-cropper-confirm]');
    const cancelButtons = modal.querySelectorAll('[data-cropper-cancel]');

    let cropper = null;
    let settled = false;

    const cleanup = () => {
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (image.src) {
            URL.revokeObjectURL(image.src);
        }
        image.removeAttribute('src');
        document.body.classList.remove('overflow-hidden');
    };

    const settle = (fn, arg) => {
        if (settled) return;
        settled = true;
        cleanup();
        fn(arg);
    };

    const objectUrl = URL.createObjectURL(file);
    image.onload = () => {
        if (cropper) cropper.destroy();
        cropper = new Cropper(image, {
            aspectRatio: Number.isFinite(aspect) && aspect > 0 ? aspect : NaN,
            viewMode: 1,
            autoCropArea: 1,
            background: false,
            responsive: true,
        });
    };
    image.src = objectUrl;

    confirmBtn.onclick = () => {
        if (!cropper) {
            settle(onCancel);
            return;
        }
        const canvas = cropper.getCroppedCanvas({ maxWidth: 4096, maxHeight: 4096 });
        if (!canvas) {
            settle(onCancel);
            return;
        }
        canvas.toBlob((blob) => {
            if (!blob) {
                settle(onCancel);
                return;
            }
            const ext = (file.type === 'image/png') ? 'png' : 'jpg';
            const name = (file.name || 'image').replace(/\.[^.]+$/, '') + `-cropped.${ext}`;
            const cropped = new File([blob], name, { type: blob.type || file.type });
            settle(onConfirm, cropped);
        }, file.type === 'image/png' ? 'image/png' : 'image/jpeg', 0.92);
    };

    cancelButtons.forEach((btn) => {
        btn.onclick = () => settle(onCancel);
    });

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.classList.add('overflow-hidden');
};

const initPresidentReadMore = (root = document) => {
    const blocks = root.querySelectorAll('[data-president-readmore]');

    blocks.forEach((block) => {
        if (!(block instanceof HTMLElement) || block.dataset.readmoreBound === '1') {
            return;
        }

        const body = block.querySelector('[data-president-body]');
        const toggle = block.querySelector('[data-president-toggle]');

        if (!(body instanceof HTMLElement) || !(toggle instanceof HTMLElement)) {
            return;
        }

        block.dataset.readmoreBound = '1';

        // Only surface the toggle when the message actually overflows the clamp;
        // short messages render in full with no button.
        if (body.scrollHeight <= body.clientHeight + 1) {
            return;
        }

        const label = toggle.querySelector('[data-president-toggle-label]');
        const icon = toggle.querySelector('[data-president-toggle-icon]');
        const moreText = toggle.dataset.more || '';
        const lessText = toggle.dataset.less || '';

        toggle.classList.remove('hidden');
        toggle.classList.add('inline-flex');

        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';

            if (expanded) {
                body.style.display = '-webkit-box';
                body.style.webkitLineClamp = '14';
                toggle.setAttribute('aria-expanded', 'false');
                if (label && moreText) label.textContent = moreText;
                if (icon) icon.classList.remove('rotate-180');
            } else {
                body.style.display = 'block';
                body.style.webkitLineClamp = 'unset';
                toggle.setAttribute('aria-expanded', 'true');
                if (label && lessText) label.textContent = lessText;
                if (icon) icon.classList.add('rotate-180');
            }
        });
    });
};

document.addEventListener('DOMContentLoaded', () => {
    const toastManager = createToastManager();

    // ALWAYS register the Livewire failure/CSRF-recovery hook — including on
    // public pages (the /register wizard) that render no toast root. This is the
    // safety net for the registration-payment 419: it suppresses Livewire's
    // native page-expiry reload (which would bounce a freshly-authenticated
    // applicant to /dashboard) and refreshes the CSRF token in place. The toast
    // manager is optional and only drives user-facing toasts.
    registerLivewireFailureHook(toastManager);

    // Validation-error toasts depend on the toast root, so only wire them when
    // one is present (admin/portal pages).
    if (toastManager) {
        registerLivewireValidationToasts(toastManager);
    }
    initCharCounters();
    initDocumentPreviewModal();
    initMenuBuilderDnd();
    initImageCroppers();
    initPresidentReadMore();

    const sidebar = document.querySelector('[data-dashboard-sidebar]');
    if (sidebar instanceof HTMLElement) {
        const storageKey = 'adminSidebarScroll';
        const savedScroll = sessionStorage.getItem(storageKey);
        if (savedScroll !== null) {
            sidebar.scrollTop = Number.parseInt(savedScroll, 10) || 0;
        }

        sidebar.addEventListener('scroll', () => {
            sessionStorage.setItem(storageKey, String(sidebar.scrollTop));
        });
    }

    const languageRoot = document.querySelector('[data-language-root]');
    if (languageRoot) {
        const openButton = languageRoot.querySelector('[data-language-open]');
        const modal = languageRoot.querySelector('[data-language-modal]');
        const closeButton = languageRoot.querySelector('[data-language-close]');
        const localeButtons = modal?.querySelectorAll('button[type="submit"]');
        let lastFocusedElement = null;

        const closeModal = () => {
            if (!modal) {
                return;
            }

            modal.classList.add('hidden');
            modal.setAttribute('aria-hidden', 'true');
            openButton?.setAttribute('aria-expanded', 'false');

            if (lastFocusedElement instanceof HTMLElement) {
                lastFocusedElement.focus();
            }
        };

        const openModal = () => {
            if (!modal) {
                return;
            }

            lastFocusedElement = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            modal.classList.remove('hidden');
            modal.setAttribute('aria-hidden', 'false');
            openButton?.setAttribute('aria-expanded', 'true');

            if (localeButtons && localeButtons.length > 0) {
                localeButtons[0].focus();
            } else {
                modal.focus();
            }
        };

        openButton?.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();

            if (modal?.classList.contains('hidden')) {
                openModal();
            } else {
                closeModal();
            }
        });

        closeButton?.addEventListener('click', (event) => {
            event.preventDefault();
            closeModal();
        });

        document.addEventListener('click', (event) => {
            if (!modal || modal.classList.contains('hidden')) {
                return;
            }

            if (!languageRoot.contains(event.target)) {
                closeModal();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeModal();
            }
        });
    }

    const localeForms = document.querySelectorAll('form[data-language-form]');
    localeForms.forEach((form) => {
        form.addEventListener('submit', async (event) => {
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            if (form.dataset.localeFallback === '1') {
                return;
            }

            event.preventDefault();

            const formData = new FormData(form);
            const token = form.querySelector('input[name="_token"]')?.value ?? '';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
                    },
                    body: formData,
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error('Locale request failed');
                }

                await response.json().catch(() => null);
                window.location.reload();
            } catch (error) {
                console.error(error);
                form.dataset.localeFallback = '1';
                form.submit();
            }
        });
    });

    const mobileToggle = document.querySelector('[data-nav-mobile-toggle]');
    const mobileDrawer = document.querySelector('[data-nav-mobile-drawer]');
    const mobileClose = document.querySelector('[data-nav-mobile-close]');

    const closeMobileMenu = () => {
        mobileDrawer?.classList.add('hidden');
        mobileToggle?.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('overflow-hidden');
    };

    const openMobileMenu = () => {
        mobileDrawer?.classList.remove('hidden');
        mobileToggle?.setAttribute('aria-expanded', 'true');
        document.body.classList.add('overflow-hidden');
    };

    mobileToggle?.addEventListener('click', () => {
        if (mobileDrawer?.classList.contains('hidden')) {
            openMobileMenu();
        } else {
            closeMobileMenu();
        }
    });

    mobileClose?.addEventListener('click', closeMobileMenu);

    document.querySelectorAll('[data-nav-close]').forEach((element) => {
        element.addEventListener('click', closeMobileMenu);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMobileMenu();
        }
    });
});

document.addEventListener('livewire:update', () => {
    initCharCounters();
    initDocumentPreviewModal();
    initMenuBuilderDnd();
    initImageCroppers();
});
