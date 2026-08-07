/**
 * Public Availability Networks map interactivity (Phase 3, Task 4).
 *
 * No Alpine/Livewire on public pages (the public layout ships only this
 * app.js bundle — see memory reference_public_pages_no_alpine), so this
 * mirrors the vanilla `forms-public.js` pattern: data-* hooks, a plain
 * `fetch`, auto-init on DOMContentLoaded, no-op when its hook is absent.
 *
 * The show view (`public.availability.show`) renders:
 *   - `[data-availability-map]` wrapping an SVG choropleth. Its
 *     `data-drill-base` attribute is the URL prefix for the per-district
 *     fetch; each district `<path>` carries `data-district-code` + a native
 *     `<title>` (used both as the browser's default hover tooltip and as
 *     this script's accessible name for the path).
 *   - one `[data-district-panel="CODE"]` per district that already has at
 *     least one published submission (the district-wise list section).
 *   - `#availability-data`, a JSON blob with `networkSlug` — used only as a
 *     fallback to build the drill URL if `data-drill-base` is ever missing.
 *
 * Clicking (or keyboard-activating, for a11y — Enter/Space with a `role`,
 * `tabindex`, and `aria-label` added here) a district path fetches that
 * district's published providers and renders them into its panel. Districts
 * with zero published submissions at page-load time have no pre-rendered
 * panel — one is created on demand under the map, so every district on the
 * map is clickable, not just ones already summarized in the list below.
 * Fetched results are cached per district code so re-clicking never
 * refetches.
 */

function readConfig() {
    const script = document.getElementById('availability-data');
    if (!script) return null;

    try {
        return JSON.parse(script.textContent);
    } catch (error) {
        return null;
    }
}

async function fetchDistrictItems(url) {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    if (!response.ok) {
        return null;
    }

    const data = await response.json();
    return Array.isArray(data.items) ? data.items : [];
}

function badgeFor(isAvailable) {
    const badge = document.createElement('span');
    badge.textContent = isAvailable
        ? (window.availabilityI18n?.available ?? 'Available')
        : (window.availabilityI18n?.unavailable ?? 'Not available');
    badge.className = isAvailable
        ? 'inline-flex shrink-0 items-center rounded-full bg-status-success/10 px-2 py-0.5 text-xs font-semibold text-status-success'
        : 'inline-flex shrink-0 items-center rounded-full bg-status-danger/10 px-2 py-0.5 text-xs font-semibold text-status-danger';
    return badge;
}

function providerRow(item) {
    const wrapper = document.createElement('div');
    wrapper.className = 'border-b border-border py-2 last:border-b-0';

    const head = document.createElement('div');
    head.className = 'flex items-center justify-between gap-3';

    const name = document.createElement('span');
    name.className = 'text-sm font-medium text-text';
    name.textContent = item.business_name ?? '';

    head.appendChild(name);
    head.appendChild(badgeFor(!!item.is_available));
    wrapper.appendChild(head);

    const fields = item.custom_fields && typeof item.custom_fields === 'object' ? item.custom_fields : {};
    const entries = Object.entries(fields).filter(([, value]) => value !== null && value !== undefined && value !== '');
    if (entries.length > 0) {
        const details = document.createElement('div');
        details.className = 'mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-text-muted';
        entries.forEach(([key, value]) => {
            const chip = document.createElement('span');
            chip.textContent = `${key}: ${value}`;
            details.appendChild(chip);
        });
        wrapper.appendChild(details);
    }

    return wrapper;
}

function renderPanel(panel, items) {
    panel.innerHTML = '';
    panel.classList.add('mt-2');

    if (!items || items.length === 0) {
        const empty = document.createElement('p');
        empty.className = 'text-xs text-text-muted';
        empty.textContent = window.availabilityI18n?.empty ?? 'No providers found in this district.';
        panel.appendChild(empty);
        return;
    }

    items.forEach((item) => panel.appendChild(providerRow(item)));
}

function renderLoading(panel) {
    panel.innerHTML = '';
    panel.classList.add('mt-2');
    const loading = document.createElement('p');
    loading.className = 'text-xs text-text-muted';
    loading.textContent = window.availabilityI18n?.loading ?? 'Loading…';
    panel.appendChild(loading);
}

/**
 * Every district that already has a published submission gets a
 * `[data-district-panel="CODE"]` from the Blade view. A district with none
 * has no such element yet — create one shared dynamic panel under the map so
 * clicking ANY district (including zero-count ones, which may still return
 * published-but-unavailable providers) shows a result.
 */
function findOrCreatePanel(map, code) {
    const existing = document.querySelector(`[data-district-panel="${code}"]`);
    if (existing) return existing;

    let dynamic = map.querySelector('[data-district-panel-dynamic]');
    if (!dynamic) {
        dynamic = document.createElement('div');
        dynamic.setAttribute('data-district-panel-dynamic', '');
        dynamic.className = 'mt-4 rounded-xl border border-border bg-surface p-4';
        map.appendChild(dynamic);
    }
    dynamic.setAttribute('data-district-panel', code);
    return dynamic;
}

function initAvailabilityMap(map) {
    const config = readConfig();
    const drillBase = map.dataset.drillBase
        || (config?.networkSlug ? `/availability/${config.networkSlug}/districts/` : null);
    if (!drillBase) return;

    const cache = new Map();

    async function selectDistrict(code, panel) {
        if (cache.has(code)) {
            renderPanel(panel, cache.get(code));
            return;
        }

        renderLoading(panel);
        const items = await fetchDistrictItems(drillBase + code);
        cache.set(code, items || []);
        renderPanel(panel, items || []);
    }

    function handleActivate(path) {
        const code = path.dataset.districtCode;
        if (!code) return;

        const panel = findOrCreatePanel(map, code);
        selectDistrict(code, panel);
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    map.querySelectorAll('[data-district-code]').forEach((path) => {
        const code = path.dataset.districtCode;
        if (!code) return;

        // Accessibility: SVG <path> elements aren't natively focusable or
        // announced as interactive, so make each district a keyboard-operable
        // "button" — tabindex + role + an aria-label sourced from the same
        // <title> the browser already uses for the mouse-hover tooltip.
        path.setAttribute('tabindex', '0');
        path.setAttribute('role', 'button');
        const title = path.querySelector('title');
        path.setAttribute('aria-label', title ? title.textContent : code);

        path.addEventListener('click', () => handleActivate(path));
        path.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                handleActivate(path);
            }
        });
    });
}

export function initAvailabilityPublic() {
    const map = document.querySelector('[data-availability-map]');
    if (!map) return;

    initAvailabilityMap(map);
}

// Auto-init once the DOM is ready (the public page is server-rendered).
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAvailabilityPublic);
    } else {
        initAvailabilityPublic();
    }
}
